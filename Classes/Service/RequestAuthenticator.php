<?php

declare(strict_types=1);

namespace Seeyou\Monitor\Service;

/**
 * Checks the signature of a request from the seeyou Domain-Tool:
 * hex(HMAC-SHA256(token, timestamp . "\n" . host)), timestamp within MAX_CLOCK_SKEW seconds.
 */
final class RequestAuthenticator
{
    public const MAX_CLOCK_SKEW = 300;

    public function isValid(string $token, string $timestamp, string $signature, string $host, int $now): bool
    {
        if ($token === '' || $signature === '' || !ctype_digit($timestamp)) {
            return false;
        }

        if (abs($now - (int)$timestamp) > self::MAX_CLOCK_SKEW) {
            return false;
        }

        $expected = hash_hmac('sha256', $timestamp . "\n" . strtolower($host), $token);

        return hash_equals($expected, strtolower($signature));
    }
}
