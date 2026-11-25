<?php

declare(strict_types=1);

namespace OsmiumDigital\Monitor\Tests\Unit;

use OsmiumDigital\Monitor\Service\ComposerInfo;
use PHPUnit\Framework\TestCase;

final class ComposerInfoTest extends TestCase
{
    private string $projectPath;

    protected function setUp(): void
    {
        $this->projectPath = sys_get_temp_dir() . '/composer-info-test-' . bin2hex(random_bytes(6));
        mkdir($this->projectPath);
    }

    protected function tearDown(): void
    {
        foreach (glob($this->projectPath . '/*') ?: [] as $file) {
            unlink($file);
        }
        rmdir($this->projectPath);
    }

    public function testReadsPlatformPhpAndLockHash(): void
    {
        file_put_contents($this->projectPath . '/composer.json', '{"config": {"platform": {"php": "8.2.0"}}}');
        file_put_contents($this->projectPath . '/composer.lock', '{"packages": []}');

        $result = (new ComposerInfo())->read($this->projectPath, true);

        self::assertSame('8.2.0', $result['platform_php']);
        self::assertSame('sha256:' . hash('sha256', '{"packages": []}'), $result['lock_hash']);
    }

    public function testLockHashChangesWithLockFile(): void
    {
        file_put_contents($this->projectPath . '/composer.json', '{}');
        file_put_contents($this->projectPath . '/composer.lock', '{"packages": [{"name": "a/b", "version": "1.0.0"}]}');
        $before = (new ComposerInfo())->read($this->projectPath, true)['lock_hash'];

        file_put_contents($this->projectPath . '/composer.lock', '{"packages": [{"name": "a/b", "version": "1.0.1"}]}');
        $after = (new ComposerInfo())->read($this->projectPath, true)['lock_hash'];

        self::assertNotSame($before, $after);
    }

    public function testMissingPlatformAndLockGiveNull(): void
    {
        file_put_contents($this->projectPath . '/composer.json', '{"name": "acme/site"}');

        self::assertSame(['platform_php' => null, 'lock_hash' => null], (new ComposerInfo())->read($this->projectPath, true));
    }

    public function testInvalidPlatformValueIsIgnored(): void
    {
        file_put_contents($this->projectPath . '/composer.json', '{"config": {"platform": {"php": "<?php echo 1"}}}');

        self::assertNull((new ComposerInfo())->read($this->projectPath, true)['platform_php']);
    }

    public function testBrokenComposerJsonGivesNullPlatform(): void
    {
        file_put_contents($this->projectPath . '/composer.json', '{broken');

        self::assertNull((new ComposerInfo())->read($this->projectPath, true)['platform_php']);
    }

    public function testNullOutsideComposerMode(): void
    {
        file_put_contents($this->projectPath . '/composer.json', '{}');

        self::assertNull((new ComposerInfo())->read($this->projectPath, false));
    }

    public function testNullWithoutComposerJson(): void
    {
        self::assertNull((new ComposerInfo())->read($this->projectPath, true));
    }
}
