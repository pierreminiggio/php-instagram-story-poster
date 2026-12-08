<?php

declare(strict_types=1);

namespace PierreMiniggio\InstagramStoryPosterTest\Api;

use PHPUnit\Framework\TestCase;
use PierreMiniggio\InstagramStoryPoster\Api\ApiStoryRequest;
use PierreMiniggio\InstagramStoryPoster\Api\InstagramApiSettings;
use PierreMiniggio\InstagramStoryPoster\Api\StoryMedia;
use PierreMiniggio\InstagramStoryPoster\InstagramStoryPosterException;

final class StoryRequestTest extends TestCase
{
    public function testSettingsBuildTheGraphBase(): void
    {
        $this->assertSame('https://graph.facebook.com/v23.0', (new InstagramApiSettings('1789', 'TOKEN'))->graphBase());
        $this->assertSame(
            'https://graph.instagram.com/v24.1',
            (new InstagramApiSettings('1789', 'TOKEN', 'v24.1', 'https://graph.instagram.com'))->graphBase()
        );
    }

    /**
     * @dataProvider badSettings
     *
     * @param array<int, string> $arguments
     */
    public function testBadSettingsAreRefused(array $arguments): void
    {
        $this->expectException(InstagramStoryPosterException::class);

        new InstagramApiSettings(...$arguments);
    }

    /**
     * @return array<string, array<int, array<int, string>>>
     */
    public function badSettings(): array
    {
        return [
            'empty user id' => [['', 'TOKEN']],
            'empty token' => [['1789', '  ']],
            'odd version' => [['1789', 'TOKEN', 'latest']],
            'http host' => [['1789', 'TOKEN', 'v23.0', 'http://graph.facebook.com']],
            'host with a path' => [['1789', 'TOKEN', 'v23.0', 'https://graph.facebook.com/v1.0']],
        ];
    }

    public function testMediaKnowsItsKind(): void
    {
        $this->assertFalse(StoryMedia::image('https://m.test/a.jpg')->isVideo());
        $this->assertTrue(StoryMedia::video('https://m.test/a.mp4')->isVideo());
    }

    /**
     * @dataProvider badMedia
     */
    public function testAMediaNeedsAPublicHttpsUrl(string $type, string $url): void
    {
        $this->expectException(InstagramStoryPosterException::class);

        new StoryMedia($type, $url);
    }

    /**
     * @return array<string, array<int, string>>
     */
    public function badMedia(): array
    {
        return [
            'http' => [StoryMedia::IMAGE, 'http://m.test/a.jpg'],
            'local file' => [StoryMedia::IMAGE, '/tmp/a.jpg'],
            'empty' => [StoryMedia::VIDEO, ''],
            'spaces' => [StoryMedia::IMAGE, 'https://m.test/a b.jpg'],
            'unknown kind' => ['gif', 'https://m.test/a.gif'],
        ];
    }

    public function testARequestNeedsAtLeastOneStory(): void
    {
        $this->expectException(InstagramStoryPosterException::class);

        new ApiStoryRequest(new InstagramApiSettings('1789', 'TOKEN'), []);
    }

    public function testARequestOnlyHoldsStoryMedias(): void
    {
        $this->expectException(InstagramStoryPosterException::class);

        new ApiStoryRequest(new InstagramApiSettings('1789', 'TOKEN'), ['https://m.test/a.jpg']);
    }
}
