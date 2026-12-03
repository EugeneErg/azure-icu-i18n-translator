<?php

declare(strict_types=1);

namespace EugeneErg\AzureIcuI18nTranslator;

use EugeneErg\AzureIcuI18nTranslator\Client\AzureClient;
use EugeneErg\HttpProviderIcuI18nTranslator\Batch\Chunks;
use EugeneErg\HttpProviderIcuI18nTranslator\Cache\CachedValue;
use EugeneErg\HttpProviderIcuI18nTranslator\Exceptions\ProviderExceptionInterface;
use EugeneErg\HttpProviderIcuI18nTranslator\Languages\LocaleMatcher;
use EugeneErg\HttpProviderIcuI18nTranslator\Markup\HtmlPlaceholders;
use EugeneErg\HttpProviderIcuI18nTranslator\Markup\Words;
use EugeneErg\IcuI18nTranslator\BatchTranslatorInterface;
use EugeneErg\IcuI18nTranslator\Exceptions\UnexpectedTranslateDirectionException;
use EugeneErg\IcuI18nTranslator\ValueObjects\Translated;
use Psr\SimpleCache\CacheInterface;
use Psr\SimpleCache\InvalidArgumentException;

use function array_filter;
use function array_keys;
use function array_map;
use function array_values;
use function mb_strlen;

/**
 * Azure AI Translator as a provider of eugene-erg/icu-i18n-translator.
 *
 * Variables travel as HTML Azure leaves untranslated. Azure takes no context. Texts without words are not
 * sent. A batch is split into requests of at most $maxTexts texts and $maxCharacters characters: 100 and
 * 10,000 by default, what a container of Azure takes (the cloud takes 1,000 and 50,000).
 */
final readonly class AzureTranslator implements BatchTranslatorInterface
{
    private HtmlPlaceholders $markup;

    private Chunks $chunks;

    /**
     * @var CachedValue<Languages>
     */
    private CachedValue $languages;

    /**
     * @param int<1, max> $maxTexts
     * @param int<1, max> $maxCharacters
     * @param int<1, max> $cacheTtl seconds the languages are kept in the cache
     */
    public function __construct(
        private AzureClient $client,
        int $maxTexts = 100,
        int $maxCharacters = 10_000,
        CacheInterface|null $cache = null,
        int $cacheTtl = 86_400,
        string $cacheKey = 'azure-icu-i18n-translator.languages',
    ) {
        $this->markup = new HtmlPlaceholders();
        $this->chunks = new Chunks($maxTexts, $maxCharacters);
        $this->languages = new CachedValue(Languages::class, $cacheKey, $cache, $cacheTtl);
    }

    /**
     * @throws InvalidArgumentException
     * @throws ProviderExceptionInterface
     * @throws UnexpectedTranslateDirectionException
     */
    public function translate(array $pattern, string $fromLocale, string $toLocale, string|null $context = null): array
    {
        return $this->translateBatch([array_values($pattern)], $fromLocale, $toLocale, $context)[0] ?? [];
    }

    /**
     * @throws InvalidArgumentException
     * @throws ProviderExceptionInterface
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
        $encoded = array_map($this->markup->encode(...), array_filter($patterns, Words::in(...)));

        foreach ($this->chunks->split($encoded, mb_strlen(...)) as $chunk) {
            $translations = $this->client->translate(array_values($chunk), $target, $source);

            foreach (array_keys($chunk) as $position => $index) {
                $result[$index] = $this->markup->decode($translations[$position]->text, $patterns[$index]);
            }
        }

        return array_map(array_values(...), $result);
    }

    /**
     * @throws InvalidArgumentException
     * @throws ProviderExceptionInterface
     * @throws UnexpectedTranslateDirectionException
     */
    public function translateWithDetect(array $pattern, string $toLocale, string|null $context = null): Translated
    {
        $target = $this->languages()->code($toLocale) ?? throw new UnexpectedTranslateDirectionException("Azure Translator does not translate into {$toLocale}.");
        $translation = $this->client->translate([$this->markup->encode($pattern)], $target)[0];

        return new Translated(
            $translation->detectedLanguage === '' ? '' : LocaleMatcher::locale($translation->detectedLanguage),
            $this->markup->decode($translation->text, $pattern),
        );
    }

    /**
     * @throws InvalidArgumentException
     * @throws ProviderExceptionInterface
     */
    public function canTranslate(string $toLocale, string|null $fromLocale = null): bool
    {
        $languages = $this->languages();

        return $languages->code($toLocale) !== null && ($fromLocale === null || $languages->code($fromLocale) !== null);
    }

    /**
     * @throws InvalidArgumentException
     * @throws ProviderExceptionInterface
     */
    public function languages(): Languages
    {
        return $this->languages->get(fn (): Languages => new Languages($this->client->languages()));
    }
}
