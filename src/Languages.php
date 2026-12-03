<?php

declare(strict_types=1);

namespace EugeneErg\AzureIcuI18nTranslator;

use EugeneErg\HttpProviderIcuI18nTranslator\Languages\LocaleMatcher;

/**
 * The languages of Azure Translator and the ICU locales they are for: a locale is the closest code Azure has
 * ("sr_Latn" → "sr-Latn", "zh_TW" → "zh-Hant", "pt_PT" → "pt-pt", "pt_BR" → "pt", "de_AT" → "de").
 */
final readonly class Languages
{
    private LocaleMatcher $matcher;

    /**
     * @param list<string> $codes
     */
    public function __construct(private array $codes)
    {
        $this->matcher = new LocaleMatcher();
    }

    /**
     * @return list<string>
     */
    public function all(): array
    {
        return $this->codes;
    }

    public function code(string $locale): string|null
    {
        return $this->matcher->match($locale, $this->codes);
    }
}
