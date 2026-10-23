<?php

declare(strict_types=1);

namespace Seeyou\Monitor\Service;

use TYPO3\CMS\Core\Configuration\ExtensionConfiguration;

/**
 * The token comes from the environment variable SEEYOU_MONITOR_TOKEN or, if unset, from the extension configuration.
 */
final class TokenProvider
{
    public const ENVIRONMENT_VARIABLE = 'SEEYOU_MONITOR_TOKEN';

    public function __construct(private readonly ExtensionConfiguration $extensionConfiguration) {}

    public function getToken(): string
    {
        $fromEnvironment = getenv(self::ENVIRONMENT_VARIABLE);
        if (is_string($fromEnvironment) && trim($fromEnvironment) !== '') {
            return trim($fromEnvironment);
        }

        try {
            return trim((string)$this->extensionConfiguration->get('seeyou_monitor', 'token'));
        } catch (\Throwable) {
            return '';
        }
    }
}
