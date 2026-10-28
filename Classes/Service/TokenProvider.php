<?php

declare(strict_types=1);

namespace Seeyou\Monitor\Service;

use TYPO3\CMS\Core\Configuration\ExtensionConfiguration;
use TYPO3\CMS\Core\Registry;

/**
 * The token comes from the environment variable SEEYOU_MONITOR_TOKEN, then from the database (sys_registry, set in the
 * backend module "seeyou Monitor"), then from the extension configuration. The database survives deployments that
 * overwrite config/system/settings.php.
 */
final class TokenProvider
{
    public const ENVIRONMENT_VARIABLE = 'SEEYOU_MONITOR_TOKEN';

    public const REGISTRY_NAMESPACE = 'seeyou_monitor';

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
    }

    public function removeStoredToken(): void
    {
        $this->registry->remove(self::REGISTRY_NAMESPACE, self::REGISTRY_KEY);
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
        $fromEnvironment = getenv(self::ENVIRONMENT_VARIABLE);
        if (is_string($fromEnvironment) && trim($fromEnvironment) !== '') {
            return ['token' => trim($fromEnvironment), 'source' => self::SOURCE_ENVIRONMENT];
        }

        try {
            $fromDatabase = trim((string)$this->registry->get(self::REGISTRY_NAMESPACE, self::REGISTRY_KEY, ''));
        } catch (\Throwable) {
            $fromDatabase = '';
        }
        if ($fromDatabase !== '') {
            return ['token' => $fromDatabase, 'source' => self::SOURCE_DATABASE];
        }

        try {
            $fromConfiguration = trim((string)$this->extensionConfiguration->get('seeyou_monitor', 'token'));
        } catch (\Throwable) {
            $fromConfiguration = '';
        }
        if ($fromConfiguration !== '') {
            return ['token' => $fromConfiguration, 'source' => self::SOURCE_EXTENSION_CONFIGURATION];
        }

        return ['token' => '', 'source' => self::SOURCE_NONE];
    }
}
