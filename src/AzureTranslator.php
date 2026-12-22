<?php

declare(strict_types=1);

namespace EugeneErg\AzureIcuI18nTranslator;

use EugeneErg\AzureIcuI18nTranslator\Client\AzureClient;
use EugeneErg\AzureIcuI18nTranslator\Client\TranslatedText;
use EugeneErg\HttpProviderIcuI18nTranslator\Batch\Answer;
use EugeneErg\HttpProviderIcuI18nTranslator\Batch\Chunks;
use EugeneErg\HttpProviderIcuI18nTranslator\Batch\Requests;
use EugeneErg\HttpProviderIcuI18nTranslator\Cache\CachedValue;
use EugeneErg\HttpProviderIcuI18nTranslator\Exceptions\ProviderExceptionInterface;
use EugeneErg\HttpProviderIcuI18nTranslator\Languages\LocaleMatcher;
use EugeneErg\HttpProviderIcuI18nTranslator\Markup\HtmlPlaceholders;
use EugeneErg\IcuI18nTranslator\DataTransferObjects\TranslationRequest;
use EugeneErg\IcuI18nTranslator\DataTransferObjects\TranslationResult;
use EugeneErg\IcuI18nTranslator\Exceptions\UnexpectedTranslateDirectionException;
use EugeneErg\IcuI18nTranslator\TranslatorInterface;
use Psr\SimpleCache\CacheInterface;
use Psr\SimpleCache\InvalidArgumentException;

use function mb_strlen;

/**
 * Azure AI Translator as a provider of eugene-erg/icu-i18n-translator.
 *
 * Variables travel as HTML Azure leaves untranslated. Azure takes no context. Texts without words are not
 * sent. A request is split into requests of at most $maxTexts texts and $maxCharacters characters: 100 and
 * 10,000 by default, what a container of Azure takes (the cloud takes 1,000 and 50,000).
 */
final readonly class AzureTranslator implements TranslatorInterface
{
    private Requests $requests;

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
        $this->requests = new Requests(new HtmlPlaceholders(), new Chunks($maxTexts, $maxCharacters), mb_strlen(...));
        $this->languages = new CachedValue(Languages::class, $cacheKey, $cache, $cacheTtl);
    }

    /**
     * @throws InvalidArgumentException
     * @throws ProviderExceptionInterface
     * @throws UnexpectedTranslateDirectionException
     */
    public function translate(TranslationRequest $request): TranslationResult
    {
        $languages = $this->languages();
        $source = $request->fromLocale === null ? null : $languages->code($request->fromLocale);
        $target = $languages->code($request->toLocale);

        if ($target === null || ($source === null && $request->fromLocale !== null)) {
            throw new UnexpectedTranslateDirectionException('Azure Translator does not translate ' . ($request->fromLocale === null ? '' : $request->fromLocale . ' ') . 'into ' . $request->toLocale . '.');
        }

        return $this->requests->translate($request, fn (array $texts): array => array_map(
            static fn (TranslatedText $translation): Answer => new Answer($translation->text, $translation->detectedLanguage === '' ? null : LocaleMatcher::locale($translation->detectedLanguage)),
            $this->client->translate($texts, $target, $source),
        ));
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
