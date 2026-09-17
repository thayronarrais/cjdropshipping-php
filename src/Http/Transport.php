<?php

declare(strict_types=1);

namespace Thayron\CjDropshipping\Http;

use Psr\Http\Client\ClientExceptionInterface;
use Psr\Http\Client\ClientInterface;
use Psr\Http\Message\RequestFactoryInterface;
use Psr\Http\Message\StreamFactoryInterface;
use Thayron\CjDropshipping\Config;
use Thayron\CjDropshipping\Exceptions\RateLimitException;
use Thayron\CjDropshipping\Exceptions\ServerException;
use Thayron\CjDropshipping\Exceptions\TransportException;

final class Transport
{
    public function __construct(
        private readonly Config $config,
        private readonly ClientInterface $httpClient,
        private readonly RequestFactoryInterface $requestFactory,
        private readonly StreamFactoryInterface $streamFactory,
        private readonly Sleeper $sleeper = new NativeSleeper,
        private readonly ErrorMapper $errorMapper = new ErrorMapper,
    ) {}

    /**
     * Send a request and return the `data` of the CJ envelope.
     *
     * GET rate limit, server and network failures are retried with exponential backoff.
     * Writes are not automatically repeated after these failures.
     *
     * @param  array<string, mixed>  $query
     * @param  array<string, mixed>|null  $body
     */
    public function send(string $method, string $path, array $query = [], ?array $body = null, #[\SensitiveParameter] ?string $accessToken = null, bool $preserveDecimals = false, bool $requireSuccessEnvelope = false): mixed
    {
        $attempt = 0;
        $isGet = strtoupper($method) === 'GET';

        while (true) {
            try {
                return $this->sendOnce($method, $path, $query, $body, $accessToken, $preserveDecimals, $requireSuccessEnvelope);
            } catch (TransportException $exception) {
                if (! $isGet || $attempt >= $this->config->maxRetries) {
                    throw $exception;
                }

                $this->sleeper->sleep($this->backoffDelay($attempt));
                $attempt++;
            } catch (RateLimitException|ServerException $exception) {
                if (! $isGet || $attempt >= $this->config->maxRetries) {
                    throw $exception;
                }

                $this->sleeper->sleep($this->backoffDelay($attempt));
                $attempt++;
            }
        }
    }

    /**
     * @param  array<string, mixed>  $query
     * @param  array<string, mixed>|null  $body
     */
    private function sendOnce(string $method, string $path, array $query, ?array $body, #[\SensitiveParameter] ?string $accessToken, bool $preserveDecimals, bool $requireSuccessEnvelope): mixed
    {
        $uri = rtrim($this->config->baseUri, '/').'/'.ltrim($path, '/');
        $queryString = $this->buildQuery($query);

        if ($queryString !== '') {
            $uri .= '?'.$queryString;
        }

        $request = $this->requestFactory
            ->createRequest(strtoupper($method), $uri)
            ->withHeader('Accept', 'application/json');

        if ($accessToken !== null) {
            $request = $request->withHeader('CJ-Access-Token', $accessToken);
        }

        if ($body !== null) {
            $json = $body === []
                ? '{}'
                : json_encode($body, JSON_THROW_ON_ERROR | JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE);

            $request = $request
                ->withHeader('Content-Type', 'application/json')
                ->withBody($this->streamFactory->createStream($json));
        }

        try {
            $response = $this->httpClient->sendRequest($request);
        } catch (ClientExceptionInterface $exception) {
            throw new TransportException("Could not reach the CJdropshipping API: {$exception->getMessage()}", previous: $exception);
        }

        $status = $response->getStatusCode();
        $envelope = $this->decode((string) $response->getBody(), $preserveDecimals);

        if ($status === 200 && $envelope === null) {
            throw new TransportException('The CJdropshipping API returned an invalid JSON response.');
        }

        $code = $envelope['code'] ?? null;
        $codeIsNumeric = is_numeric($code);

        $isSuccess = $status === 200 && (
            $code === null
            || ($codeIsNumeric && (int) $code === 200)
            || ($codeIsNumeric && (int) $code === 0 && (($envelope['success'] ?? null) === true || ($envelope['result'] ?? null) === true))
        );

        if ($isSuccess && $requireSuccessEnvelope && (($code !== 200 && $code !== '200')
            || ($envelope['result'] ?? null) !== true || ! array_key_exists('data', $envelope))) {
            throw new TransportException('The CJdropshipping API returned an unverified success envelope.');
        }

        if ($isSuccess) {
            return $envelope['data'] ?? null;
        }

        throw $this->errorMapper->map($status, $envelope, $accessToken !== null);
    }

    /**
     * @param  array<string, mixed>  $query
     */
    private function buildQuery(array $query): string
    {
        $normalized = [];

        foreach ($query as $key => $value) {
            $normalized[$key] = match (true) {
                is_bool($value) => $value ? 'true' : 'false',
                is_array($value) => implode(',', array_map(strval(...), array_filter($value, is_scalar(...)))),
                is_scalar($value) => (string) $value,
                default => null,
            };
        }

        return http_build_query(
            array_filter($normalized, fn (?string $value): bool => $value !== null),
            '',
            '&',
            PHP_QUERY_RFC3986,
        );
    }

    /**
     * @return array<array-key, mixed>|null
     */
    private function decode(string $body, bool $preserveDecimals): ?array
    {
        $decoded = json_decode($body, true);

        if ($preserveDecimals && is_array($decoded) && json_last_error() === JSON_ERROR_NONE) {
            $body = preg_replace_callback('/"(?:[^"\\\\]|\\\\.)*"|-?(?:0|[1-9]\d*)(?:\.\d+)?(?:[eE][+-]?\d+)?/s',
                static fn (array $token): string => $token[0][0] !== '"' && strpbrk($token[0], '.eE') !== false
                    ? '"'.$token[0].'"' : $token[0], $body);
            $decoded = json_decode($body, true, flags: JSON_BIGINT_AS_STRING);
        }

        return is_array($decoded) ? $decoded : null;
    }

    private function backoffDelay(int $attempt): int
    {
        $base = $this->config->retryBaseDelayMs;

        return $base * (2 ** $attempt) + random_int(0, $base);
    }
}
