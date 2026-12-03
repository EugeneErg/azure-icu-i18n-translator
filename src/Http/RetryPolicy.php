<?php

declare(strict_types=1);

namespace EugeneErg\AzureIcuI18nTranslator\Http;

use function in_array;
use function is_numeric;
use function max;
use function min;

/**
 * When to ask again: too many requests (429) and server errors are temporary; a refused or bad request
 * is not. Waits double each time; a Retry-After header of the server wins, capped by
 * maxDelaySeconds.
 */
final readonly class RetryPolicy
{
    /**
     * @param int<1, max> $maxAttempts
     * @param list<int> $statuses
     */
    public function __construct(
        public int $maxAttempts = 3,
        public float $firstDelaySeconds = 1.0,
        public float $maxDelaySeconds = 30.0,
        public array $statuses = [408, 429, 500, 502, 503, 504],
    ) {
    }

    public static function none(): self
    {
        return new self(maxAttempts: 1);
    }

    public function shouldRetry(int $status, int $attempt): bool
    {
        return $attempt < $this->maxAttempts && in_array($status, $this->statuses, true);
    }

    /**
     * @param int<1, max> $attempt the attempt that has just failed
     */
    public function delay(int $attempt, string $retryAfter = ''): float
    {
        $delay = is_numeric($retryAfter) ? (float) $retryAfter : $this->firstDelaySeconds * 2 ** ($attempt - 1);

        return max(0.0, min($delay, $this->maxDelaySeconds));
    }
}
