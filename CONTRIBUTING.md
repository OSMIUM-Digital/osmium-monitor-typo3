# Entwicklung

```bash
composer install
vendor/bin/phpunit
```

## Release

1. Version in `ext_emconf.php` und `StatusCollector::AGENT_VERSION` erhöhen.
2. Committen, taggen und pushen:
   ```bash
   git tag vX.Y.Z && git push origin main vX.Y.Z
   ```
   Packagist übernimmt den Tag automatisch als neue Version.
