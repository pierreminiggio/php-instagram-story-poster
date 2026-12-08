<?php

declare(strict_types=1);

namespace PierreMiniggio\InstagramStoryPoster\Api;

final class CurlGraphClient implements GraphClient
{
    public function __construct(private int $timeoutSeconds = 60)
    {
    }

    public function post(string $url, array $params): array
    {
        return $this->send($url, $params, true);
    }

    public function get(string $url, array $params): array
    {
        return $this->send($url . '?' . http_build_query($params), [], false);
    }

    /**
     * @param array<string, string> $params
     *
     * @return array<string, mixed>
     */
    private function send(string $url, array $params, bool $post): array
    {
        if (preg_match('~^https://~i', $url) !== 1) {
            throw new GraphException('Only https URLs are allowed.');
        }

        $curl = curl_init($url);

        if ($curl === false) {
            throw new GraphException('Could not initialise curl.');
        }

        $options = [
            CURLOPT_RETURNTRANSFER => true,
            CURLOPT_TIMEOUT => $this->timeoutSeconds,
            CURLOPT_CONNECTTIMEOUT => 10,
            CURLOPT_PROTOCOLS => CURLPROTO_HTTPS,
        ];

        if ($post) {
            $options[CURLOPT_POST] = true;
            $options[CURLOPT_POSTFIELDS] = http_build_query($params);
        }

        curl_setopt_array($curl, $options);
        $body = curl_exec($curl);

        if ($body === false) {
            $error = curl_error($curl);
            curl_close($curl);

            // The message must not carry the URL: for a GET it holds the token.
            throw new GraphException('Request to the Graph API failed: ' . $error, 0, 0, true);
        }

        $status = (int) curl_getinfo($curl, CURLINFO_RESPONSE_CODE);
        curl_close($curl);

        return self::decode((string) $body, $status);
    }

    /**
     * @return array<string, mixed>
     */
    public static function decode(string $body, int $status): array
    {
        $data = json_decode($body, true);

        if (!is_array($data)) {
            throw new GraphException(
                'The Graph API answered HTTP ' . $status . ' with something that is not JSON.',
                0,
                0,
                $status >= 500
            );
        }

        if (isset($data['error']) && is_array($data['error'])) {
            $error = $data['error'];
            $code = (int) ($error['code'] ?? 0);
            $sub = (int) ($error['error_subcode'] ?? 0);

            throw new GraphException(
                'Graph API error ' . $code . ($sub !== 0 ? '/' . $sub : '') . ': '
                    . (string) ($error['error_user_msg'] ?? $error['message'] ?? 'unknown'),
                $code,
                $sub,
                ($error['is_transient'] ?? false) === true || in_array($code, [1, 2, 4, 17, 341], true)
            );
        }

        if ($status >= 400) {
            throw new GraphException('The Graph API answered HTTP ' . $status . '.', 0, 0, $status >= 500);
        }

        return $data;
    }
}
