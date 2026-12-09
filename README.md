# Osmium Digital Monitor

TYPO3-Extension `osmium_digital_monitor` für das [Domain-Tool](https://github.com/OSMIUM-Digital/domain-tool) von [Osmium Digital](https://www.osmium-digital.de).

Die Extension meldet dem Domain-Tool den Stand der Installation: TYPO3-, PHP- und Datenbankversion, installierte Extensions und den Scheduler. Sie liest nur und ändert nichts. Daten gibt sie nur auf signierte Anfragen heraus.

## Voraussetzungen

- TYPO3 12.4, 13.4 oder 14
- PHP 8.1 oder neuer

## Installation

```bash
composer require osmium-digital/monitor
vendor/bin/typo3 extension:setup
```

## Einrichtung

Den Token aus dem Domain-Tool im Backend unter *Admin Tools → Osmium Digital Monitor* eintragen. Alternativ die Umgebungsvariable `OSMIUM_DIGITAL_MONITOR_TOKEN` setzen.

## Update

```bash
composer update osmium-digital/monitor
```

Der Token bleibt bei einem Update erhalten.

## Lizenz

GPL-2.0-or-later
