<?php

declare(strict_types=1);

namespace Tests;

use EugeneErg\AzureIcuI18nTranslator\AzureTranslator;
use EugeneErg\AzureIcuI18nTranslator\Client\AzureClient;
use EugeneErg\AzureIcuI18nTranslator\Languages;
use EugeneErg\HttpProviderIcuI18nTranslator\Http\HttpJsonClient;
use EugeneErg\IcuI18nTranslator\DataTransferObjects\Variable;
use EugeneErg\IcuI18nTranslator\Exceptions\UnexpectedTranslateDirectionException;
use Nyholm\Psr7\Factory\Psr17Factory;
use PHPUnit\Framework\Attributes\Test;
use PHPUnit\Framework\TestCase;
use Tests\Support\ArrayCache;
use Tests\Support\AzureEcho;
use Tests\Support\FakeHttp;

use function array_fill;
use function count;
use function str_repeat;
use function str_replace;

/**
 * @internal
 */
final class AzureTranslatorTest extends TestCase
{
    private static function withLanguages(): FakeHttp
    {
        return (new FakeHttp())->json(['translation' => ['en' => [], 'de' => [], 'ru' => []]]);
    }

    /**
     * @param int<1, max> $maxTexts
     * @param int<1, max> $maxCharacters
     */
    private static function translator(FakeHttp $http, int $maxTexts = 100, int $maxCharacters = 10_000, ArrayCache|null $cache = null): AzureTranslator
    {
        $factory = new Psr17Factory();

        return new AzureTranslator(new AzureClient(new HttpJsonClient($http, $factory, $factory), 'k'), $maxTexts, $maxCharacters, $cache, 3600);
    }

    #[Test]
    public function variablesSurviveTheTrip(): void
    {
        $http = self::withLanguages()->reply(AzureEcho::of(static fn (string $text): string => str_replace(['Hello', 'friends'], ['Hallo', 'Freunde'], $text)));

        $translated = self::translator($http)->translate(['Hello ', new Variable(0), ' & friends'], 'en_US', 'de_AT');

        $this->assertEquals(['Hallo ', new Variable(0), ' & Freunde'], $translated);
        $this->assertSame([['Text' => 'Hello <span translate="no">0</span> &amp; friends']], $http->body(1));
        $this->assertStringContainsString('to=de&textType=html&from=en', (string) $http->requests[1]->getUri());
    }

    #[Test]
    public function textsWithoutWordsAreNotSent(): void
    {
        $http = self::withLanguages()->reply(AzureEcho::of(static fn (string $text): string => 'T:' . $text));

        $translated = self::translator($http)->translateBatch([[new Variable(0), ' – 5'], ['Hi'], ['42']], 'en', 'de');

        $this->assertEquals([[new Variable(0), ' – 5'], ['T:Hi'], ['42']], $translated);
        $this->assertSame([['Text' => 'Hi']], $http->body(1));
    }

    #[Test]
    public function aBatchOfOnlyNumbersAsksNothing(): void
    {
        $http = self::withLanguages();

        $this->assertSame([['1'], []], self::translator($http)->translateBatch([['1'], []], 'en', 'de'));
        $this->assertCount(1, $http->requests);
    }

    #[Test]
    public function aBatchIsSplitByTheLimits(): void
    {
        $echo = AzureEcho::of(static fn (string $text): string => $text);
        $http = self::withLanguages()->reply($echo)->reply($echo)->reply($echo);

        $translated = self::translator($http, maxTexts: 3, maxCharacters: 100)->translateBatch([...array_fill(0, 4, ['word']), [str_repeat('a', 99)]], 'en', 'de');

        $this->assertCount(5, $translated);
        $this->assertSame([3, 1, 1], [count($http->body(1)), count($http->body(2)), count($http->body(3))]);
    }

    #[Test]
    public function theSourceLanguageCanBeDetected(): void
    {
        $http = self::withLanguages()
            ->reply(AzureEcho::of(static fn (string $text): string => 'Hallo', 'en'))
            ->reply(AzureEcho::of(static fn (string $text): string => 'Hallo'));
        $translator = self::translator($http);

        $first = $translator->translateWithDetect(['Hello'], 'de');
        $second = $translator->translateWithDetect(['Hello'], 'de');

        $this->assertSame(['en', ['Hallo']], [$first->locale, $first->pattern]);
        $this->assertSame('', $second->locale);
        $this->assertStringNotContainsString('from=', (string) $http->requests[1]->getUri());
    }

    #[Test]
    public function theDirectionsAreThoseOfAzure(): void
    {
        $translator = self::translator(self::withLanguages());

        $this->assertTrue($translator->canTranslate('de', 'en'));
        $this->assertTrue($translator->canTranslate('ru'));
        $this->assertTrue($translator->canTranslate('ru', 'de'));
        $this->assertFalse($translator->canTranslate('tlh'));
        $this->assertFalse($translator->canTranslate('de', 'tlh'));
    }

    #[Test]
    public function anUnknownSourceIsRefused(): void
    {
        $this->expectException(UnexpectedTranslateDirectionException::class);

        self::translator(self::withLanguages())->translate(['Hi'], 'tlh', 'de');
    }

    #[Test]
    public function anUnknownTargetIsRefusedWhenDetecting(): void
    {
        $this->expectException(UnexpectedTranslateDirectionException::class);

        self::translator(self::withLanguages())->translateWithDetect(['Hi'], 'tlh');
    }

    #[Test]
    public function theLanguagesAreAskedOnceAndCached(): void
    {
        $cache = new ArrayCache();
        $http = self::withLanguages();

        self::translator($http, cache: $cache)->canTranslate('de');
        self::translator($http, cache: $cache)->canTranslate('de');
        $translator = self::translator($http, cache: $cache);

        $this->assertSame($translator->languages(), $translator->languages());
        $this->assertCount(1, $http->requests);
        $this->assertInstanceOf(Languages::class, $cache->values['azure-icu-i18n-translator.languages']);
        $this->assertSame(3600, $cache->ttls['azure-icu-i18n-translator.languages']);
    }
}
