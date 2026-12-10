<?php

declare(strict_types=1);

namespace Siberfx\MpesaPayment\Tests\Concerns;

use GuzzleHttp\Client;
use GuzzleHttp\Handler\MockHandler;
use GuzzleHttp\HandlerStack;
use GuzzleHttp\Middleware;
use GuzzleHttp\Psr7\Response;
use Psr\Http\Message\RequestInterface;
use Psr\Log\LoggerInterface;
use Siberfx\MpesaPayment\Mpesa;

trait FakesHttp
{
    /** @var list<array{request: RequestInterface}> */
    protected array $history = [];

    protected MockHandler $mock;

    /**
     * @param array<string, mixed> $overrides
     */
    protected function mpesa(array $overrides = [], array $queue = [], ?LoggerInterface $logger = null): Mpesa
    {
        $this->mock = new MockHandler($queue);
        $this->history = [];

        $stack = HandlerStack::create($this->mock);
        $stack->push(Middleware::history($this->history));

        return Mpesa::make(array_replace_recursive([
            'default' => 'kenya',
            'accounts' => [
                'kenya' => [
                    'environment' => 'sandbox',
                    'consumer_key' => 'key',
                    'consumer_secret' => 'secret',
                    'shortcode' => '174379',
                    'passkey' => 'passkey',
                    'till_number' => '555555',
                    'initiator_name' => 'testapi',
                    'security_credential' => 'encrypted-credential',
                    'callbacks' => [
                        'stk' => 'https://example.test/stk',
                        'result' => 'https://example.test/result',
                        'timeout' => 'https://example.test/timeout',
                        'confirmation' => 'https://example.test/confirm',
                        'validation' => 'https://example.test/validate',
                    ],
                ],
            ],
            'http' => ['retry_delay_ms' => 0],
        ], $overrides), logger: $logger, http: new Client(['handler' => $stack]));
    }

    protected static function token(): Response
    {
        return self::json(['access_token' => 'token-123', 'expires_in' => '3599']);
    }

    /**
     * @param array<string, mixed> $body
     */
    protected static function json(array $body, int $status = 200): Response
    {
        return new Response($status, ['Content-Type' => 'application/json'], json_encode($body, JSON_THROW_ON_ERROR));
    }

    protected function request(int $index): RequestInterface
    {
        return $this->history[$index]['request'];
    }

    /**
     * @return array<string, mixed>
     */
    protected function body(int $index): array
    {
        return json_decode((string) $this->request($index)->getBody(), true, flags: JSON_THROW_ON_ERROR);
    }
}
