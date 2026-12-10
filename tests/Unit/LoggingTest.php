<?php

declare(strict_types=1);

namespace Siberfx\MpesaPayment\Tests\Unit;

use PHPUnit\Framework\TestCase;
use Psr\Log\AbstractLogger;
use Siberfx\MpesaPayment\Tests\Concerns\FakesHttp;
use Stringable;

final class LoggingTest extends TestCase
{
    use FakesHttp;

    public function test_daraja_access_token_is_redacted_from_logs(): void
    {
        $logger = $this->logger();

        $this->mpesa(queue: [
            self::token(),
            self::json(['ResponseCode' => '0', 'CheckoutRequestID' => 'ws_CO_1']),
        ], logger: $logger)->stk()->push(10, '0712345678', 'ORDER-1');

        $logged = json_encode($logger->records, JSON_THROW_ON_ERROR);

        self::assertStringNotContainsString('token-123', $logged);
        self::assertStringContainsString('[redacted]', $logged);
    }

    public function test_openapi_session_id_is_redacted_from_logs(): void
    {
        $logger = $this->logger();
        $publicKey = preg_replace('/-----[^-]+-----|\s+/', '', (string) file_get_contents(__DIR__.'/../fixtures/test-public.pem'));

        $this->mpesa([
            'accounts' => ['tanzania' => [
                'driver' => 'openapi',
                'market' => 'vodacomTZN',
                'api_key' => 'api-key',
                'public_key' => $publicKey,
                'service_provider_code' => '000000',
            ]],
        ], [
            self::json(['output_ResponseCode' => 'INS-0', 'output_SessionID' => 'session-secret-1']),
            self::json(['output_ResponseCode' => 'INS-0', 'output_TransactionID' => 'TX1'], 201),
        ], $logger)->openApi('tanzania')->c2b(1000, '0754123456', 'ORDER-1');

        $logged = json_encode($logger->records, JSON_THROW_ON_ERROR);

        self::assertStringNotContainsString('session-secret-1', $logged);
        self::assertStringContainsString('TX1', $logged);
    }

    private function logger(): AbstractLogger
    {
        return new class extends AbstractLogger {
            public array $records = [];

            public function log($level, string|Stringable $message, array $context = []): void
            {
                $this->records[] = ['level' => $level, 'message' => (string) $message, 'context' => $context];
            }
        };
    }
}
