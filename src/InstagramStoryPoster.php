<?php

namespace PierreMiniggio\InstagramStoryPoster;

use LogicException;
use PierreMiniggio\GithubActionRunStarterAndArtifactDownloader\GithubActionRunStarterAndArtifactDownloader;
use PierreMiniggio\InstagramStoryPoster\Api\ApiStoryRequest;
use PierreMiniggio\InstagramStoryPoster\Api\ApiStoryUploader;
use PierreMiniggio\InstagramStoryPoster\Api\ApiStoryUploadException;
use PierreMiniggio\InstagramStoryPoster\Api\CurlGraphClient;

class InstagramStoryPoster
{
    private HistoricalStoryUploader $historicalUploader;
    private ApiStoryUploader $apiUploader;

    /** @var callable(ApiStoryUploadException): void|null */
    private $onApiFailure;

    /**
     * @param callable(ApiStoryUploadException): void|null $onApiFailure called when the API upload failed and the
     *                                                                   historical way is about to take over (log it here)
     */
    public function __construct(
        ?HistoricalStoryUploader $historicalUploader = null,
        ?ApiStoryUploader $apiUploader = null,
        ?callable $onApiFailure = null
    )
    {
        $this->historicalUploader = $historicalUploader ?? new GithubActionStoryUploader();
        $this->apiUploader = $apiUploader ?? new ApiStoryUploader(new CurlGraphClient());
        $this->onApiFailure = $onApiFailure;
    }

    /**
     * With $api, the stories are published through the Instagram Graph API. If that fails, and only when nothing may
     * already be live (a second upload would post the stories twice), the historical GitHub Action upload takes over.
     * Without $api, only the historical upload runs, as before.
     *
     * $token, $owner, $repo, $refreshTime, $retries, $inputs and $ref are the historical upload's.
     *
     * @param array<string, mixed> $inputs
     * @param int $refreshTime in seconds
     *
     * @return string[] instagram story ids (Graph API media IDs when the API upload did the job)
     *
     * @throws InstagramStoryPosterException
     */
    public function upload(
        string $token,
        string $owner,
        string $repo,
        int $refreshTime = 30,
        int $retries = 0,
        array $inputs = [],
        string $ref = 'main',
        ?ApiStoryRequest $api = null
    ): array
    {
        if ($api === null) {
            return $this->historicalUploader->upload($token, $owner, $repo, $refreshTime, $retries, $inputs, $ref);
        }

        try {
            return $this->apiUploader->upload($api);
        } catch (ApiStoryUploadException $apiFailure) {
            if (! $apiFailure->shouldFallBack()) {
                throw $apiFailure;
            }
        }

        if ($this->onApiFailure !== null) {
            ($this->onApiFailure)($apiFailure);
        }

        try {
            return $this->historicalUploader->upload($token, $owner, $repo, $refreshTime, $retries, $inputs, $ref);
        } catch (InstagramStoryPosterException $historicalFailure) {
            throw new InstagramStoryPosterException(
                'API upload failed (' . $apiFailure->getMessage() . ') and so did the fallback ('
                    . $historicalFailure->getMessage() . ')',
                0,
                $historicalFailure
            );
        }
    }

    public function getRunnerAndDownloader(): GithubActionRunStarterAndArtifactDownloader
    {
        if (! $this->historicalUploader instanceof GithubActionStoryUploader) {
            throw new LogicException('The historical uploader is not the GitHub Action one.');
        }

        return $this->historicalUploader->getRunnerAndDownloader();
    }
}
