# osmium-digital-monitor Agent-Protokoll (Schema 1)

Vertrag zwischen dem Domain-Tool und den CMS-Agents (TYPO3-Extension `osmium-digital/monitor`, WordPress-Plugin `osmium-digital-monitor`).
Diese Datei und die Beispiele `example-typo3.json` / `example-wordpress.json` werden in die Agent-Repos kopiert; Änderungen immer zuerst hier.

## Abruf (Pull)

```
GET https://<host>/.well-known/osmium-digital-monitor
X-Osmium-Digital-Timestamp: 1792742400
X-Osmium-Digital-Signature: 3f1c…   (hex, 64 Zeichen)
Accept: application/json
```

- **Signatur:** `hex(HMAC-SHA256(key = Token, message = Timestamp + "\n" + host))`
  - `host` ist der Hostname aus der aufgerufenen URL, kleingeschrieben, ASCII (Punycode), ohne Port.
  - Der Token ist 48 Zeichen lang und wird im Domain-Tool erzeugt (Monitoring → Website → CMS-Agent).
- **Prüfung im Agent:**
  1. Nur HTTPS. Bei HTTP antwortet der Agent mit `403` und verrät nichts.
  2. Der Timestamp weicht höchstens ±300 s von der Serverzeit ab.
  3. Die Signatur wird mit `hash_equals()` verglichen (konstante Zeit).
  4. Für den `host` zählt der Host des Requests (`Host`-Header bzw. die Request-URI des CMS), nicht ein Wert aus dem Request-Body.
  5. Ohne konfigurierten Token antwortet der Agent mit `503` und `{"error":"not_configured"}`.
  - Bei Fehlern in 2. oder 3. antwortet er mit `401` und `{"error":"invalid_signature"}`. Es gibt keinen Klartext-Fallback und keine Query-Parameter-Authentifizierung.
- **Antwort:** `200`, `Content-Type: application/json`, `Cache-Control: no-store`. Der Agent liest nur und schreibt nichts.
- **Ausweichpfad WordPress:** Viele nginx-Server sperren Pfade mit Punkt (`location ~ /\. { deny all; }`). Das Plugin antwortet deshalb auch auf `/?rest_route=/osmium-digital-monitor/v1/status` und `/wp-json/osmium-digital-monitor/v1/status` (abgefangen bei `init`, vor der REST-API). Das Tool nutzt `/?rest_route=…`, wenn `/.well-known/…` mit 403/404 ohne Agent-JSON antwortet. Signatur und Antwort sind identisch.
- **Weiterleitungen:** Leitet die Domain auf einen anderen Host weiter (z. B. `www.`), folgt das Tool der Weiterleitung einmal und signiert neu für den Ziel-Host.
- **Agents vor 2.0** (`seeyou/monitor`, `seeyou-monitor`) antworten auf `/.well-known/seeyou-monitor` bzw. `/?rest_route=/seeyou-monitor/v1/status` und lesen die Header `X-Seeyou-Timestamp` / `X-Seeyou-Signature`. Das Tool sendet beide Header-Paare mit derselben Signatur. Antwortet der Webserver auf die aktuellen Pfade mit 403/404 ohne Agent-JSON oder einer Weiterleitung, versucht es danach die alten Pfade. Der Fallback entfällt, sobald alle Sites auf 2.x sind.

## Antwort

| Feld | Typ | Pflicht | Inhalt |
|---|---|---|---|
| `schema` | int | ja | immer `1` |
| `agent.name` | string | ja | `osmium-digital/monitor` (TYPO3) bzw. `osmium-digital-monitor` (WordPress) |
| `agent.version` | string | ja | SemVer des Agents |
| `generated_at` | string | ja | ISO 8601 |
| `cms.type` | string | ja | `typo3` oder `wordpress` |
| `cms.version` | string | ja | z. B. `12.4.24`, `6.6.2` |
| `cms.composer_mode` | bool | ja | TYPO3: Composer-Installation; WordPress: `false` |
| `cms.context` | string\|null | nein | TYPO3 ApplicationContext (`Production`, `Development/Local` …), WordPress `wp_get_environment_type()` |
| `cms.debug` | bool | ja | Fehlerdetails für Besucher sichtbar. TYPO3: `displayErrors` = 1, oder −1 mit `devIPmask` `*`, oder `FE.debug`; WordPress: `WP_DEBUG` und `WP_DEBUG_DISPLAY` nicht aus |
| `php.version` | string | ja | `PHP_VERSION` |
| `php.extensions` | string[] | nein | `get_loaded_extensions()`, kleingeschrieben |
| `php.memory_limit` | string\|null | nein | `ini_get('memory_limit')` |
| `composer` | object\|null | nein | nur TYPO3 im Composer-Modus (ab Agent 2.1), sonst `null` |
| `composer.platform_php` | string\|null | – | `config.platform.php` aus der `composer.json`, z. B. `8.2.0` |
| `composer.lock_hash` | string\|null | – | `sha256:<hex>` der `composer.lock`; ändert sich bei jedem Paket-Update (siehe `auto-update.md`) |
| `database.type` | string\|null | ja | `mysql`, `mariadb`, `postgresql`, `sqlite` |
| `database.version` | string\|null | ja | Serverversion ohne Distributionszusatz, z. B. `10.11.6` |
| `components[]` | array | ja | Extensions, Plugins, Themes (ohne den Core) |
| `components[].type` | string | ja | `extension`, `plugin`, `theme` |
| `components[].key` | string | ja | Extension-Key bzw. Plugin-/Theme-Slug |
| `components[].name` | string\|null | nein | Titel |
| `components[].composer_name` | string\|null | nein | z. B. `georgringer/news`; WordPress: `wpackagist-plugin/<slug>` nur, wenn bekannt |
| `components[].version` | string\|null | ja | installierte Version |
| `components[].active` | bool | ja | geladen bzw. aktiviert |
| `components[].update_version` | string\|null | nein | WordPress: verfügbare Version aus dem Update-Transient; TYPO3: `null` |
| `scheduler` | object\|null | nein | nur TYPO3 mit EXT:scheduler |
| `scheduler.last_run` | string\|null | – | ISO 8601 des letzten Scheduler-Laufs |
| `scheduler.failed_tasks` | int | – | Tasks mit Fehler beim letzten Lauf |

Unbekannte Felder ignoriert das Tool. Neue Pflichtfelder erfordern `schema: 2`.

## Fehlercodes des Tools (`website_monitors.agent_error`)

| Situation | Meldung |
|---|---|
| Verbindung fehlgeschlagen / Timeout (15 s) | `Nicht erreichbar: …` |
| `403` vom Webserver (ohne Agent-JSON) | `Zugriff vom Webserver verweigert (403)` |
| `404` | `Agent nicht installiert (404)` |
| `401` | `Signatur abgelehnt – Token prüfen` |
| `503` mit `not_configured` | `Token im Agent nicht eingetragen` |
| andere Statuscodes | `HTTP <code>` |
| keine gültige JSON-Antwort, falsches Schema, Pflichtfeld fehlt | `Ungültige Antwort: <Feld>` |
