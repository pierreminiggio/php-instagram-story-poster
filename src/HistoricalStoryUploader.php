<?php

namespace PierreMiniggio\InstagramStoryPoster;

/**
 * The historical way of posting stories: a GitHub Action that logs in to Instagram and posts them.
 */
interface HistoricalStoryUploader
{
    /**
     * @param array<string, mixed> $inputs
     * @param int $refreshTime in seconds
     *
     * @return string[] instagram story ids
     *
     * @throws InstagramStoryPosterException
     */
    public function upload(
        string $token,
        string $owner,
        string $repo,
        int $refreshTime,
        int $retries,
        array $inputs,
        string $ref
    ): array;
}
