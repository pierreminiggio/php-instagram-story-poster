<?php

declare(strict_types=1);

namespace PierreMiniggio\InstagramStoryPoster\Api;

/**
 * Publishes stories with the Instagram Graph API (container flow): one STORIES container per media, a wait until
 * Instagram has fetched and processed it, then the publication.
 */
final class ApiStoryUploader
{
    /** @var callable(int): void */
    private $sleep;

    /**
     * @param callable(int): void|null $sleep waits that many seconds (the real sleep by default)
     * @param int $waitSeconds pause between two status checks
     * @param int $imageChecks status checks before giving up on a picture
     * @param int $videoChecks status checks before giving up on a video (Instagram needs longer to process them)
     */
    public function __construct(
        private GraphClient $graph,
        ?callable $sleep = null,
        private int $waitSeconds = 5,
        private int $imageChecks = 12,
        private int $videoChecks = 60
    ) {
        $this->sleep = $sleep ?? static function (int $seconds): void {
            sleep($seconds);
        };
    }

    /**
     * @return string[] the IDs of the published stories, in the order of the request
     *
     * @throws ApiStoryUploadException
     */
    public function upload(ApiStoryRequest $request): array
    {
        $ids = [];

        foreach ($request->medias as $media) {
            $ids[] = $this->uploadOne($request->settings, $media, $ids);
        }

        return $ids;
    }

    /**
     * @param string[] $publishedIds stories already live
     *
     * @throws ApiStoryUploadException
     */
    private function uploadOne(InstagramApiSettings $settings, StoryMedia $media, array $publishedIds): string
    {
        $base = $settings->graphBase();
        $number = count($publishedIds) + 1;

        $urlField = $media->isVideo() ? 'video_url' : 'image_url';

        try {
            $containerId = $this->id($this->graph->post($base . '/' . $settings->userId . '/media', [
                'media_type' => 'STORIES',
                $urlField => $media->url,
                'access_token' => $settings->accessToken,
            ]));
            $this->waitUntilReady($settings, $containerId, $media->isVideo(), $publishedIds);
        } catch (ApiStoryUploadException $e) {
            throw $e;
        } catch (GraphException $e) {
            // The container call only prepares the story: whatever went wrong, nothing is live because of it.
            throw new ApiStoryUploadException(
                'Story ' . $number . ' could not be prepared: ' . $e->getMessage(),
                $publishedIds,
                false,
                $e
            );
        }

        try {
            return $this->id($this->graph->post($base . '/' . $settings->userId . '/media_publish', [
                'creation_id' => $containerId,
                'access_token' => $settings->accessToken,
            ]));
        } catch (GraphException $e) {
            throw new ApiStoryUploadException(
                'Story ' . $number . ' could not be published: ' . $e->getMessage(),
                $publishedIds,
                ! $e->isDefinitiveAnswer(),
                $e
            );
        }
    }

    /**
     * @param string[] $publishedIds
     *
     * @throws ApiStoryUploadException
     * @throws GraphException
     */
    private function waitUntilReady(InstagramApiSettings $settings, string $containerId, bool $video, array $publishedIds): void
    {
        $maxChecks = $video ? $this->videoChecks : $this->imageChecks;

        for ($check = 1; $check <= $maxChecks; $check++) {
            $answer = $this->graph->get($settings->graphBase() . '/' . $containerId, [
                'fields' => 'status_code',
                'access_token' => $settings->accessToken,
            ]);
            $status = (string) ($answer['status_code'] ?? '');

            if ($status === 'FINISHED') {
                return;
            }

            if ($status === 'ERROR' || $status === 'EXPIRED') {
                throw new ApiStoryUploadException(
                    'Instagram reports container ' . $containerId . ' as ' . $status . '.',
                    $publishedIds
                );
            }

            if ($check < $maxChecks) {
                ($this->sleep)($this->waitSeconds);
            }
        }

        throw new ApiStoryUploadException(
            'Container ' . $containerId . ' is still not ready after ' . $maxChecks . ' checks.',
            $publishedIds
        );
    }

    /**
     * @param array<string, mixed> $answer
     *
     * @throws GraphException
     */
    private function id(array $answer): string
    {
        if (! isset($answer['id']) || (string) $answer['id'] === '') {
            throw new GraphException('The Graph API answered without an ID.');
        }

        return (string) $answer['id'];
    }
}
