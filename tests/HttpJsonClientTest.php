<?php

declare(strict_types=1);

namespace Tests;

use EugeneErg\AzureIcuI18nTranslator\Exceptions\InvalidResponseException;
use EugeneErg\AzureIcuI18nTranslator\Exceptions\TransportException;
use EugeneErg\AzureIcuI18nTranslator\Http\HttpJsonClient;
use EugeneErg\AzureIcuI18nTranslator\Http\RetryPolicy;
use Nyholm\Psr7\Factory\Psr17Factory;
use PHPUnit\Framework\Attributes\Test;
use PHPUnit\Framework\TestCase;
use Tests\Support\FakeHttp;
use Tests\Support\NetworkError;

/**
 * @internal
 */
final class HttpJsonClientTest extends TestCase
{
    /**
     * @var list<float>
     */
    private array $slept = [];

    #[Test]
    public function postsJsonWithTheHeaders(): void
    {
        $http = (new FakeHttp())->json(['ok' => true]);

        $this->assertSame(['ok' => true], $this->client($http)->post('https://x.test/a', ['text' => ['ä']], ['Authorization' => 'k']));
        $this->assertSame('POST', $http->requests[0]->getMethod());
        $this->assertSame('{"text":["ä"]}', (string) $http->requests[0]->getBody());
        $this->assertSame('application/json', $http->requests[0]->getHeaderLine('Content-Type'));
        $this->assertSame('application/json', $http->requests[0]->getHeaderLine('Accept'));
        $this->assertSame('k', $http->requests[0]->getHeaderLine('Authorization'));
    }

    #[Test]
    public function asksAgainOnATemporaryError(): void
    {
        $http = (new FakeHttp())->raw('busy', 429, ['Retry-After' => '2'])->raw('down', 503)->json([1]);

        $this->assertSame([1], $this->client($http)->get('https://x.test/l'));
        $this->assertSame([2.0, 2.0], $this->slept);
        $this->assertCount(3, $http->requests);
    }

    #[Test]
    public function givesUpAfterTheLastAttempt(): void
    {
        $http = (new FakeHttp())->raw('a', 503)->raw('b', 503)->raw('c', 503);

        $this->expectExceptionObject(new TransportException('Azure Translator answered HTTP 503: c', 503));

        $this->client($http)->get('https://x.test/l');
    }

    #[Test]
    public function theMessageOfAnErrorIsTold(): void
    {
        $http = (new FakeHttp())
            ->json(['error' => ['code' => 401000, 'message' => 'The request is not authorized.']], 401)
            ->json(['error' => 'Invalid API key'], 403)
            ->json(['odd' => true], 400)
            ->raw('"odd"', 400);
        $messages = [];

        for ($i = 0; $i < 4; ++$i) {
            try {
                $this->client($http)->get('https://x.test/l');
            } catch (TransportException $exception) {
                $messages[] = $exception->getMessage();
            }
        }

        $this->assertSame([
            'Azure Translator answered HTTP 401: The request is not authorized.',
            'Azure Translator answered HTTP 403: Invalid API key',
            'Azure Translator answered HTTP 400: {"odd":true}',
            'Azure Translator answered HTTP 400: "odd"',
        ], $messages);
    }

    #[Test]
    public function aNetworkErrorIsATransportError(): void
    {
        $this->expectException(TransportException::class);
        $this->expectExceptionMessage('The request to Azure Translator failed: refused');

        $this->client((new FakeHttp())->fail(new NetworkError('refused')))->get('https://x.test/l');
    }

    #[Test]
    public function anAnswerMustBeAJsonArrayOrObject(): void
    {
        try {
            $this->client((new FakeHttp())->raw('<html>'))->get('https://x.test/l');
            self::fail('No exception.');
        } catch (InvalidResponseException $exception) {
            $this->assertSame('Azure Translator answered with invalid JSON.', $exception->getMessage());
        }

        $this->expectExceptionObject(new InvalidResponseException('Azure Translator answered with a JSON scalar.'));
        $this->client((new FakeHttp())->raw('"text"'))->get('https://x.test/l');
    }

    #[Test]
    public function theRetryPolicyWaitsLongerEachTime(): void
    {
        $policy = new RetryPolicy(maxAttempts: 4, firstDelaySeconds: 0.5, maxDelaySeconds: 1.5);

        $this->assertSame(0.5, $policy->delay(1));
        $this->assertSame(1.0, $policy->delay(2));
        $this->assertSame(1.5, $policy->delay(3));
        $this->assertSame(1.5, $policy->delay(1, '90'));
        $this->assertTrue($policy->shouldRetry(429, 3));
        $this->assertFalse($policy->shouldRetry(403, 1));
        $this->assertFalse($policy->shouldRetry(429, 4));
        $this->assertFalse($policy->shouldRetry(400, 1));
        $this->assertFalse(RetryPolicy::none()->shouldRetry(429, 1));
    }

    #[Test]
    public function theDefaultSleepWaits(): void
    {
        $factory = new Psr17Factory();
        $client = new HttpJsonClient((new FakeHttp())->raw('', 429, ['Retry-After' => '0'])->json([]), $factory, $factory);

        $this->assertSame([], $client->get('https://x.test/l'));
    }

    private function client(FakeHttp $http): HttpJsonClient
    {
        $factory = new Psr17Factory();

        return new HttpJsonClient($http, $factory, $factory, sleep: function (float $seconds): void {
            $this->slept[] = $seconds;
        });
    }
}
