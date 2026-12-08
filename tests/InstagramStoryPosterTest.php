<?php

declare(strict_types=1);

namespace PierreMiniggio\InstagramStoryPosterTest;

use PHPUnit\Framework\TestCase;
use PierreMiniggio\InstagramStoryPoster\Api\ApiStoryRequest;
use PierreMiniggio\InstagramStoryPoster\Api\ApiStoryUploader;
use PierreMiniggio\InstagramStoryPoster\Api\ApiStoryUploadException;
use PierreMiniggio\InstagramStoryPoster\Api\GraphException;
use PierreMiniggio\InstagramStoryPoster\Api\InstagramApiSettings;
use PierreMiniggio\InstagramStoryPoster\Api\StoryMedia;
use PierreMiniggio\InstagramStoryPoster\InstagramStoryPoster;
use PierreMiniggio\InstagramStoryPoster\InstagramStoryPosterException;
use PierreMiniggio\InstagramStoryPosterTest\Support\FakeGraphClient;
use PierreMiniggio\InstagramStoryPosterTest\Support\FakeHistoricalStoryUploader;

final class InstagramStoryPosterTest extends TestCase
{
    private function request(): ApiStoryRequest
    {
        return new ApiStoryRequest(new InstagramApiSettings('1789', 'TOKEN'), [StoryMedia::image('https://m.test/a.jpg')]);
    }

    private function poster(FakeHistoricalStoryUploader $historical, FakeGraphClient $graph, ?callable $onApiFailure = null): InstagramStoryPoster
    {
        return new InstagramStoryPoster($historical, new ApiStoryUploader($graph, static function (): void {
        }), $onApiFailure);
    }

    private function workingGraph(): FakeGraphClient
    {
        return new FakeGraphClient(static function (string $method, string $url): array {
            if ($method === 'GET') {
                return ['status_code' => 'FINISHED'];
            }

            return ['id' => str_ends_with($url, '/media_publish') ? 'API-STORY' : 'CONTAINER'];
        });
    }

    private function brokenGraph(string $message = 'Graph API error 190: Invalid OAuth access token', int $code = 190): FakeGraphClient
    {
        return new FakeGraphClient(static function () use ($message, $code): array {
            throw new GraphException($message, $code);
        });
    }

    public function testTheApiIsUsedAndTheHistoricalWayIsLeftAloneWhenItWorks(): void
    {
        $historical = new FakeHistoricalStoryUploader();

        $ids = $this->poster($historical, $this->workingGraph())->upload('gh-token', 'owner', 'repo', api: $this->request());

        $this->assertSame(['API-STORY'], $ids);
        $this->assertSame([], $historical->calls);
    }

    public function testTheHistoricalWayTakesOverWhenTheApiFails(): void
    {
        $historical = new FakeHistoricalStoryUploader(['legacy-1', 'legacy-2']);

        $ids = $this->poster($historical, $this->brokenGraph())->upload(
            'gh-token',
            'owner',
            'repo',
            15,
            2,
            ['username' => 'someone'],
            'develop',
            $this->request()
        );

        $this->assertSame(['legacy-1', 'legacy-2'], $ids);
        $this->assertSame([[
            'token' => 'gh-token',
            'owner' => 'owner',
            'repo' => 'repo',
            'refreshTime' => 15,
            'retries' => 2,
            'inputs' => ['username' => 'someone'],
            'ref' => 'develop',
        ]], $historical->calls);
    }

    public function testTheApiFailureIsReportedBeforeTheFallback(): void
    {
        $reported = [];
        $historical = new FakeHistoricalStoryUploader();

        $this->poster($historical, $this->brokenGraph(), function (ApiStoryUploadException $e) use (&$reported, $historical): void {
            $reported[] = [$e->getMessage(), count($historical->calls)];
        })->upload('gh-token', 'owner', 'repo', api: $this->request());

        $this->assertCount(1, $reported);
        $this->assertStringContainsString('Invalid OAuth access token', $reported[0][0]);
        $this->assertSame(0, $reported[0][1]);
    }

    public function testWithoutApiRequestOnlyTheHistoricalWayRuns(): void
    {
        $historical = new FakeHistoricalStoryUploader(['legacy-1']);
        $graph = $this->workingGraph();

        $ids = $this->poster($historical, $graph)->upload('gh-token', 'owner', 'repo');

        $this->assertSame(['legacy-1'], $ids);
        $this->assertSame([], $graph->calls);
        $this->assertSame(30, $historical->calls[0]['refreshTime']);
        $this->assertSame(0, $historical->calls[0]['retries']);
        $this->assertSame('main', $historical->calls[0]['ref']);
    }

    public function testNoFallbackWhenAStoryMayAlreadyBeLive(): void
    {
        $historical = new FakeHistoricalStoryUploader();
        $graph = new FakeGraphClient(static function (string $method, string $url): array {
            if ($method === 'POST' && str_ends_with($url, '/media_publish')) {
                throw new GraphException('Request to the Graph API failed: Operation timed out', 0, 0, true);
            }

            return $method === 'POST' ? ['id' => 'CONTAINER'] : ['status_code' => 'FINISHED'];
        });

        try {
            $this->poster($historical, $graph)->upload('gh-token', 'owner', 'repo', api: $this->request());
            $this->fail('The API failure should have been thrown.');
        } catch (ApiStoryUploadException $e) {
            $this->assertTrue($e->mayHavePublished());
        }

        $this->assertSame([], $historical->calls);
    }

    public function testNoFallbackOnceAStoryIsLive(): void
    {
        $historical = new FakeHistoricalStoryUploader();
        $creations = 0;
        $graph = new FakeGraphClient(static function (string $method, string $url) use (&$creations): array {
            if ($method === 'POST' && str_ends_with($url, '/media') && ++$creations === 2) {
                throw new GraphException('Graph API error 9004: Media upload has failed', 9004);
            }

            return $method === 'POST' ? ['id' => 'ID' . $creations] : ['status_code' => 'FINISHED'];
        });
        $request = new ApiStoryRequest(new InstagramApiSettings('1789', 'TOKEN'), [
            StoryMedia::image('https://m.test/1.jpg'),
            StoryMedia::image('https://m.test/2.jpg'),
        ]);

        try {
            $this->poster($historical, $graph)->upload('gh-token', 'owner', 'repo', api: $request);
            $this->fail('The API failure should have been thrown.');
        } catch (ApiStoryUploadException $e) {
            $this->assertSame(['ID1'], $e->getPublishedIds());
        }

        $this->assertSame([], $historical->calls);
    }

    public function testBothFailuresAreInTheMessage(): void
    {
        $historical = new FakeHistoricalStoryUploader([], 'Action failed: Error while blabla');

        try {
            $this->poster($historical, $this->brokenGraph())->upload('gh-token', 'owner', 'repo', api: $this->request());
            $this->fail('An exception was expected.');
        } catch (InstagramStoryPosterException $e) {
            $this->assertStringContainsString('Invalid OAuth access token', $e->getMessage());
            $this->assertStringContainsString('Error while blabla', $e->getMessage());
            $this->assertStringNotContainsString('TOKEN', $e->getMessage());
        }
    }

    public function testAnApiFailureIsStillCatchableAsAPosterException(): void
    {
        $this->expectException(InstagramStoryPosterException::class);

        $graph = new FakeGraphClient(static function (string $method, string $url): array {
            if ($method === 'POST' && str_ends_with($url, '/media_publish')) {
                throw new GraphException('Request to the Graph API failed: timeout', 0, 0, true);
            }

            return $method === 'POST' ? ['id' => 'CONTAINER'] : ['status_code' => 'FINISHED'];
        });

        $this->poster(new FakeHistoricalStoryUploader(), $graph)->upload('gh-token', 'owner', 'repo', api: $this->request());
    }
}
