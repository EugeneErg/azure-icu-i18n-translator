<?php

declare(strict_types=1);

namespace EugeneErg\AzureIcuI18nTranslator\Client;

use EugeneErg\HttpProviderIcuI18nTranslator\Exceptions\InvalidResponseException;
use EugeneErg\HttpProviderIcuI18nTranslator\Exceptions\TransportException;
use EugeneErg\HttpProviderIcuI18nTranslator\Http\HttpJsonClient;
use SensitiveParameter;

use function array_keys;
use function array_map;
use function count;
use function http_build_query;
use function is_array;
use function is_string;
use function rtrim;

use const PHP_QUERY_RFC3986;

/**
 * Azure AI Translator, the Text Translation API 3.0.
 *
 * The endpoint is the global one by default; a resource with a custom domain or a virtual network gives its
 * own ("https://my-resource.cognitiveservices.azure.com/translator/text/v3.0"), a container its address.
 * A regional or multi-service resource needs its region.
 */
final readonly class AzureClient
{
    private HttpJsonClient $http;

    private string $endpoint;

    /**
     * @param string|null $region the region of the resource ("westeurope"); null for a global resource
     * @param string|null $category a custom model of Custom Translator; null for the general one
     */
    public function __construct(
        HttpJsonClient $http,
        #[SensitiveParameter]
        private string $key,
        private string|null $region = null,
        private string|null $category = null,
        string $endpoint = 'https://api.cognitive.microsofttranslator.com',
    ) {
        $this->http = $http->named('Azure Translator');
        $this->endpoint = rtrim($endpoint, '/');
    }

    /**
     * @param list<string> $texts HTML
     * @param string|null $source a code of Azure; null to detect
     *
     * @return list<TranslatedText> in the order of the texts
     *
     * @throws InvalidResponseException
     * @throws TransportException
     */
    public function translate(array $texts, string $target, string|null $source = null): array
    {
        $query = ['api-version' => '3.0', 'to' => $target, 'textType' => 'html'];

        if ($source !== null) {
            $query['from'] = $source;
        }

        if ($this->category !== null) {
            $query['category'] = $this->category;
        }

        $answer = $this->http->post(
            $this->endpoint . '/translate?' . http_build_query($query, '', '&', PHP_QUERY_RFC3986),
            array_map(static fn (string $text): array => ['Text' => $text], $texts),
            $this->headers(),
        );

        if (count($answer) !== count($texts)) {
            throw new InvalidResponseException('Azure Translator answered ' . count($answer) . ' translations for ' . count($texts) . ' texts.');
        }

        $result = [];

        foreach ($answer as $item) {
            $translations = is_array($item) ? $item['translations'] ?? null : null;
            $first = is_array($translations) ? $translations[0] ?? null : null;
            $text = is_array($first) ? $first['text'] ?? null : null;

            if (!is_array($item) || !is_string($text)) {
                throw new InvalidResponseException('Azure Translator answered a translation without a text.');
            }

            $detected = $item['detectedLanguage'] ?? null;
            $language = is_array($detected) ? $detected['language'] ?? '' : '';
            $result[] = new TranslatedText($text, is_string($language) ? $language : '');
        }

        return $result;
    }

    /**
     * The codes of the languages it translates, both ways.
     *
     * @return list<string>
     *
     * @throws InvalidResponseException
     * @throws TransportException
     */
    public function languages(): array
    {
        $answer = $this->http->get($this->endpoint . '/languages?api-version=3.0&scope=translation');
        $languages = $answer['translation'] ?? null;

        if (!is_array($languages)) {
            throw new InvalidResponseException('Azure Translator answered no languages.');
        }

        return array_map(strval(...), array_keys($languages));
    }

    /**
     * @return array<string, string>
     */
    private function headers(): array
    {
        $headers = ['Ocp-Apim-Subscription-Key' => $this->key];

        if ($this->region !== null) {
            $headers['Ocp-Apim-Subscription-Region'] = $this->region;
        }

        return $headers;
    }
}
