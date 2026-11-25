<?php

declare(strict_types=1);

namespace OsmiumDigital\Monitor\Tests\Unit;

use PHPUnit\Framework\TestCase;
use OsmiumDigital\Monitor\Service\RequestAuthenticator;

final class RequestAuthenticatorTest extends TestCase
{
    private const TOKEN = 'abcdefghijklmnopqrstuvwxyzABCDEFGHIJKLMNOPQRSTUV';

    private const NOW = 1792742400;

    private function sign(int $timestamp, string $host, string $token = self::TOKEN): string
    {
        return hash_hmac('sha256', $timestamp . "\n" . $host, $token);
    }

    public function testValidSignatureIsAccepted(): void
    {
        $subject = new RequestAuthenticator();

        self::assertTrue($subject->isValid(self::TOKEN, (string)self::NOW, $this->sign(self::NOW, 'beispiel.de'), 'beispiel.de', self::NOW));
    }

    public function testHostIsComparedCaseInsensitively(): void
    {
        $subject = new RequestAuthenticator();

        self::assertTrue($subject->isValid(self::TOKEN, (string)self::NOW, $this->sign(self::NOW, 'www.beispiel.de'), 'WWW.Beispiel.de', self::NOW));
    }

    public function testClockSkewOfFiveMinutesIsTolerated(): void
    {
        $subject = new RequestAuthenticator();
        $timestamp = self::NOW - 300;

        self::assertTrue($subject->isValid(self::TOKEN, (string)$timestamp, $this->sign($timestamp, 'beispiel.de'), 'beispiel.de', self::NOW));
    }

    public function testExpiredTimestampIsRejected(): void
    {
        $subject = new RequestAuthenticator();
        $timestamp = self::NOW - 301;

        self::assertFalse($subject->isValid(self::TOKEN, (string)$timestamp, $this->sign($timestamp, 'beispiel.de'), 'beispiel.de', self::NOW));
    }

    public function testWrongTokenIsRejected(): void
    {
        $subject = new RequestAuthenticator();

        self::assertFalse($subject->isValid(self::TOKEN, (string)self::NOW, $this->sign(self::NOW, 'beispiel.de', 'anderer-token'), 'beispiel.de', self::NOW));
    }

    public function testSignatureForOtherHostIsRejected(): void
    {
        $subject = new RequestAuthenticator();

        self::assertFalse($subject->isValid(self::TOKEN, (string)self::NOW, $this->sign(self::NOW, 'andere-seite.de'), 'beispiel.de', self::NOW));
    }

    public function testMissingValuesAreRejected(): void
    {
        $subject = new RequestAuthenticator();

        self::assertFalse($subject->isValid('', (string)self::NOW, $this->sign(self::NOW, 'beispiel.de', ''), 'beispiel.de', self::NOW));
        self::assertFalse($subject->isValid(self::TOKEN, '', $this->sign(self::NOW, 'beispiel.de'), 'beispiel.de', self::NOW));
        self::assertFalse($subject->isValid(self::TOKEN, '12ab', $this->sign(self::NOW, 'beispiel.de'), 'beispiel.de', self::NOW));
        self::assertFalse($subject->isValid(self::TOKEN, (string)self::NOW, '', 'beispiel.de', self::NOW));
    }
}
