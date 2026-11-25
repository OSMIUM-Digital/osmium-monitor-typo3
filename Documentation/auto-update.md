# Auto-Updates über das Domain-Tool (Konzept)

> Status: **Konzept, noch nicht umgesetzt.** Das Dokument hält Entscheidungen und Risiken fest, bevor Domain-Tool, Updater und Extension angepasst werden.

## Kontext

Wir betreuen viele TYPO3-Instanzen bei verschiedenen Hostern, alle mit Composer installiert. Ein Teil hat ein Repository mit CI (GitHub, Bitbucket), viele nicht.
Das **Domain-Tool** fragt schon heute über diese Extension (`osmium-digital/monitor`) den Stand jeder Instanz ab:
`GET /.well-known/osmium-digital-monitor`, HMAC-signiert (siehe [protocol.md](protocol.md)). Die Extension **liest nur**.
Neu soll das Domain-Tool Auto-Updates steuern und deren Status anzeigen.

**Kurzfazit:** Ein Pull-Ansatz mit Token ist richtig. Die größten Risiken liegen nicht beim Token selbst, sondern hier:

1. Das Domain-Tool würde zur zentralen Fernsteuerung aller Server.
2. `composer update` im Live-Verzeichnis ohne Rollback.
3. PHP-CLI ≠ PHP-Web bei den Hostern.

Für Projekte mit Repository nutzen wir **Renovate** (läuft auf GitHub und Bitbucket gleich) statt eines Eigenbaus.

---

## 0. Gemeinsame Basis: Update-Policy im Domain-Tool

Pro Website eine Policy, die für beide Wege gilt:

- **Umfang:** Patch (Standard), Minor (optional), Major nie automatisch
- **Pakete:** `typo3/cms-*` plus freigegebene Extensions, oder alles innerhalb der Constraints
- **Mindestalter eines Releases** (z. B. 3 Tage; Security-Releases sofort)
- **Zeitfenster** (z. B. Di–Do 6–8 Uhr), Modus „automatisch“ oder „nach Freigabe“

Das Domain-Tool erkennt fällige Updates bereits aus den Agent-Daten. Daraus erzeugt es künftig **Update-Jobs** (Weg A) bzw. die Renovate-Konfiguration (Weg B).

---

## A) Projekte ohne Repository: Updater-Agent auf dem Server

### Rolle dieser Extension: bleibt rein lesend

Der Updater wird **nicht** in `osmium-digital/monitor` eingebaut:

- Der öffentlich erreichbare Endpunkt bleibt read-only. Ein Fehler darin darf nie Code-Änderungen auslösen.
- Ein Updater im Projekt kann sich durch ein kaputtes Update selbst zerstören und dann keinen Rollback mehr machen.
- Updates über Web-PHP sind unzuverlässig: Timeouts, `proc_open` gesperrt, Web-User.

Kleine optionale Erweiterung der Extension: neue **optionale** Felder, damit ist kein `schema: 2` nötig (siehe [protocol.md](protocol.md)).
`composer.platform_php` (aus `composer.json`) und `composer.lock_hash`. Damit kann das Tool Jobs mit der richtigen PHP-Version planen und nach dem Update prüfen, ob der neue Lock-Stand im Web wirklich aktiv ist.
Betrifft [StatusCollector.php](../Classes/Service/StatusCollector.php) und [protocol.md](protocol.md). Das Protokoll wird zuerst im Domain-Tool unter `docs/cms-agent/` geändert.

### Neuer Updater: eigenes PHAR außerhalb des Projekts

- **PHP-PHAR** (z. B. `osmium-digital/updater`): PHP-CLI ist auf jedem TYPO3-Server vorhanden, Python und `jq` oft nicht.
- Ablage z. B. unter `~/osmium-updater/updater.phar`, Konfiguration unter `~/osmium-updater/config.json` mit Rechten `0600`: API-URL, Website-ID, Updater-Token, Projektpfad, PHP-Binary, Health-Check-URLs.
- **Eigener Updater-Token, getrennt vom Monitor-Token.** Der Monitor-Token ist für TYPO3-Admins im Backend-Modul sichtbar und liegt in der DB. Wer ihn kennt, darf nicht automatisch auch Updates steuern können.

### Protokoll (spiegelt das bestehende HMAC-Schema, nur in Gegenrichtung)

- **Agent → Tool:** `GET /api/updater/v1/jobs`, `POST …/jobs/{id}/claim|heartbeat|result`.
  Header `X-Osmium-Digital-Timestamp` und `-Signature` = `HMAC-SHA256(token, timestamp \n method \n path \n sha256(body))`, ±300 s. Die Logik aus [RequestAuthenticator.php](../Classes/Service/RequestAuthenticator.php) und die Tests lassen sich wiederverwenden.
- **Tool → Agent (Job-Inhalt):** zusätzlich mit **Ed25519** signiert. Der Private Key liegt **nicht** in der Web-App-DB (eigener Signing-Dienst oder Secret, wenigstens ein getrenntes Secret). Der Public Key steht in der `config.json` des Updaters (`job_public_key`, Rechte `0600`). Wer diese Datei ändern kann, kontrolliert den Server ohnehin; Schlüssel lassen sich so ohne neues PHAR-Release wechseln.
  Ein Einbruch in die Tool-DB reicht dann nicht, um Updates auf Servern auszulösen.
- **Der Job enthält nur Daten, keine Befehle:** `{id, website_id, mode: patch|minor|dry_run, packages: [...], not_before, expires_at, nonce}`. Paketnamen werden per Regex geprüft. `website_id`, `nonce` und `expires_at` schützen gegen Replay und gegen Jobs, die für einen anderen Server gedacht sind.

### Ablauf eines Laufs

1. Cron alle 15 Min. mit `flock` (nie zwei Läufe parallel). Jeder Lauf schickt auch ohne Job einen Heartbeat, damit das Tool merkt, wenn der Cron ausfällt.
2. Job abholen, Signatur prüfen, Job beanspruchen.
3. **Vorab-Checks:** Speicherplatz, PHP-CLI-Version = `config.platform.php` = Web-PHP (aus den Monitor-Daten), `composer validate`, Schreibrechte, keine lokal geänderten Pakete.
4. **Backup:** `composer.json`, `composer.lock`, `vendor/`, `public/_assets`. Die Datenbank wird nicht gesichert: `extension:setup` ergänzt nur Tabellen und Felder, die Website läuft nach einem Rollback auch mit dem erweiterten Schema. Upgrade-Wizards führt der Updater nicht aus.
5. `composer update <pakete> --with-dependencies --no-interaction --no-progress` mit `COMPOSER_MEMORY_LIMIT=-1` und vorher `composer audit`.
6. `vendor/bin/typo3 extension:setup` und `cache:flush`. Bei Minor-Updates offene Upgrade-Wizards nur melden, nicht ausführen.
7. **OPcache:** Ein CLI-Flush leert den Cache von FPM nicht. Je nach Hoster ist ein FPM-Reload nötig oder kurz warten (`validate_timestamps`). Das wird pro Hoster konfiguriert.
8. **Health-Check:** Startseite und `/typo3/` (Statuscode plus Marker), neue Fatal Errors in `var/log`, signierter Abruf dieser Extension. Dabei prüfen: Meldet sie die neue TYPO3-Version bzw. den neuen `lock_hash`?
9. Bei Fehlern **Rollback** aus dem Backup und erneuter Health-Check.
10. Ergebnis melden: `success | failed | rolled_back`, Lock-Diff, gekürztes Log ohne Secrets, Dauer.

Release-Verzeichnisse mit Symlink-Switch (atomarer Wechsel) sind als spätere Ausbaustufe möglich. Zunächst In-place mit Backup und Rollback.

### Fallback, wenn der Cron nicht läuft

Reihenfolge:

1. **Standard:** Cron-Pull (siehe oben).
2. **SSH-Push durch das Tool:** Das Tool verbindet sich per SSH und startet **dasselbe PHAR** (`ssh … run-stdin < auftrag.json` oder `ssh … run`).
   Der SSH-Key in `authorized_keys` ist mit `restrict,from="<IP des Tools>",command="… updater.phar ssh-entry --config=…"` eingeschränkt (Zeile erzeugt `updater.phar authorized-key`). Selbst mit gestohlenem Key sind nur `run`, `run-stdin`, `check` und `version` aufrufbar, keine Shell, kein scp/sftp, kein Forwarding.
   `run-stdin` nimmt den signierten Auftrag über stdin an und gibt das Ergebnis über stdout zurück. Das funktioniert auch dann, wenn der Server das Tool per HTTPS nicht erreicht.
3. **Manuell:** Das Tool zeigt den fertigen Befehl (`php updater.phar run-stdin < auftrag.json`) zum Kopieren an und alarmiert.

Bewusst **kein** Fallback über einen Web-Endpunkt in dieser Extension (Gründe siehe oben).

### Sicherheitsthemen (Zusammenfassung)

| Risiko | Maßnahme |
|---|---|
| Tool wird kompromittiert, damit wären alle Server betroffen | Agent hat eine feste Liste von Aktionen, Jobs mit Ed25519 signiert, Signing-Key getrennt von der App-DB, SSH-Keys nur mit Forced Command |
| Token-Diebstahl | Getrennter Updater-Token pro Website, nur gehasht in der Tool-DB, Datei mit Rechten `0600` außerhalb des Webroots, Rotation |
| Supply-Chain (Composer-Plugins und Scripts) | `allow-plugins` explizit, `composer audit`, Release-Mindestalter, nur Patch-Updates als Standard |
| Zu viele Rechte | Nie als root; als Owner des Codes |
| Secrets im Log | `auth.json`, Tokens und DB-Daten vor dem Upload entfernen |
| Private Pakete (`osmium-digital/monitor` per `git`/SSH) | Der Server braucht weiterhin den Read-only-Deploy-Key. Der Vorab-Check prüft das, damit `composer update` nicht mitten im Lauf scheitert. |

---

## B) Projekte mit Repository: Renovate, hoster-unabhängig

### Warum Renovate

Renovate erledigt bereits alles Nötige: `composer update` im Container, Lock committen, PR öffnen, nach grüner Pipeline automatisch mergen, `minimumReleaseAge`, Zeitfenster, Gruppierung.
Es unterstützt **GitHub, Bitbucket Cloud und Bitbucket Server** mit derselben Konfiguration. Ein Wechsel des Git-Hosters bleibt dadurch einfach.

### Aufbau, damit ein Hoster-Wechsel billig bleibt

- **Ein Renovate-Runner** (Docker-Image `renovate/renovate`, per Cron auf eigenem Server oder als GitHub-Actions-Workflow in einem eigenen `renovate-runner`-Repo). Pro Plattform ein Aufruf mit `RENOVATE_PLATFORM=github|bitbucket` und dem passenden Token.
- **Die Policy liegt im Runner, nicht in den Projekt-Repos:** `config.js` mit `globalExtends` bzw. `onboardingConfig`. Die `renovate.json` im Projekt enthält höchstens projektspezifische Ausnahmen. Wird ein Projekt von Bitbucket zu GitHub verschoben, ändert sich nur die Repo-Liste im Runner.
- **Die Policy erzeugt das Domain-Tool:** Es generiert die `packageRules` (Patch/Minor, Mindestalter, Zeitfenster, Automerge) aus der Policy aus Abschnitt 0, entweder als Datei im Runner-Repo oder als Preset, das der Runner beim Start lädt.
- **PHP-Version:** In jedem Projekt `config.platform.php` in der `composer.json` setzen. In einigen Projekten ist das schon gemacht, alle Repos prüfen.
- **Private Pakete:** Der Runner braucht Lesezugriff auf dieses Repository (Repo-Typ `git`/SSH). Dafür einen SSH-Deploy-Key im Runner-Container oder `hostRules`.
- **Merge** nur per PR mit grüner Pipeline (GitHub Actions bzw. `bitbucket-pipelines.yml`). Deployment wie bisher, z. B. mit Deployer.

### Anbindung an das Domain-Tool

- Kleine Abstraktion `GitProvider` im Tool mit den Implementierungen `GitHubProvider` und `BitbucketProvider`:
  `listUpdatePullRequests(repo)` (Branch-Prefix `renovate/`), `getPipelineStatus(pr)` und optional `triggerRun(repo)`.
- Optional Webhooks (PR geöffnet, gemergt, Pipeline fehlgeschlagen) statt Polling.
- Nach dem Deployment bestätigt der normale Monitor-Abruf die neue Version. Damit ist der Kreis geschlossen, genau wie bei Weg A.
- Tokens: GitHub App bzw. Fine-grained Token oder Bitbucket Repository/Workspace Access Token, nur für die betroffenen Repos. Kein persönlicher Token.

---

## Umsetzungsreihenfolge

1. **Domain-Tool:** Policy-Modell, Job-Tabelle, Updater-API (HMAC wie in `RequestAuthenticator`), Ed25519-Signierung.
2. **Updater-PHAR**, zuerst nur `dry_run` (meldet das Diff von `composer update --dry-run`). Test auf 2–3 Instanzen bei verschiedenen Hostern.
3. **Rollback absichtlich testen:** Health-Check mit falschem Marker erzwingen, der Rollback muss greifen und der Status `rolled_back` erscheinen.
4. **SSH-Fallback:** Forced-Command-Key einrichten und prüfen, dass `ssh host 'ls'` nur den Updater ausführt.
5. **Extension 2.1:** Felder `composer.platform_php` und `composer.lock_hash` in `StatusCollector` und `protocol.md` ergänzen, Unit-Test erweitern.
6. **Renovate-Pilot:** je ein GitHub- und ein Bitbucket-Repo, zuerst ohne Automerge. Danach die PR-Statusanzeige im Tool.
