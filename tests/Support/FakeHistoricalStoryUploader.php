<?php

declare(strict_types=1);

namespace PierreMiniggio\InstagramStoryPosterTest\Support;

use PierreMiniggio\InstagramStoryPoster\HistoricalStoryUploader;
use PierreMiniggio\InstagramStoryPoster\InstagramStoryPosterException;

/**
 * Stands for the GitHub Action upload: returns the given IDs, or fails with the given message, and records the calls.
 */
final class FakeHistoricalStoryUploader implements HistoricalStoryUploader
{
    /** @var array<int, array<string, mixed>> */
    public array $calls = [];

    /**
     * @param string[] $ids
     */
    public function __construct(private array $ids = ['legacy-1'], private ?string $failure = null)
    {
    }

    public function upload(
        string $token,
        string $owner,
        string $repo,
        int $refreshTime,
        int $retries,
        array $inputs,
        string $ref
    ): array {
        $this->calls[] = compact('token', 'owner', 'repo', 'refreshTime', 'retries', 'inputs', 'ref');

        if ($this->failure !== null) {
            throw new InstagramStoryPosterException($this->failure);
        }

        return $this->ids;
    }
}
