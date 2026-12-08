<?php

declare(strict_types=1);

namespace PierreMiniggio\InstagramStoryPoster\Api;

use PierreMiniggio\InstagramStoryPoster\InstagramStoryPosterException;
use Throwable;

/**
 * The API upload failed. It says whether anything may already be live, because the historical upload must not run
 * then: it would post the stories a second time.
 */
final class ApiStoryUploadException extends InstagramStoryPosterException
{
    /**
     * @param string[] $publishedIds stories that are certainly live
     * @param bool $mayHavePublished the failed call may have been carried out (network error, timeout, unreadable answer)
     */
    public function __construct(
        string $message,
        private array $publishedIds = [],
        private bool $mayHavePublished = false,
        ?Throwable $previous = null
    ) {
        parent::__construct($message, 0, $previous);
    }

    /**
     * @return string[]
     */
    public function getPublishedIds(): array
    {
        return $this->publishedIds;
    }

    public function mayHavePublished(): bool
    {
        return $this->mayHavePublished;
    }

    /** Safe to try the historical way: nothing was published and nothing may have been. */
    public function shouldFallBack(): bool
    {
        return $this->publishedIds === [] && ! $this->mayHavePublished;
    }
}
