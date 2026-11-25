<?php

declare(strict_types=1);

namespace OsmiumDigital\Monitor\Service;

use TYPO3\CMS\Core\Core\Environment;
use TYPO3\CMS\Core\Database\Connection;
use TYPO3\CMS\Core\Database\ConnectionPool;
use TYPO3\CMS\Core\Information\Typo3Version;
use TYPO3\CMS\Core\Package\PackageInterface;
use TYPO3\CMS\Core\Package\PackageManager;
use TYPO3\CMS\Core\Registry;
use TYPO3\CMS\Core\Utility\ExtensionManagementUtility;

/**
 * Collects the installation state in the format of protocol schema 1 (Documentation/protocol.md). Read-only.
 */
final class StatusCollector
{
    public const SCHEMA = 1;

    public const AGENT_NAME = 'osmium-digital/monitor';

    public const AGENT_VERSION = '2.1.0';

    public function __construct(
        private readonly PackageManager $packageManager,
        private readonly ConnectionPool $connectionPool,
        private readonly Registry $registry,
        private readonly ComposerInfo $composerInfo,
    ) {}

    /**
     * @return array<string, mixed>
     */
    public function collect(): array
    {
        return [
            'schema' => self::SCHEMA,
            'agent' => ['name' => self::AGENT_NAME, 'version' => self::AGENT_VERSION],
            'generated_at' => date('c'),
            'cms' => [
                'type' => 'typo3',
                'version' => (new Typo3Version())->getVersion(),
                'composer_mode' => Environment::isComposerMode(),
                'context' => (string)Environment::getContext(),
                'debug' => $this->isDebugOutputEnabled(),
            ],
            'php' => [
                'version' => PHP_VERSION,
                'extensions' => $this->phpExtensions(),
                'memory_limit' => ini_get('memory_limit') ?: null,
            ],
            'composer' => $this->composerInfo->read(Environment::getProjectPath(), Environment::isComposerMode()),
            'database' => $this->database(),
            'components' => $this->components(),
            'scheduler' => $this->scheduler(),
        ];
    }

    /**
     * Error details reach visitors when displayErrors is on, or depends on devIPmask and that matches everyone.
     */
    private function isDebugOutputEnabled(): bool
    {
        $sys = $GLOBALS['TYPO3_CONF_VARS']['SYS'] ?? [];
        $displayErrors = (int)($sys['displayErrors'] ?? -1);
        $devIpMask = trim((string)($sys['devIPmask'] ?? ''));

        return $displayErrors === 1
            || ($displayErrors === -1 && $devIpMask === '*')
            || !empty($GLOBALS['TYPO3_CONF_VARS']['FE']['debug']);
    }

    /**
     * @return list<string>
     */
    private function phpExtensions(): array
    {
        $extensions = array_map('strtolower', get_loaded_extensions());
        sort($extensions);

        return array_values(array_unique($extensions));
    }

    /**
     * @return array{type: ?string, version: ?string}
     */
    private function database(): array
    {
        try {
            $connection = $this->connectionPool->getConnectionByName(ConnectionPool::DEFAULT_CONNECTION_NAME);
            $driver = strtolower((string)($connection->getParams()['driver'] ?? ''));

            if (str_contains($driver, 'sqlite')) {
                return ['type' => 'sqlite', 'version' => (string)$connection->executeQuery('SELECT sqlite_version()')->fetchOne()];
            }
            if (str_contains($driver, 'pgsql')) {
                return ['type' => 'postgresql', 'version' => $this->numericVersion((string)$connection->executeQuery('SHOW server_version')->fetchOne())];
            }

            $version = (string)$connection->executeQuery('SELECT VERSION()')->fetchOne();

            return [
                'type' => str_contains(strtolower($version), 'mariadb') ? 'mariadb' : 'mysql',
                'version' => $this->numericVersion($version),
            ];
        } catch (\Throwable) {
            return ['type' => null, 'version' => null];
        }
    }

    /**
     * "10.11.6-MariaDB-1:10.11.6+maria~ubu2204" → "10.11.6"
     */
    private function numericVersion(string $version): ?string
    {
        return preg_match('/\d+(\.\d+){0,2}/', $version, $matches) === 1 ? $matches[0] : null;
    }

    /**
     * Third-party and own extensions; core extensions (typo3-cms-framework) share the core version and are left out.
     *
     * @return list<array<string, mixed>>
     */
    private function components(): array
    {
        $components = [];

        foreach ($this->packageManager->getAvailablePackages() as $package) {
            $key = $package->getPackageKey();

            // TYPO3 14 also lists the root project ("typo3/app"); extension keys never contain a slash.
            if ($package->getPackageMetaData()->isFrameworkType() || str_contains($key, '/')) {
                continue;
            }

            $composerName = $this->composerName($package);

            $components[] = [
                'type' => 'extension',
                'key' => $key,
                'name' => $this->title($package),
                'composer_name' => $composerName,
                'version' => $this->installedVersion($package, $composerName),
                'active' => $this->packageManager->isPackageActive($key),
                'update_version' => null,
            ];
        }

        usort($components, static fn (array $a, array $b): int => strcmp($a['key'], $b['key']));

        return $components;
    }

    /**
     * The title from ext_emconf.php; in Composer mode TYPO3's package metadata holds the Composer description instead.
     */
    private function title(PackageInterface $package): ?string
    {
        $file = $package->getPackagePath() . 'ext_emconf.php';

        if (is_file($file)) {
            $title = (static function (string $file, string $_EXTKEY): ?string {
                $EM_CONF = [];
                include $file;

                return $EM_CONF[$_EXTKEY]['title'] ?? null;
            })($file, $package->getPackageKey());

            if (is_string($title) && trim($title) !== '') {
                return trim($title);
            }
        }

        $title = $package->getPackageMetaData()->getTitle();

        return is_string($title) && $title !== '' && mb_strlen($title) <= 80 ? $title : null;
    }

    private function composerName(PackageInterface $package): ?string
    {
        $name = $package->getValueFromComposerManifest('name');

        return is_string($name) && str_contains($name, '/') ? $name : null;
    }

    /**
     * Composer knows the exact installed version; ext_emconf.php is the fallback for classic installations.
     */
    private function installedVersion(PackageInterface $package, ?string $composerName): ?string
    {
        if ($composerName !== null && class_exists(\Composer\InstalledVersions::class)) {
            try {
                if (\Composer\InstalledVersions::isInstalled($composerName)) {
                    $version = \Composer\InstalledVersions::getPrettyVersion($composerName);
                    if (is_string($version) && $version !== '' && !str_starts_with($version, 'dev-')) {
                        return ltrim($version, 'v');
                    }
                }
            } catch (\Throwable) {
                // Fall through to the metadata version.
            }
        }

        try {
            $version = $package->getPackageMetaData()->getVersion();
        } catch (\Error) {
            // TYPO3 14 throws for packages without any version (e.g. local path packages without "version" in composer.json).
            return null;
        }

        return is_string($version) && $version !== '' ? ltrim($version, 'v') : null;
    }

    /**
     * @return array{last_run: ?string, failed_tasks: int}|null
     */
    private function scheduler(): ?array
    {
        if (!ExtensionManagementUtility::isLoaded('scheduler')) {
            return null;
        }

        $lastRun = $this->registry->get('core', 'tx_scheduler_lastRun');
        $end = is_array($lastRun) ? (int)($lastRun['end'] ?? $lastRun['start'] ?? 0) : 0;

        try {
            $queryBuilder = $this->connectionPool->getQueryBuilderForTable('tx_scheduler_task');
            $failed = (int)$queryBuilder
                ->count('uid')
                ->from('tx_scheduler_task')
                ->where(
                    $queryBuilder->expr()->neq('lastexecution_failure', $queryBuilder->createNamedParameter('')),
                    $queryBuilder->expr()->eq('disable', $queryBuilder->createNamedParameter(0, Connection::PARAM_INT))
                )
                ->executeQuery()
                ->fetchOne();
        } catch (\Throwable) {
            $failed = 0;
        }

        return [
            'last_run' => $end > 0 ? date('c', $end) : null,
            'failed_tasks' => $failed,
        ];
    }
}
