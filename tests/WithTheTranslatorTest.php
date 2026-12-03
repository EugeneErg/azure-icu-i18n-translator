<?php

declare(strict_types=1);

namespace Tests;

use EugeneErg\AzureIcuI18nTranslator\AzureTranslator;
use EugeneErg\AzureIcuI18nTranslator\Client\AzureClient;
use EugeneErg\HttpProviderIcuI18nTranslator\Http\HttpJsonClient;
use EugeneErg\IcuI18nTranslator\Testing\InMemoryTranslator;
use Nyholm\Psr7\Factory\Psr17Factory;
use PHPUnit\Framework\Attributes\Test;
use PHPUnit\Framework\TestCase;
use Tests\Support\AzureEcho;
use Tests\Support\FakeHttp;

use function str_replace;

/**
 * Azure Translator behind the translator of eugene-erg/icu-i18n-translator.
 *
 * @internal
 */
final class WithTheTranslatorTest extends TestCase
{
    private static function languages(): FakeHttp
    {
        return (new FakeHttp())->json(['translation' => ['en' => [], 'de' => []]]);
    }

    private static function azure(FakeHttp $http): AzureTranslator
    {
        $factory = new Psr17Factory();

        return new AzureTranslator(new AzureClient(new HttpJsonClient($http, $factory, $factory), 'k'));
    }

    #[Test]
    public function anArgumentKeepsItsPlace(): void
    {
        $http = self::languages()->reply(AzureEcho::of(static fn (string $text): string => str_replace('Hello, ', 'Hallo, ', $text)));

        $translator = (new InMemoryTranslator(providers: [self::azure($http)]))->translator;

        $this->assertSame('Hallo, Ann!', $translator->translateMessage('Hello, {name}!', ['name' => 'Ann'], 'de', 'en'));
        $this->assertSame([['Text' => 'Hello, <span translate="no">0</span>!']], $http->body(1));
    }

    #[Test]
    public function aLostPlaceholderGoesToTheNextProvider(): void
    {
        $http = self::languages()->reply(AzureEcho::of(static fn (string $text): string => 'Hallo!'));

        $translator = (new InMemoryTranslator(dictionary: ['Hello, ' => 'Servus, '], providers: [self::azure($http)]))->translator;

        $this->assertSame('Servus, Ann!', $translator->translateMessage('Hello, {name}!', ['name' => 'Ann'], 'de', 'en'));
    }
}
