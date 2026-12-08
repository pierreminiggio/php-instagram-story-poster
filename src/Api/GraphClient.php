<?php

declare(strict_types=1);

namespace PierreMiniggio\InstagramStoryPoster\Api;

interface GraphClient
{
    /**
     * @param array<string, string> $params
     *
     * @return array<string, mixed> the decoded JSON answer
     *
     * @throws GraphException on an error answer, a network error or an answer that is not JSON
     */
    public function post(string $url, array $params): array;

    /**
     * @param array<string, string> $params
     *
     * @return array<string, mixed>
     *
     * @throws GraphException
     */
    public function get(string $url, array $params): array;
}
