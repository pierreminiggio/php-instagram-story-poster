<?php

declare(strict_types=1);

namespace PierreMiniggio\InstagramStoryPosterTest\Api;

use PHPUnit\Framework\TestCase;
use PierreMiniggio\InstagramStoryPoster\Api\ApiStoryRequest;
use PierreMiniggio\InstagramStoryPoster\Api\ApiStoryUploader;
use PierreMiniggio\InstagramStoryPoster\Api\ApiStoryUploadException;
use PierreMiniggio\InstagramStoryPoster\Api\GraphException;
use PierreMiniggio\InstagramStoryPoster\Api\InstagramApiSettings;
use PierreMiniggio\InstagramStoryPoster\Api\StoryMedia;
use PierreMiniggio\InstagramStoryPosterTest\Support\FakeGraphClient;

final class ApiStoryUploaderTest extends TestCase
{
    /** @var int[] */
    private array $sleeps = [];

    private function settings(): InstagramApiSettings
    {
        return new InstagramApiSettings('1789', 'TOKEN');
    }

    private function uploader(FakeGraphClient $graph, int $imageChecks = 4, int $videoChecks = 6): ApiStoryUploader
    {
        $this->sleeps = [];

        return new ApiStoryUploader($graph, function (int $seconds): void {
            $this->sleeps[] = $seconds;
        }, 5, $imageChecks, $videoChecks);
    }

    /**
     * Containers C1, C2... are created in order, report $statuses (one per check, FINISHED once exhausted) and publish as P1, P2...
     *
     * @param array<int, string> $statuses
     */
    private function graph(array $statuses = ['FINISHED']): FakeGraphClient
    {
        $containers = 0;
        $published = 0;
        $checks = [];

        return new FakeGraphClient(function (string $method, string $url, array $params) use (&$containers, &$published, &$checks, $statuses): array {
            if ($method === 'POST' && str_ends_with($url, '/1789/media')) {
                return ['id' => 'C' . ++$containers];
            }

            if ($method === 'POST' && str_ends_with($url, '/1789/media_publish')) {
                return ['id' => 'P' . ++$published];
            }

            $container = basename($url);
            $checks[$container] = ($checks[$container] ?? 0) + 1;

            return ['status_code' => $statuses[$checks[$container] - 1] ?? 'FINISHED'];
        });
    }

    public function testAPictureStoryIsCreatedCheckedAndPublished(): void
    {
        $graph = $this->graph();

        $ids = $this->uploader($graph)->upload(new ApiStoryRequest($this->settings(), [StoryMedia::image('https://m.test/a.jpg')]));

        $this->assertSame(['P1'], $ids);
        $this->assertSame(['POST /1789/media', 'GET /C1', 'POST /1789/media_publish'], $graph->summary());
        $this->assertSame(
            ['media_type' => 'STORIES', 'image_url' => 'https://m.test/a.jpg', 'access_token' => 'TOKEN'],
            $graph->calls[0]['params']
        );
        $this->assertSame(['fields' => 'status_code', 'access_token' => 'TOKEN'], $graph->calls[1]['params']);
        $this->assertSame(['creation_id' => 'C1', 'access_token' => 'TOKEN'], $graph->calls[2]['params']);
    }

    public function testAVideoStoryIsSentAsVideoUrl(): void
    {
        $graph = $this->graph();

        $this->uploader($graph)->upload(new ApiStoryRequest($this->settings(), [StoryMedia::video('https://m.test/a.mp4')]));

        $this->assertSame(
            ['media_type' => 'STORIES', 'video_url' => 'https://m.test/a.mp4', 'access_token' => 'TOKEN'],
            $graph->calls[0]['params']
        );
    }

    public function testTheVersionAndTheHostOfTheSettingsAreUsed(): void
    {
        $graph = $this->graph();
        $settings = new InstagramApiSettings('1789', 'TOKEN', 'v24.0', 'https://graph.instagram.com');

        $this->uploader($graph)->upload(new ApiStoryRequest($settings, [StoryMedia::image('https://m.test/a.jpg')]));

        $this->assertSame('https://graph.instagram.com/v24.0/1789/media', $graph->calls[0]['url']);
        $this->assertSame('https://graph.instagram.com/v24.0/C1', $graph->calls[1]['url']);
        $this->assertSame('https://graph.instagram.com/v24.0/1789/media_publish', $graph->calls[2]['url']);
    }

    public function testItWaitsWhileInstagramIsProcessing(): void
    {
        $graph = $this->graph(['IN_PROGRESS', 'IN_PROGRESS', 'FINISHED']);

        $ids = $this->uploader($graph)->upload(new ApiStoryRequest($this->settings(), [StoryMedia::image('https://m.test/a.jpg')]));

        $this->assertSame(['P1'], $ids);
        $this->assertSame([5, 5], $this->sleeps);
    }

    public function testVideosAreCheckedLongerThanPictures(): void
    {
        $never = $this->graph(array_fill(0, 20, 'IN_PROGRESS'));
        $this->expectApiFailure(fn () => $this->uploader($never)->upload(new ApiStoryRequest($this->settings(), [StoryMedia::video('https://m.test/a.mp4')])));
        $videoChecks = count(array_filter($never->summary(), static fn (string $c): bool => $c === 'GET /C1'));

        $never = $this->graph(array_fill(0, 20, 'IN_PROGRESS'));
        $this->expectApiFailure(fn () => $this->uploader($never)->upload(new ApiStoryRequest($this->settings(), [StoryMedia::image('https://m.test/a.jpg')])));
        $imageChecks = count(array_filter($never->summary(), static fn (string $c): bool => $c === 'GET /C1'));

        $this->assertSame(6, $videoChecks);
        $this->assertSame(4, $imageChecks);
    }

    public function testAStoryThatIsNeverReadyFailsWithoutPublishing(): void
    {
        $graph = $this->graph(array_fill(0, 10, 'IN_PROGRESS'));

        $e = $this->expectApiFailure(fn () => $this->uploader($graph)->upload(new ApiStoryRequest($this->settings(), [StoryMedia::image('https://m.test/a.jpg')])));

        $this->assertStringContainsString('still not ready after 4 checks', $e->getMessage());
        $this->assertTrue($e->shouldFallBack());
        $this->assertNotContains('POST /1789/media_publish', $graph->summary());
    }

    public function testAContainerInErrorFailsWithoutPublishing(): void
    {
        $graph = $this->graph(['ERROR']);

        $e = $this->expectApiFailure(fn () => $this->uploader($graph)->upload(new ApiStoryRequest($this->settings(), [StoryMedia::image('https://m.test/a.jpg')])));

        $this->assertStringContainsString('ERROR', $e->getMessage());
        $this->assertTrue($e->shouldFallBack());
        $this->assertNotContains('POST /1789/media_publish', $graph->summary());
    }

    public function testSeveralStoriesArePublishedInOrder(): void
    {
        $graph = $this->graph();

        $ids = $this->uploader($graph)->upload(new ApiStoryRequest($this->settings(), [
            StoryMedia::image('https://m.test/1.jpg'),
            StoryMedia::video('https://m.test/2.mp4'),
            StoryMedia::image('https://m.test/3.jpg'),
        ]));

        $this->assertSame(['P1', 'P2', 'P3'], $ids);
        $this->assertSame([
            'POST /1789/media', 'GET /C1', 'POST /1789/media_publish',
            'POST /1789/media', 'GET /C2', 'POST /1789/media_publish',
            'POST /1789/media', 'GET /C3', 'POST /1789/media_publish',
        ], $graph->summary());
    }

    public function testAFailureAfterAStoryWentLiveKeepsItsIdAndForbidsTheFallback(): void
    {
        $requests = 0;
        $graph = new FakeGraphClient(function (string $method, string $url) use (&$requests): array {
            if ($method === 'POST' && str_ends_with($url, '/media')) {
                if (++$requests === 2) {
                    throw new GraphException('Graph API error 9004: Media upload has failed', 9004);
                }

                return ['id' => 'C1'];
            }

            return $method === 'POST' ? ['id' => 'P1'] : ['status_code' => 'FINISHED'];
        });

        $e = $this->expectApiFailure(fn () => $this->uploader($graph)->upload(new ApiStoryRequest($this->settings(), [
            StoryMedia::image('https://m.test/1.jpg'),
            StoryMedia::image('https://m.test/2.jpg'),
        ])));

        $this->assertSame(['P1'], $e->getPublishedIds());
        $this->assertFalse($e->shouldFallBack());
        $this->assertStringContainsString('Story 2', $e->getMessage());
    }

    public function testARefusedPublicationMayBeFallenBackFrom(): void
    {
        $graph = new FakeGraphClient(function (string $method, string $url): array {
            if ($method === 'POST' && str_ends_with($url, '/media_publish')) {
                throw new GraphException('Graph API error 9007: The media is not ready', 9007);
            }

            return $method === 'POST' ? ['id' => 'C1'] : ['status_code' => 'FINISHED'];
        });

        $e = $this->expectApiFailure(fn () => $this->uploader($graph)->upload(new ApiStoryRequest($this->settings(), [StoryMedia::image('https://m.test/a.jpg')])));

        $this->assertFalse($e->mayHavePublished());
        $this->assertTrue($e->shouldFallBack());
    }

    public function testALostAnswerOnPublicationForbidsTheFallback(): void
    {
        $graph = new FakeGraphClient(function (string $method, string $url): array {
            if ($method === 'POST' && str_ends_with($url, '/media_publish')) {
                throw new GraphException('Request to the Graph API failed: Operation timed out', 0, 0, true);
            }

            return $method === 'POST' ? ['id' => 'C1'] : ['status_code' => 'FINISHED'];
        });

        $e = $this->expectApiFailure(fn () => $this->uploader($graph)->upload(new ApiStoryRequest($this->settings(), [StoryMedia::image('https://m.test/a.jpg')])));

        $this->assertTrue($e->mayHavePublished());
        $this->assertFalse($e->shouldFallBack());
        $this->assertSame([], $e->getPublishedIds());
    }

    public function testAnErrorWhileCreatingTheContainerMayBeFallenBackFrom(): void
    {
        $graph = new FakeGraphClient(function (): array {
            throw new GraphException('Request to the Graph API failed: Could not resolve host', 0, 0, true);
        });

        $e = $this->expectApiFailure(fn () => $this->uploader($graph)->upload(new ApiStoryRequest($this->settings(), [StoryMedia::image('https://m.test/a.jpg')])));

        $this->assertTrue($e->shouldFallBack());
        $this->assertStringContainsString('Could not resolve host', $e->getMessage());
    }

    public function testAnAnswerWithoutAnIdIsAFailure(): void
    {
        $graph = new FakeGraphClient(static fn (): array => ['unexpected' => 'answer']);

        $e = $this->expectApiFailure(fn () => $this->uploader($graph)->upload(new ApiStoryRequest($this->settings(), [StoryMedia::image('https://m.test/a.jpg')])));

        $this->assertStringContainsString('without an ID', $e->getMessage());
    }

    public function testTheTokenNeverAppearsInAFailureMessage(): void
    {
        $graph = $this->graph(['ERROR']);

        $e = $this->expectApiFailure(fn () => $this->uploader($graph)->upload(new ApiStoryRequest($this->settings(), [StoryMedia::image('https://m.test/a.jpg')])));

        $this->assertStringNotContainsString('TOKEN', $e->getMessage());
    }

    private function expectApiFailure(callable $call): ApiStoryUploadException
    {
        try {
            $call();
        } catch (ApiStoryUploadException $e) {
            return $e;
        }

        $this->fail('An ApiStoryUploadException was expected.');
    }
}
