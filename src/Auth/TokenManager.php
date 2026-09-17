<?php

declare(strict_types=1);

namespace Thayron\CjDropshipping\Auth;

use Psr\Clock\ClockInterface;
use Thayron\CjDropshipping\Config;
use Thayron\CjDropshipping\Exceptions\AuthenticationException;
use Thayron\CjDropshipping\Exceptions\CjException;
use Thayron\CjDropshipping\Http\Transport;
use Thayron\CjDropshipping\Support\SystemClock;

final class TokenManager
{
    private const REFRESH_THRESHOLD_SECONDS = 86400;

    public function __construct(
        private readonly Config $config,
        private readonly Transport $transport,
        private readonly TokenStore $store,
        private readonly ClockInterface $clock = new SystemClock,
    ) {}

    public static function storeKeyFor(string $apiKey): string
    {
        return 'cjdropshipping.token.'.sha1($apiKey);
    }

    public function accessToken(): string
    {
        return $this->token()->accessToken;
    }

    public function credentialFingerprint(): string
    {
        return hash('sha256', $this->config->apiKey);
    }

    /**
     * The openId is the secret used to sign CJ webhooks.
     */
    public function openId(): string
    {
        $token = $this->token();

        if ($token->openId === null) {
            $token = $this->requestNewToken();
        }

        return $token->openId ?? throw new AuthenticationException('CJdropshipping did not return an openId for this API key.');
    }

    /**
     * Forget the stored token. When a rejected token is given, only forget it
     * if it is still the one stored — avoids discarding a token another
     * concurrent request already refreshed.
     */
    public function invalidate(?string $rejectedAccessToken = null): void
    {
        $key = self::storeKeyFor($this->config->apiKey);

        if ($rejectedAccessToken !== null && $this->store->get($key)?->accessToken !== $rejectedAccessToken) {
            return;
        }

        $this->store->forget($key);
    }

    public function logout(): bool
    {
        $token = $this->store->get(self::storeKeyFor($this->config->apiKey));

        if ($token === null) {
            return true;
        }

        try {
            return $this->transport->send('POST', 'authentication/logout', body: [], accessToken: $token->accessToken) === true;
        } finally {
            $this->invalidate();
        }
    }

    private function token(): AccessToken
    {
        $now = $this->clock->now();
        $token = $this->store->get(self::storeKeyFor($this->config->apiKey));

        if ($token === null) {
            return $this->requestNewToken();
        }

        if (! $token->isAccessTokenExpiringSoon($now, self::REFRESH_THRESHOLD_SECONDS)) {
            return $token;
        }

        if ($token->isRefreshTokenExpired($now)) {
            return $this->requestNewToken();
        }

        try {
            return $this->refresh($token);
        } catch (AuthenticationException) {
            return $this->requestNewToken();
        } catch (CjException $exception) {
            if ($token->accessTokenExpiresAt > $now) {
                return $token;
            }

            throw $exception;
        }
    }

    private function requestNewToken(): AccessToken
    {
        $data = $this->transport->send('POST', 'authentication/getAccessToken', body: ['apiKey' => $this->config->apiKey]);

        return $this->remember(AccessToken::fromApiResponse($data));
    }

    private function refresh(AccessToken $current): AccessToken
    {
        $data = $this->transport->send('POST', 'authentication/refreshAccessToken', body: ['refreshToken' => $current->refreshToken]);

        return $this->remember(AccessToken::fromApiResponse($data, $current->openId));
    }

    private function remember(AccessToken $token): AccessToken
    {
        $this->store->put(self::storeKeyFor($this->config->apiKey), $token);

        return $token;
    }
}
