<?php

declare(strict_types=1);

namespace OsmiumDigital\Monitor\Service;

/**
 * Reads the Composer state of the project for the Domain-Tool's auto-update (Documentation/auto-update.md). Read-only.
 *
 * - platform_php: config.platform.php from composer.json, the PHP version Composer resolves dependencies against
 * - lock_hash: SHA-256 of composer.lock, changes whenever installed packages change; lets the tool check after an update
 *   that the web server really runs the new state
 */
final class ComposerInfo
{
    /**
     * @return array{platform_php: ?string, lock_hash: ?string}|null null outside Composer mode or without composer.json
     */
    public function read(string $projectPath, bool $composerMode): ?array
    {
        if (!$composerMode) {
            return null;
        }

        $projectPath = rtrim($projectPath, '/');
        $manifestFile = $projectPath . '/composer.json';

        if (!is_file($manifestFile) || !is_readable($manifestFile)) {
            return null;
        }

        return [
            'platform_php' => $this->platformPhp($manifestFile),
            'lock_hash' => $this->lockHash($projectPath . '/composer.lock'),
        ];
    }

    private function platformPhp(string $manifestFile): ?string
    {
        try {
            $manifest = json_decode((string)file_get_contents($manifestFile), true, 64, JSON_THROW_ON_ERROR);
        } catch (\JsonException) {
            return null;
        }

        $version = is_array($manifest) ? ($manifest['config']['platform']['php'] ?? null) : null;

        return is_string($version) && preg_match('/^\d+(\.\d+){0,3}$/', trim($version)) === 1 ? trim($version) : null;
    }

    private function lockHash(string $lockFile): ?string
    {
        if (!is_file($lockFile) || !is_readable($lockFile)) {
            return null;
        }

        $hash = hash_file('sha256', $lockFile);

        return is_string($hash) ? 'sha256:' . $hash : null;
    }
}
