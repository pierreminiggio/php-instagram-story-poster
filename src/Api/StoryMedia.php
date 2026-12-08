<?php

declare(strict_types=1);

namespace PierreMiniggio\InstagramStoryPoster\Api;

use PierreMiniggio\InstagramStoryPoster\InstagramStoryPosterException;

/**
 * One story to publish: Instagram downloads the picture (JPEG) or the video from its public https URL.
 */
final class StoryMedia
{
    public const IMAGE = 'image';
    public const VIDEO = 'video';

    /**
     * @throws InstagramStoryPosterException
     */
    public function __construct(public string $type, public string $url)
    {
        if ($type !== self::IMAGE && $type !== self::VIDEO) {
            throw new InstagramStoryPosterException('A story media is an image or a video, not "' . $type . '".');
        }

        if (preg_match('~^https://[^\s]+$~i', $url) !== 1 || filter_var($url, FILTER_VALIDATE_URL) === false) {
            throw new InstagramStoryPosterException('A story media needs a public https URL.');
        }
    }

    public static function image(string $url): self
    {
        return new self(self::IMAGE, $url);
    }

    public static function video(string $url): self
    {
        return new self(self::VIDEO, $url);
    }

    public function isVideo(): bool
    {
        return $this->type === self::VIDEO;
    }
}
