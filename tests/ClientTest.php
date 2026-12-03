<?php

declare(strict_types=1);

namespace Tests;

use EugeneErg\AzureIcuI18nTranslator\Client\AzureClient;
use EugeneErg\HttpProviderIcuI18nTranslator\Exceptions\InvalidResponseException;
use EugeneErg\HttpProviderIcuI18nTranslator\Http\HttpJsonClient;
use Nyholm\Psr7\Factory\Psr17Factory;
use PHPUnit\Framework\Attributes\Test;
use PHPUnit\Framework\TestCase;
use Tests\Support\FakeHttp;

/**
 * @internal
 */
final class ClientTest extends TestCase
{
    private static function client(FakeHttp $http, string|null $region = null, string|null $category = null, string $endpoint = 'https://api.cognitive.microsofttranslator.com'): AzureClient
    {
        $factory = new Psr17Factory();

        return new AzureClient(new HttpJsonClient($http, $factory, $factory), 'secret', $region, $category, $endpoint);
    }

    #[Test]
    public function translatesWithTheKeyAndTheRegionInHeaders(): void
    {
        $http = (new FakeHttp())->json([
            ['translations' => [['text' => 'Hallo', 'to' => 'de']]],
            ['translations' => [['text' => 'Welt', 'to' => 'de']]],
        ]);

        $result = self::client($http, 'westeurope', 'my-model')->translate(['Hello', 'World'], 'de', 'en');

        $this->assertSame('https://api.cognitive.microsofttranslator.com/translate?api-version=3.0&to=de&textType=html&from=en&category=my-model', (string) $http->requests[0]->getUri());
        $this->assertSame('secret', $http->requests[0]->getHeaderLine('Ocp-Apim-Subscription-Key'));
        $this->assertSame('westeurope', $http->requests[0]->getHeaderLine('Ocp-Apim-Subscription-Region'));
        $this->assertSame([['Text' => 'Hello'], ['Text' => 'World']], $http->body(0));
        $this->assertSame([['Hallo', ''], ['Welt', '']], [[$result[0]->text, $result[0]->detectedLanguage], [$result[1]->text, $result[1]->detectedLanguage]]);
    }

    #[Test]
    public function withoutASourceTheLanguageIsDetected(): void
    {
        $http = (new FakeHttp())->json([['detectedLanguage' => ['language' => 'zh-Hans', 'score' => 1.0], 'translations' => [['text' => 'Hallo', 'to' => 'de']]]]);

        $result = self::client($http, endpoint: 'https://my.cognitiveservices.azure.com/translator/text/v3.0/')->translate(['你好'], 'de');

        $this->assertSame('https://my.cognitiveservices.azure.com/translator/text/v3.0/translate?api-version=3.0&to=de&textType=html', (string) $http->requests[0]->getUri());
        $this->assertFalse($http->requests[0]->hasHeader('Ocp-Apim-Subscription-Region'));
        $this->assertSame('zh-Hans', $result[0]->detectedLanguage);
    }

    #[Test]
    public function languagesAreTheCodesOfTheTranslationScope(): void
    {
        $http = (new FakeHttp())->json(['translation' => ['de' => ['name' => 'German'], 'zh-Hans' => ['name' => 'Chinese Simplified']]]);

        $this->assertSame(['de', 'zh-Hans'], self::client($http)->languages());
        $this->assertSame('https://api.cognitive.microsofttranslator.com/languages?api-version=3.0&scope=translation', (string) $http->requests[0]->getUri());
    }

    #[Test]
    public function anAnswerWithoutLanguagesIsRefused(): void
    {
        $this->expectExceptionObject(new InvalidResponseException('Azure Translator answered no languages.'));

        self::client((new FakeHttp())->json(['dictionary' => []]))->languages();
    }

    #[Test]
    public function asManyTranslationsAsTextsAreAnswered(): void
    {
        $this->expectExceptionObject(new InvalidResponseException('Azure Translator answered 1 translations for 2 texts.'));

        self::client((new FakeHttp())->json([['translations' => [['text' => 'a']]]]))->translate(['x', 'y'], 'de');
    }

    #[Test]
    public function aTranslationWithoutTextIsRefused(): void
    {
        $this->expectExceptionObject(new InvalidResponseException('Azure Translator answered a translation without a text.'));

        self::client((new FakeHttp())->json([['translations' => []]]))->translate(['x'], 'de');
    }
}
