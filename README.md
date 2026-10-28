# seeyou Monitor (TYPO3-Extension `seeyou_monitor`)

Liefert dem seeyou Domain-Tool den Stand der Installation: TYPO3-, PHP- und Datenbankversion, Extensions mit Versionen, Debug-Einstellung und Scheduler. Die Extension liest nur und ändert nichts.

- TYPO3 12.4 – 14, PHP 8.1 oder neuer
- Abruf: `GET https://<domain>/.well-known/seeyou-monitor`, nur über HTTPS und mit HMAC-Signatur (Token aus dem Domain-Tool). Ohne gültige Signatur gibt es keine Daten.
- Protokoll: [Documentation/protocol.md](Documentation/protocol.md)

## Installation mit Composer

```bash
composer config repositories.seeyou-monitor git git@github.com:tg-seeyou/seeyou-monitor-typo3.git
composer require seeyou/monitor:^1.0
vendor/bin/typo3 extension:setup
```

Das Repository ist privat. Typ `git` (nicht `vcs`) sorgt dafür, dass Composer per SSH klont statt ein Zip über die GitHub-API zu laden, das einen Token bräuchte.

**Build in GitHub Actions:** Einen Deploy-Key (nur lesen) für `seeyou-monitor-typo3` anlegen, den privaten Schlüssel als Secret im Projekt-Repo hinterlegen und für `composer install` setzen:

```bash
export GIT_SSH_COMMAND="ssh -i $HOME/.ssh/seeyou_monitor -o IdentitiesOnly=yes"
```

Beispiel: Workflows von `tg-seeyou/seeyou` (Secret `SEEYOU_MONITOR_DEPLOY_KEY`).

## Installation ohne Composer (ZIP)

1. ZIP aus dem Release herunterladen (`seeyou_monitor_1.1.0.zip`) oder selbst bauen: `git archive --format=zip --prefix=seeyou_monitor/ -o seeyou_monitor_1.1.0.zip v1.1.0`
2. Im Backend unter *Admin Tools → Erweiterungen* hochladen und aktivieren.

## Token eintragen

Den Token zeigt das Domain-Tool unter *Monitoring → Website → CMS-Agent*.

- **Empfohlen:** *Admin Tools → seeyou Monitor* (nur für Admins). Der Token wird in der Datenbank (`sys_registry`) gespeichert und übersteht Deployments, die `config/system/settings.php` überschreiben.
- **Umgebungsvariable** `SEEYOU_MONITOR_TOKEN`, z. B. in `.env` oder in der Server-Konfiguration. Sie hat Vorrang vor allem anderen.
- **Veraltet:** *Admin Tools → Einstellungen → Extension-Konfiguration → seeyou_monitor → token*. Landet in `settings.php` und geht verloren, wenn ein Deployment diese Datei aus dem Repository neu kopiert. Greift nur, wenn weder Umgebungsvariable noch Datenbank einen Token liefern.

Das Modul zeigt, woher der aktive Token kommt. Danach im Domain-Tool „Jetzt abrufen“ klicken.

## Prüfen

| Antwort | Bedeutung |
|---|---|
| `200` mit JSON | alles in Ordnung |
| `401 invalid_signature` | Token falsch oder Serverzeit weicht mehr als 5 Minuten ab |
| `403 https_required` | Aufruf über http; hinter einem Proxy `reverseProxyIP`/`reverseProxySSL` in TYPO3 setzen |
| `503 not_configured` | Token nicht eingetragen |
| `404` | Extension nicht aktiv oder Webserver leitet `/.well-known/` nicht an TYPO3 weiter |

## Entwicklung

```bash
composer install
vendor/bin/phpunit
```
