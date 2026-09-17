<?php

declare(strict_types=1);

namespace Thayron\CjDropshipping\Http;

use Thayron\CjDropshipping\Auth\TokenManager;
use Thayron\CjDropshipping\Exceptions\InvalidTokenException;

final class Connector
{
    public function __construct(
        private readonly Transport $transport,
        private readonly TokenManager $tokens,
    ) {}

    /**
     * Send an authenticated request, renewing the token once if CJ rejects it.
     *
     * @param  array<string, mixed>  $query
     * @param  array<string, mixed>|null  $body
     */
    public function request(string $method, string $path, array $query = [], ?array $body = null, bool $preserveDecimals = false, bool $requireSuccessEnvelope = false): mixed
    {
        $sentToken = $this->tokens->accessToken();

        try {
            return $this->transport->send($method, $path, $query, $body, $sentToken, $preserveDecimals, $requireSuccessEnvelope);
        } catch (InvalidTokenException) {
            $this->tokens->invalidate($sentToken);

            return $this->transport->send($method, $path, $query, $body, $this->tokens->accessToken(), $preserveDecimals, $requireSuccessEnvelope);
        }
    }

    /**
     * @param  array<string, mixed>  $query
     */
    public function get(string $path, array $query = []): mixed
    {
        return $this->request('GET', $path, $query);
    }

    /**
     * @param  array<string, mixed>  $body
     */
    public function post(string $path, array $body = []): mixed
    {
        return $this->request('POST', $path, body: $body);
    }
}
