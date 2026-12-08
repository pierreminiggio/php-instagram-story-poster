<?php

declare(strict_types=1);

namespace PierreMiniggio\InstagramStoryPosterTest\Support;

use PierreMiniggio\InstagramStoryPoster\Api\GraphClient;

/**
 * Answers Graph API calls with a handler (method, url, params) that returns an array or throws, and records them.
 */
final class FakeGraphClient implements GraphClient
{
    /** @var array<int, array{method: string, url: string, params: array<string, string>}> */
    public array $calls = [];

    /** @var callable(string, string, array<string, string>): array<string, mixed> */
    private $handler;

    /**
     * @param callable(string, string, array<string, string>): array<string, mixed> $handler
     */
    public function __construct(callable $handler)
    {
        $this->handler = $handler;
    }

    public function post(string $url, array $params): array
    {
        $this->calls[] = ['method' => 'POST', 'url' => $url, 'params' => $params];

        return ($this->handler)('POST', $url, $params);
    }

    public function get(string $url, array $params): array
    {
        $this->calls[] = ['method' => 'GET', 'url' => $url, 'params' => $params];

        return ($this->handler)('GET', $url, $params);
    }

    /**
     * @return array<int, string> "METHOD path" of every call, without host, version or query
     */
    public function summary(): array
    {
        return array_map(
            static fn (array $c): string => $c['method'] . ' ' . (string) preg_replace('~^https://graph\.facebook\.com/v[\d.]+~', '', $c['url']),
            $this->calls
        );
    }
}
