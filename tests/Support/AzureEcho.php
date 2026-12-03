<?php

declare(strict_types=1);

namespace Tests\Support;

use Closure;

use function array_map;
use function is_array;
use function is_string;

/**
 * Answers of Azure Translator: each text sent, through a function.
 */
final class AzureEcho
{
    /**
     * @param Closure(string): string $translate
     *
     * @return callable(array<mixed>): array<mixed>
     */
    public static function of(Closure $translate, string $detected = ''): callable
    {
        return static fn (array $body): array => array_map(
            static function (mixed $item) use ($translate, $detected): array {
                $text = is_array($item) && is_string($item['Text'] ?? null) ? $item['Text'] : '';
                $answer = ['translations' => [['text' => $translate($text), 'to' => 'de']]];

                return $detected === '' ? $answer : ['detectedLanguage' => ['language' => $detected, 'score' => 1.0]] + $answer;
            },
            $body,
        );
    }
}
