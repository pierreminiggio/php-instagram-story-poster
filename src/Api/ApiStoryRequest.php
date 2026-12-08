<?php

declare(strict_types=1);

namespace PierreMiniggio\InstagramStoryPoster\Api;

use PierreMiniggio\InstagramStoryPoster\InstagramStoryPosterException;

/**
 * Everything the API upload needs: the account and the stories to publish, in order.
 */
final class ApiStoryRequest
{
    /**
     * @param StoryMedia[] $medias one story per media, published in this order
     *
     * @throws InstagramStoryPosterException
     */
    public function __construct(public InstagramApiSettings $settings, public array $medias)
    {
        if ($medias === []) {
            throw new InstagramStoryPosterException('There is no story to publish.');
        }

        foreach ($medias as $media) {
            if (! $media instanceof StoryMedia) {
                throw new InstagramStoryPosterException('Every story media must be a StoryMedia.');
            }
        }

        $this->medias = array_values($medias);
    }
}
