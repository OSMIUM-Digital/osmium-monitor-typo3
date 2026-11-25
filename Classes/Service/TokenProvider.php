<?php

declare(strict_types=1);

namespace OsmiumDigital\Monitor\Service;

use TYPO3\CMS\Core\Configuration\ExtensionConfiguration;
use TYPO3\CMS\Core\Registry;

/**
 * The token comes from the environment variable OSMIUM_DIGITAL_MONITOR_TOKEN, then from the database (sys_registry, set in the
 * backend module "Osmium Digital Monitor"), then from the extension configuration. The database survives deployments that
 * overwrite config/system/settings.php.
 *
 * Installations updated from seeyou/monitor 1.x keep working: each source falls back to the old name
 * (SEEYOU_MONITOR_TOKEN, registry namespace and extension configuration "seeyou_monitor").
 */
final class TokenProvider
{
    public const ENVIRONMENT_VARIABLE = 'OSMIUM_DIGITAL_MONITOR_TOKEN';

    public const LEGACY_ENVIRONMENT_VARIABLE = 'SEEYOU_MONITOR_TOKEN';

    public const REGISTRY_NAMESPACE = 'osmium_digital_monitor';

    public const LEGACY_REGISTRY_NAMESPACE = 'seeyou_monitor';

    public const EXTENSION_KEY = 'osmium_digital_monitor';

    public const LEGACY_EXTENSION_KEY = 'seeyou_monitor';

    public const REGISTRY_KEY = 'token';

    public const SOURCE_ENVIRONMENT = 'environment';

    public const SOURCE_DATABASE = 'database';

    public const SOURCE_EXTENSION_CONFIGURATION = 'extension_configuration';

    public const SOURCE_NONE = 'none';

    /**
     * Same rule as in the Domain-Tool.
     */
    public const TOKEN_PATTERN = '/^[A-Za-z0-9]{32,128}$/';

    public function __construct(
        private readonly ExtensionConfiguration $extensionConfiguration,
        private readonly Registry $registry,
    ) {}

    public function getToken(): string
    {
        return $this->resolve()['token'];
    }

    /**
     * @return self::SOURCE_*
     */
    public function getSource(): string
    {
        return $this->resolve()['source'];
    }

    public function storeToken(string $token): void
    {
        $this->registry->set(self::REGISTRY_NAMESPACE, self::REGISTRY_KEY, $token);
        $this->registry->remove(self::LEGACY_REGISTRY_NAMESPACE, self::REGISTRY_KEY);
    }

    public function removeStoredToken(): void
    {
        $this->registry->remove(self::REGISTRY_NAMESPACE, self::REGISTRY_KEY);
        $this->registry->remove(self::LEGACY_REGISTRY_NAMESPACE, self::REGISTRY_KEY);
    }

    public static function isValid(string $token): bool
    {
        return preg_match(self::TOKEN_PATTERN, $token) === 1;
    }

    /**
     * @return array{token: string, source: self::SOURCE_*}
     */
    private function resolve(): array
    {
        foreach ([self::ENVIRONMENT_VARIABLE, self::LEGACY_ENVIRONMENT_VARIABLE] as $variable) {
            $fromEnvironment = getenv($variable);
            if (is_string($fromEnvironment) && trim($fromEnvironment) !== '') {
                return ['token' => trim($fromEnvironment), 'source' => self::SOURCE_ENVIRONMENT];
            }
        }

        foreach ([self::REGISTRY_NAMESPACE, self::LEGACY_REGISTRY_NAMESPACE] as $namespace) {
            try {
                $fromDatabase = trim((string)$this->registry->get($namespace, self::REGISTRY_KEY, ''));
            } catch (\Throwable) {
                $fromDatabase = '';
            }
            if ($fromDatabase !== '') {
                return ['token' => $fromDatabase, 'source' => self::SOURCE_DATABASE];
            }
        }

        foreach ([self::EXTENSION_KEY, self::LEGACY_EXTENSION_KEY] as $extensionKey) {
            try {
                $fromConfiguration = trim((string)$this->readExtensionConfiguration($extensionKey));
            } catch (\Throwable) {
                $fromConfiguration = '';
            }
            if ($fromConfiguration !== '') {
                return ['token' => $fromConfiguration, 'source' => self::SOURCE_EXTENSION_CONFIGURATION];
            }
        }

        return ['token' => '', 'source' => self::SOURCE_NONE];
    }

    /**
     * The old extension is no longer installed, so ExtensionConfiguration::get() may not know its key; read the raw value.
     */
    private function readExtensionConfiguration(string $extensionKey): mixed
    {
        if ($extensionKey === self::EXTENSION_KEY) {
            return $this->extensionConfiguration->get($extensionKey, 'token');
        }

        return $GLOBALS['TYPO3_CONF_VARS']['EXTENSIONS'][$extensionKey]['token'] ?? '';
    }
}
