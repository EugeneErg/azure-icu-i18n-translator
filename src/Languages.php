<?php

declare(strict_types=1);

namespace EugeneErg\AzureIcuI18nTranslator;

use Locale;

use function array_values;
use function in_array;
use function strtolower;

/**
 * The languages of Azure Translator and the ICU locales they are for: a locale is the closest code Azure
 * has, by script ("sr_Latn" → "sr-Latn", "zh_Hant" → "zh-Hant"), by region ("pt_PT" → "pt-pt",
 * "fr_CA" → "fr-ca"), else the language ("pt_BR" → "pt", "de_AT" → "de"); Chinese is simplified unless
 * written in Hant or in Taiwan, Hong Kong or Macau.
 */
final readonly class Languages
{
    private const TRADITIONAL = ['TW', 'HK', 'MO'];

    /**
     * @var array<string, string> by code in lower case
     */
    private array $codes;

    /**
     * @param list<string> $codes
     */
    public function __construct(array $codes)
    {
        $byCode = [];

        foreach ($codes as $code) {
            $byCode[strtolower($code)] = $code;
        }

        $this->codes = $byCode;
    }

    /**
     * The ICU locale of a code ("zh-Hans" → "zh_Hans", "pt-pt" → "pt_PT").
     */
    public static function locale(string $code): string
    {
        return Locale::canonicalize($code) ?? $code;
    }

    /**
     * @return list<string>
     */
    public function all(): array
    {
        return array_values($this->codes);
    }

    public function code(string $locale): string|null
    {
        $language = strtolower(Locale::getPrimaryLanguage($locale) ?? $locale);
        $script = Locale::getScript($locale) ?? '';
        $region = Locale::getRegion($locale) ?? '';
        $candidates = [];

        if ($language === 'zh') {
            $candidates = $script === 'Hant' || ($script === '' && in_array($region, self::TRADITIONAL, true)) ? ['zh-hant'] : ['zh-hans'];
        }

        if ($script !== '') {
            $candidates[] = $language . '-' . strtolower($script);
        }

        if ($region !== '') {
            $candidates[] = $language . '-' . strtolower($region);
        }

        $candidates[] = $language;

        foreach ($candidates as $candidate) {
            if (isset($this->codes[$candidate])) {
                return $this->codes[$candidate];
            }
        }

        return null;
    }
}
