# Osmium Digital Monitor (TYPO3-Extension `osmium_digital_monitor`)

Liefert dem [Domain-Tool](https://github.com/tg-seeyou/domain-tool) den Stand einer TYPO3-Installation. Die Extension liest nur und ändert nichts. Sie antwortet ausschließlich auf signierte Anfragen des Tools.

- TYPO3 12.4 bis 14, PHP 8.1 oder neuer
- Composer-Paket `osmium-digital/monitor`, Extension-Key `osmium_digital_monitor`
- Abruf: `GET https://<domain>/.well-known/osmium-digital-monitor`, nur über HTTPS und mit HMAC-Signatur
- Protokoll: [Documentation/protocol.md](Documentation/protocol.md), Beispielantwort: [Documentation/example-typo3.json](Documentation/example-typo3.json)
- Konzept Auto-Updates über das Domain-Tool (noch nicht umgesetzt): [Documentation/auto-update.md](Documentation/auto-update.md)

## Was die Extension liefert

- TYPO3-Version, Composer-Modus, Application Context, Debug-Ausgabe an/aus
- PHP-Version, geladene PHP-Erweiterungen, `memory_limit`
- Datenbanktyp und -version (MySQL, MariaDB, PostgreSQL, SQLite)
- alle Extensions mit Titel, Composer-Name, Version und Status aktiv/inaktiv
- Scheduler: letzter Lauf und fehlgeschlagene Tasks
- Composer (ab 2.1): `config.platform.php` und eine Prüfsumme der `composer.lock` für die Auto-Updates ([Konzept](Documentation/auto-update.md))

Daraus erkennt das Domain-Tool Sicherheitslücken, fällige Updates, TYPO3-, PHP- und Datenbank-Versionen ohne Support sowie Änderungen zwischen zwei Abrufen.

## Installation mit Composer

```bash
composer config repositories.osmium-digital-monitor git git@github.com:tg-seeyou/seeyou-monitor-typo3.git
composer require osmium-digital/monitor:^2.0
vendor/bin/typo3 extension:setup
```

Das Repository ist privat. Typ `git` (nicht `vcs`) sorgt dafür, dass Composer per SSH klont. Mit `vcs` würde Composer ein Zip über die GitHub-API laden, und das bräuchte einen Token.

**Build in GitHub Actions:** Composer braucht auch im CI-Lauf Lesezugriff auf dieses Repository.

1. In diesem Repository einen Deploy-Key (nur lesen) anlegen.
2. Den privaten Schlüssel als Secret im Projekt-Repository hinterlegen, z. B. `SEEYOU_MONITOR_DEPLOY_KEY`.
3. Im Workflow vor `composer install` setzen:

```bash
export GIT_SSH_COMMAND="ssh -i $HOME/.ssh/osmium_digital_monitor -o IdentitiesOnly=yes"
```

Ein Beispiel sind die Workflows von `tg-seeyou/seeyou`.

## Installation ohne Composer (ZIP)

1. ZIP aus dem [Release](https://github.com/tg-seeyou/seeyou-monitor-typo3/releases) herunterladen (`osmium_digital_monitor_2.0.0.zip`).
2. Im Backend unter *Admin Tools → Erweiterungen* hochladen und aktivieren.

## Token eintragen

Den Token zeigt das Domain-Tool unter *Monitoring → Website → CMS-Agent*.

**Empfohlen: Backend-Modul *Admin Tools → Osmium Digital Monitor*** (nur für Admins)

- Token einfügen und speichern. Er wird in der Datenbank (`sys_registry`) gespeichert und übersteht deshalb Deployments, die `config/system/settings.php` aus dem Repository neu kopieren.
- Das Modul zeigt, woher der aktive Token kommt, und zeigt ihn gekürzt an (erste und letzte vier Zeichen).
- „Token aus der Datenbank entfernen“ löscht ihn wieder.

Danach im Domain-Tool „Jetzt abrufen“ klicken.

**Weitere Quellen.** Die Extension nimmt den ersten Token, den sie in dieser Reihenfolge findet:

| Reihenfolge | Quelle | Hinweis |
|---|---|---|
| 1 | Umgebungsvariable `OSMIUM_DIGITAL_MONITOR_TOKEN` | z. B. in `.env`, in der Server-Konfiguration oder in DDEV (`.ddev/.env`) |
| 2 | Datenbank (Backend-Modul) | empfohlen |
| 3 | Extension-Konfiguration (*Admin Tools → Einstellungen → Extension-Konfiguration → osmium_digital_monitor*) | veraltet. Steht in `settings.php` und geht verloren, wenn ein Deployment diese Datei überschreibt. |

Wer den Token in einer Datei auf dem Server pflegen möchte, kann ihn auch in `config/system/additional.php` setzen. Bei Deployer-Projekten liegt diese Datei in `shared/` und übersteht Deployments. Technisch ist das Variante 3, die Datei wird nach `settings.php` geladen und überschreibt deshalb deren Wert:

```php
$GLOBALS['TYPO3_CONF_VARS']['EXTENSIONS']['osmium_digital_monitor']['token'] = '…';
```

## Prüfen

Ohne Signatur lässt sich nur prüfen, ob die Extension erreichbar ist:

```bash
curl -i https://<domain>/.well-known/osmium-digital-monitor
```

| Antwort | Bedeutung |
|---|---|
| `401 invalid_signature` | Extension aktiv, Token gesetzt. So sieht die Antwort ohne Signatur richtig aus. |
| `503 not_configured` | Token nicht eingetragen |
| `403 https_required` | Aufruf über http. Hinter einem Proxy `reverseProxyIP` und `reverseProxySSL` in TYPO3 setzen. |
| `404` | Extension nicht aktiv, oder der Webserver leitet `/.well-known/` nicht an TYPO3 weiter |
| `200` mit JSON | nur bei signierter Anfrage. Das Domain-Tool zeigt dann „Agent verbunden“. |

Meldet das Tool trotz eingetragenem Token „Signatur abgelehnt“, unterscheiden sich die Tokens, oder die Serverzeit weicht mehr als 5 Minuten ab.

Die Extension antwortet vor der Site-Auflösung. Sie funktioniert deshalb auf jeder Domain der Installation, auch ohne eigene Site-Konfiguration.

## Update

- **Composer:** `composer update osmium-digital/monitor`, danach normal deployen.
- **ZIP:** neues ZIP im Extension-Manager hochladen.

Das Domain-Tool meldet „CMS-Agent veraltet“ (Info), solange eine ältere Version installiert ist. Der Token bleibt bei einem Update erhalten.

### Umstieg von `seeyou/monitor` 1.x

Ab 2.0 heißen Paket, Extension-Key, Namespace, Endpunkt und Header anders (`osmium-digital/monitor`, `osmium_digital_monitor`, `/.well-known/osmium-digital-monitor`, `X-Osmium-Digital-*`). Composer sieht ein neues Paket:

```bash
composer config repositories.osmium-digital-monitor git git@github.com:tg-seeyou/seeyou-monitor-typo3.git
composer config --unset repositories.seeyou-monitor
composer remove seeyou/monitor --no-update
composer require osmium-digital/monitor:^2.0
vendor/bin/typo3 extension:setup
```

Ein vorhandener Token muss nicht neu eingetragen werden: Die Extension liest auch die alten Quellen (`SEEYOU_MONITOR_TOKEN`, Datenbank-Eintrag und Extension-Konfiguration `seeyou_monitor`). Beim nächsten Speichern im Backend-Modul landet der Token unter dem neuen Namen. Das Domain-Tool fragt zuerst den neuen Endpunkt ab und fällt bei 403/404 auf den alten zurück, sodass 1.x und 2.x gleichzeitig im Einsatz sein können.

## Entwicklung

```bash
composer install
vendor/bin/phpunit
```

| Datei | Aufgabe |
|---|---|
| `Classes/Middleware/StatusMiddleware.php` | beantwortet `/.well-known/osmium-digital-monitor` |
| `Classes/Service/RequestAuthenticator.php` | prüft Zeitstempel und Signatur |
| `Classes/Service/TokenProvider.php` | liefert den Token aus Umgebung, Datenbank oder Extension-Konfiguration |
| `Classes/Service/StatusCollector.php` | sammelt die Daten, enthält `AGENT_VERSION` |
| `Classes/Service/ComposerInfo.php` | liest `config.platform.php` und die Prüfsumme der `composer.lock` |
| `Classes/Controller/TokenModuleController.php` | Backend-Modul *Admin Tools → Osmium Digital Monitor* |

Das Protokoll ist im Domain-Tool unter `docs/cms-agent/` verbindlich festgelegt. Änderungen erst dort machen und dann hierher kopieren.

Zum Testen in einer TYPO3-Installation mit DDEV (z. B. `seeyou-typo3`) den Token in `.ddev/.env` als `OSMIUM_DIGITAL_MONITOR_TOKEN` setzen.

Achtung beim Backend-Modul: Das Formularfeld darf nicht `token` heißen. TYPO3 nutzt diesen Parameter für den CSRF-Schutz der Modul-URL, ein gleichnamiges POST-Feld leitet auf den Login um.

## Release

1. Version in `ext_emconf.php` und `StatusCollector::AGENT_VERSION` erhöhen.
2. Committen, taggen und pushen:
   ```bash
   git tag vX.Y.Z && git push origin main vX.Y.Z
   ```
3. ZIP bauen und als Release veröffentlichen:
   ```bash
   # ohne Unterordner: der Extension-Manager entpackt direkt in typo3conf/ext/<key>/ und erwartet dort composer.json
   git archive --format=zip -o osmium_digital_monitor_X.Y.Z.zip vX.Y.Z
   gh release create vX.Y.Z osmium_digital_monitor_X.Y.Z.zip --title "Osmium Digital Monitor X.Y.Z" --notes "…"
   ```
4. Im Domain-Tool `WebsiteMonitoringRules::LATEST_AGENT_VERSIONS` anheben und deployen.
5. Die Projekte per `composer update osmium-digital/monitor` aktualisieren.
