<?php

declare(strict_types=1);

namespace PierreMiniggio\InstagramStoryPoster\Api;

use RuntimeException;

/**
 * An error answered by the Graph API (or an answer that cannot be understood). The message never holds the token.
 */
final class GraphException extends RuntimeException
{
    public function __construct(
        string $message,
        public int $graphCode = 0,
        public int $subcode = 0,
        public bool $transient = false
    ) {
        parent::__construct($message);
    }

    /**
     * True when the Graph API itself answered with an error: the call was understood and refused.
     * False (code 0) for a network error, a timeout or an answer that is not an API error: the call may or may not
     * have been carried out.
     */
    public function isDefinitiveAnswer(): bool
    {
        return $this->graphCode !== 0;
    }
}
