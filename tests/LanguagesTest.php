<?php

declare(strict_types=1);

namespace Tests;

use EugeneErg\AzureIcuI18nTranslator\Languages;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\Attributes\Test;
use PHPUnit\Framework\TestCase;

/**
 * @internal
 */
final class LanguagesTest extends TestCase
{
    private static function languages(): Languages
    {
        return new Languages(['de', 'pt', 'pt-pt', 'fr', 'fr-ca', 'sr-Latn', 'zh-Hans', 'zh-Hant']);
    }

    #[Test]
    #[DataProvider('provideALocaleIsTheClosestCodeCases')]
    public function aLocaleIsTheClosestCode(string $locale, string|null $code): void
    {
        $this->assertSame($code, self::languages()->code($locale));
    }

    /**
     * @return iterable<string, array{string, string|null}>
     */
    public static function provideALocaleIsTheClosestCodeCases(): iterable
    {
        yield 'plain' => ['de_AT', 'de'];

        yield 'Brazilian is plain Portuguese' => ['pt_BR', 'pt'];

        yield 'European by region' => ['pt_PT', 'pt-pt'];

        yield 'Canadian French' => ['fr_CA', 'fr-ca'];

        yield 'by script' => ['sr_Latn_RS', 'sr-Latn'];

        yield 'traditional by script' => ['zh_Hant', 'zh-Hant'];

        yield 'traditional by region' => ['zh_HK', 'zh-Hant'];

        yield 'simplified' => ['zh', 'zh-Hans'];

        yield 'unknown' => ['tlh_Latn', null];
    }

    #[Test]
    public function codesBecomeLocales(): void
    {
        $this->assertSame('zh_Hans', Languages::locale('zh-Hans'));
        $this->assertSame('pt_PT', Languages::locale('pt-pt'));
        $this->assertCount(8, self::languages()->all());
    }
}
