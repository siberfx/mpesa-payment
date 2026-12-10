<?php

declare(strict_types=1);

namespace Siberfx\MpesaPayment\Http;

use GuzzleHttp\ClientInterface;
use GuzzleHttp\Exception\ConnectException;
use GuzzleHttp\Exception\GuzzleException;
use GuzzleHttp\RequestOptions;
use Psr\Log\LoggerInterface;
use Siberfx\MpesaPayment\Config\HttpOptions;
use Siberfx\MpesaPayment\Exceptions\ConnectionException;
use Siberfx\MpesaPayment\Exceptions\RequestException;

/**
 * Sends HTTP requests with safe retries, error mapping and redacted logging.
 *
 * Retry policy: money-moving (non-idempotent) requests are only retried when the
 * connection could not be established at all, so a payment is never sent twice.
 * Idempotent requests (tokens, sessions, queries) are also retried on timeouts,
 * HTTP 429 and HTTP 5xx.
 */
final readonly class Transport
{
    private const array REDACTED_KEYS = [
        'SecurityCredential',
        'Password',
        'Authorization',
        'initiator_password',
        'passkey',
        'access_token',
        'output_SessionID',
    ];

    /** cURL errors that guarantee the request never left the machine. */
    private const array PRE_CONNECT_ERRORS = [5, 6, 7];

    public function __construct(
        private ClientInterface $http,
        private HttpOptions $options,
        private LoggerInterface $logger,
    ) {
    }

    /**
     * @param array<string, mixed> $options Guzzle request options
     */
    public function send(string $method, string $url, array $options = [], bool $idempotent = false): ApiResponse
    {
        $options += [
            RequestOptions::TIMEOUT => $this->options->timeout,
            RequestOptions::CONNECT_TIMEOUT => $this->options->connectTimeout,
            RequestOptions::VERIFY => $this->options->verify,
            RequestOptions::HTTP_ERRORS => false,
        ];

        $options[RequestOptions::HEADERS] = ($options[RequestOptions::HEADERS] ?? []) + ['Accept' => 'application/json'];

        $attempt = 0;

        while (true) {
            $attempt++;

            $this->logger->debug('M-Pesa request', [
                'method' => $method,
                'url' => $url,
                'attempt' => $attempt,
                'payload' => $this->redact($options[RequestOptions::JSON] ?? $options[RequestOptions::QUERY] ?? []),
            ]);

            try {
                $response = $this->http->request($method, $url, $options);
            } catch (ConnectException $e) {
                if ($attempt <= $this->options->retries && $this->shouldRetryConnection($e, $idempotent)) {
                    $this->pause($attempt);

                    continue;
                }

                throw new ConnectionException('Unable to reach the M-Pesa API: '.$e->getMessage(), 0, $e);
            } catch (GuzzleException $e) {
                throw new ConnectionException('M-Pesa HTTP request failed: '.$e->getMessage(), 0, $e);
            }

            $status = $response->getStatusCode();
            $raw = (string) $response->getBody();
            $data = $this->decode($raw);

            if ($status < 400) {
                $this->logger->debug('M-Pesa response', ['status' => $status, 'body' => $this->redact($data)]);

                return new ApiResponse($status, $data, $raw);
            }

            if ($attempt <= $this->options->retries && $this->shouldRetryStatus($status, $idempotent)) {
                $this->pause($attempt);

                continue;
            }

            $this->logger->warning('M-Pesa API error', ['status' => $status, 'url' => $url, 'body' => $this->redact($data)]);

            throw RequestException::fromResponse($status, $data, $raw);
        }
    }

    private function shouldRetryConnection(ConnectException $e, bool $idempotent): bool
    {
        if ($idempotent) {
            return true;
        }

        $errno = $e->getHandlerContext()['errno'] ?? null;

        return in_array($errno, self::PRE_CONNECT_ERRORS, true);
    }

    private function shouldRetryStatus(int $status, bool $idempotent): bool
    {
        if ($status === 429) {
            return true;
        }

        return $idempotent && in_array($status, [500, 502, 503, 504], true);
    }

    private function pause(int $attempt): void
    {
        if ($this->options->retryDelayMs > 0) {
            usleep($this->options->retryDelayMs * 1000 * (2 ** ($attempt - 1)));
        }
    }

    /**
     * @return array<string, mixed>
     */
    private function decode(string $raw): array
    {
        if ($raw === '') {
            return [];
        }

        $decoded = json_decode($raw, true);

        return is_array($decoded) ? $decoded : ['raw' => $raw];
    }

    /**
     * @param array<array-key, mixed> $data
     * @return array<array-key, mixed>
     */
    private function redact(array $data): array
    {
        foreach ($data as $key => $value) {
            if (is_array($value)) {
                $data[$key] = $this->redact($value);
            } elseif (in_array($key, self::REDACTED_KEYS, true)) {
                $data[$key] = '[redacted]';
            }
        }

        return $data;
    }
}
