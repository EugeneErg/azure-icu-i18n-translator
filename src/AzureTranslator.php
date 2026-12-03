<?php

declare(strict_types=1);

namespace EugeneErg\AzureIcuI18nTranslator;

use EugeneErg\AzureIcuI18nTranslator\Client\AzureClient;
use EugeneErg\AzureIcuI18nTranslator\Exceptions\AzureExceptionInterface;
use EugeneErg\IcuI18nTranslator\BatchTranslatorInterface;
use EugeneErg\IcuI18nTranslator\DataTransferObjects\Variable;
use EugeneErg\IcuI18nTranslator\Exceptions\UnexpectedTranslateDirectionException;
use EugeneErg\IcuI18nTranslator\ValueObjects\Translated;
use Psr\SimpleCache\CacheInterface;
use Psr\SimpleCache\InvalidArgumentException;

use function array_keys;
use function array_map;
use function array_values;
use function count;
use function mb_strlen;

/**
 * Azure AI Translator as a provider of eugene-erg/icu-i18n-translator.
 *
 * Variables travel as HTML Azure leaves untranslated. Azure takes no context. Texts without words are not
 * sent. A batch is split into requests of at most $maxTexts texts and $maxCharacters characters: 100 and
 * 10,000 by default, what a container of Azure takes (the cloud takes 1,000 and 50,000).
 */
final class AzureTranslator implements BatchTranslatorInterface
{
    private Languages|null $languages = null;

    /**
     * @param int<1, max> $maxTexts
     * @param int<1, max> $maxCharacters
     * @param int<1, max> $cacheTtl seconds the languages are kept in the cache
     */
    public function __construct(
        private readonly AzureClient $client,
        private readonly int $maxTexts = 100,
        private readonly int $maxCharacters = 10_000,
        private readonly CacheInterface|null $cache = null,
        private readonly int $cacheTtl = 86_400,
        private readonly string $cacheKey = 'azure-icu-i18n-translator.languages',
    ) {
    }

    /**
     * @throws AzureExceptionInterface
     * @throws InvalidArgumentException
     * @throws UnexpectedTranslateDirectionException
     */
    public function translate(array $pattern, string $fromLocale, string $toLocale, string|null $context = null): array
    {
        return $this->translateBatch([array_values($pattern)], $fromLocale, $toLocale, $context)[0] ?? [];
    }

    /**
     * @throws AzureExceptionInterface
     * @throws InvalidArgumentException
     * @throws UnexpectedTranslateDirectionException
     */
    public function translateBatch(array $patterns, string $fromLocale, string $toLocale, string|null $context = null): array
    {
        $languages = $this->languages();
        $source = $languages->code($fromLocale);
        $target = $languages->code($toLocale);

        if ($source === null || $target === null) {
            throw new UnexpectedTranslateDirectionException("Azure Translator does not translate {$fromLocale} into {$toLocale}.");
        }

        $result = $patterns;
        $words = [];

        foreach ($patterns as $index => $pattern) {
            if (HtmlPattern::hasWords($pattern)) {
                $words[$index] = $pattern;
            }
        }

        foreach ($this->chunks($words) as $chunk) {
            $translations = $this->client->translate(array_values(array_map(HtmlPattern::encode(...), $chunk)), $target, $source);

            foreach (array_keys($chunk) as $position => $index) {
                $result[$index] = HtmlPattern::decode($translations[$position]->text, $patterns[$index]);
            }
        }

        return array_map(array_values(...), $result);
    }

    /**
     * @throws AzureExceptionInterface
     * @throws InvalidArgumentException
     * @throws UnexpectedTranslateDirectionException
     */
    public function translateWithDetect(array $pattern, string $toLocale, string|null $context = null): Translated
    {
        $target = $this->languages()->code($toLocale) ?? throw new UnexpectedTranslateDirectionException("Azure Translator does not translate into {$toLocale}.");
        $translation = $this->client->translate([HtmlPattern::encode($pattern)], $target)[0];

        return new Translated(
            $translation->detectedLanguage === '' ? '' : Languages::locale($translation->detectedLanguage),
            HtmlPattern::decode($translation->text, $pattern),
        );
    }

    /**
     * @throws AzureExceptionInterface
     * @throws InvalidArgumentException
     */
    public function canTranslate(string $toLocale, string|null $fromLocale = null): bool
    {
        $languages = $this->languages();

        return $languages->code($toLocale) !== null && ($fromLocale === null || $languages->code($fromLocale) !== null);
    }

    /**
     * @throws AzureExceptionInterface
     * @throws InvalidArgumentException
     */
    public function languages(): Languages
    {
        if ($this->languages !== null) {
            return $this->languages;
        }

        $cached = $this->cache?->get($this->cacheKey);

        if (!$cached instanceof Languages) {
            $cached = new Languages($this->client->languages());
            $this->cache?->set($this->cacheKey, $cached, $this->cacheTtl);
        }

        return $this->languages = $cached;
    }

    /**
     * @param array<int, array<string|Variable>> $patterns
     *
     * @return list<array<int, array<string|Variable>>>
     */
    private function chunks(array $patterns): array
    {
        $chunks = [];
        $chunk = [];
        $characters = 0;

        foreach ($patterns as $index => $pattern) {
            $size = mb_strlen(HtmlPattern::encode($pattern));

            if ($chunk !== [] && (count($chunk) === $this->maxTexts || $characters + $size > $this->maxCharacters)) {
                $chunks[] = $chunk;
                $chunk = [];
                $characters = 0;
            }

            $chunk[$index] = $pattern;
            $characters += $size;
        }

        if ($chunk !== []) {
            $chunks[] = $chunk;
        }

        return $chunks;
    }
}
