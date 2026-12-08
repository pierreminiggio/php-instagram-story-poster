<?php

declare(strict_types=1);

namespace PierreMiniggio\InstagramStoryPoster\Api;

use PierreMiniggio\InstagramStoryPoster\InstagramStoryPosterException;

/**
 * What the Instagram Graph API needs to publish for one professional account.
 */
final class InstagramApiSettings
{
    /**
     * @param string $userId Instagram user ID of the professional account
     * @param string $accessToken token allowed to publish (instagram_content_publish)
     * @param string $apiVersion e.g. v23.0
     * @param string $graphHost https://graph.facebook.com (default), or https://graph.instagram.com for an Instagram Login token
     *
     * @throws InstagramStoryPosterException
     */
    public function __construct(
        public string $userId,
        public string $accessToken,
        public string $apiVersion = 'v23.0',
        public string $graphHost = 'https://graph.facebook.com'
    ) {
        if (trim($userId) === '') {
            throw new InstagramStoryPosterException('The Instagram user ID is empty.');
        }

        if (trim($accessToken) === '') {
            throw new InstagramStoryPosterException('The Instagram access token is empty.');
        }

        if (preg_match('~^v\d+\.\d+$~', $apiVersion) !== 1) {
            throw new InstagramStoryPosterException('The Graph API version must look like v23.0.');
        }

        if (preg_match('~^https://[^/\s]+$~i', $graphHost) !== 1) {
            throw new InstagramStoryPosterException('The Graph API host must be an https origin without a path.');
        }
    }

    public function graphBase(): string
    {
        return $this->graphHost . '/' . $this->apiVersion;
    }
}
