<?php

declare(strict_types=1);

namespace EugeneErg\AzureIcuI18nTranslator\Client;

final readonly class TranslatedText
{
    /**
     * @param string $detectedLanguage the code Azure detected ("en", "zh-Hans"); empty when the source was given
     */
    public function __construct(
        public string $text,
        public string $detectedLanguage = '',
    ) {
    }
}
