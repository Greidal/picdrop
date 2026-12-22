<?php

use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

final class UpdateTest extends TestCase
{
    #[DataProvider('versions')]
    public function testDetectsNewerReleases(string $latest, string $current, bool $newer): void
    {
        $this->assertSame($newer, isNewerVersion($latest, $current));
    }

    public static function versions(): array
    {
        return [
            'patch' => ['v0.6.4', 'v0.6.3', true],
            'numeric, not alphabetic' => ['v0.10.0', 'v0.9.0', true],
            'same' => ['v0.6.3', 'v0.6.3', false],
            'older' => ['v0.6.2', 'v0.6.3', false],
            'development build' => ['v0.6.4', 'dev', false],
            'pre-release' => ['v1.0.0-rc.1', 'v0.6.3', false],
        ];
    }

    public function testParsesAGitHubRelease(): void
    {
        $json = '{"tag_name":"v0.7.0","html_url":"https://github.com/Greidal/picdrop/releases/tag/v0.7.0"}';
        $this->assertSame(['version' => 'v0.7.0', 'url' => 'https://github.com/Greidal/picdrop/releases/tag/v0.7.0'], parseRelease($json));
    }

    public function testRejectsUnusableResponses(): void
    {
        $this->assertNull(parseRelease(''));
        $this->assertNull(parseRelease('{"message":"rate limit exceeded"}'));
        $this->assertNull(parseRelease('{"tag_name":"v0.7.0","html_url":"javascript:alert(1)"}'));
        $this->assertNull(parseRelease('{"tag_name":"<b>","html_url":"https://example.com"}'));
    }

    public function testChoosesTheMailRecipients(): void
    {
        $admins = static fn () => ['a@example.com', 'b@example.com'];
        $this->assertSame(['a@example.com', 'b@example.com'], updateMailRecipients('', true, $admins));
        $this->assertSame(['ops@example.com'], updateMailRecipients('ops@example.com', true, $admins));
        $this->assertSame(['ops@example.com', 'me@example.com'], updateMailRecipients('ops@example.com, me@example.com,ops@example.com,', true, $admins));
        $this->assertSame([], updateMailRecipients('off', true, $admins));
        $this->assertSame([], updateMailRecipients('ops@example.com', false, $admins));
    }
}
