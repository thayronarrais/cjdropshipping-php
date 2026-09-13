<?php

declare(strict_types=1);

namespace Thayron\CjDropshipping\Tests\Unit\Auth;

use Thayron\CjDropshipping\Auth\AccessToken;
use Thayron\CjDropshipping\Auth\TokenManager;
use Thayron\CjDropshipping\Exceptions\ServerException;
use Thayron\CjDropshipping\Tests\TestCase;

final class TokenManagerTest extends TestCase
{
    public function test_requests_new_token_when_store_is_empty(): void
    {
        $this->http->queueFixture('token');

        $this->assertSame('fixture-access-token', $this->tokenManager()->accessToken());

        $request = $this->http->lastRequest();
        $this->assertSame('/api2.0/v1/authentication/getAccessToken', $request->getUri()->getPath());
        $this->assertSame(['apiKey' => self::API_KEY], self::jsonBodyOf($request));
        $this->assertFalse($request->hasHeader('CJ-Access-Token'));
        $this->assertSame('fixture-access-token', $this->tokenStore->get(TokenManager::storeKeyFor(self::API_KEY))?->accessToken);
    }

    public function test_reuses_stored_token(): void
    {
        $this->storeValidToken();

        $this->assertSame('stored-access-token', $this->tokenManager()->accessToken());
        $this->assertSame([], $this->http->requests);
    }

    public function test_refreshes_token_expiring_within_a_day_and_keeps_open_id(): void
    {
        $this->storeToken(accessExpiresIn: '+12 hours', refreshExpiresIn: '+170 days');
        $this->http->queueSuccess([
            'accessToken' => 'refreshed-access-token',
            'accessTokenExpiryDate' => '2026-09-28T12:00:00+00:00',
            'refreshToken' => 'refreshed-refresh-token',
            'refreshTokenExpiryDate' => '2027-03-12T12:00:00+00:00',
            'createDate' => '2026-09-13T12:00:00+00:00',
        ]);

        $manager = $this->tokenManager();

        $this->assertSame('refreshed-access-token', $manager->accessToken());
        $this->assertSame('/api2.0/v1/authentication/refreshAccessToken', $this->http->lastRequest()->getUri()->getPath());
        $this->assertSame(['refreshToken' => 'stored-refresh-token'], self::jsonBodyOf($this->http->lastRequest()));
        $this->assertSame('123456789', $manager->openId());
    }

    public function test_requests_new_token_when_refresh_is_rejected(): void
    {
        $this->storeToken(accessExpiresIn: '+12 hours', refreshExpiresIn: '+170 days');
        $this->http->queueError(1600003, 'Invalid refresh token')->queueFixture('token');

        $this->assertSame('fixture-access-token', $this->tokenManager()->accessToken());
        $this->assertSame('/api2.0/v1/authentication/getAccessToken', $this->http->lastRequest()->getUri()->getPath());
    }

    public function test_requests_new_token_when_refresh_token_expired(): void
    {
        $this->storeToken(accessExpiresIn: '-1 day', refreshExpiresIn: '-1 hour');
        $this->http->queueFixture('token');

        $this->assertSame('fixture-access-token', $this->tokenManager()->accessToken());
        $this->assertCount(1, $this->http->requests);
        $this->assertSame('/api2.0/v1/authentication/getAccessToken', $this->http->lastRequest()->getUri()->getPath());
    }

    public function test_keeps_valid_token_when_refresh_fails_with_a_non_authentication_error(): void
    {
        $this->storeToken(accessExpiresIn: '+12 hours', refreshExpiresIn: '+170 days');
        $this->http->queueError(1600000)->queueError(1600000)->queueError(1600000);

        $this->assertSame('stored-access-token', $this->tokenManager()->accessToken());
    }

    public function test_rethrows_when_refresh_fails_and_the_current_token_is_already_expired(): void
    {
        $this->storeToken(accessExpiresIn: '-1 hour', refreshExpiresIn: '+170 days');
        $this->http->queueError(1600000)->queueError(1600000)->queueError(1600000);

        $this->expectException(ServerException::class);

        $this->tokenManager()->accessToken();
    }

    public function test_open_id_requests_new_token_when_stored_token_has_none(): void
    {
        $this->storeValidToken(openId: null);
        $this->http->queueFixture('token');

        $this->assertSame('123456789', $this->tokenManager()->openId());
    }

    public function test_invalidate_forgets_stored_token(): void
    {
        $this->storeValidToken();

        $this->tokenManager()->invalidate();

        $this->assertNull($this->tokenStore->get(TokenManager::storeKeyFor(self::API_KEY)));
    }

    public function test_invalidate_keeps_stored_token_when_a_different_token_was_rejected(): void
    {
        $this->storeValidToken();

        $this->tokenManager()->invalidate('other-token');

        $this->assertSame('stored-access-token', $this->tokenStore->get(TokenManager::storeKeyFor(self::API_KEY))?->accessToken);
    }

    public function test_invalidate_forgets_the_rejected_token(): void
    {
        $this->storeValidToken();

        $this->tokenManager()->invalidate('stored-access-token');

        $this->assertNull($this->tokenStore->get(TokenManager::storeKeyFor(self::API_KEY)));
    }

    public function test_logout_revokes_and_forgets_token(): void
    {
        $this->storeValidToken();
        $this->http->queueSuccess(true);

        $this->assertTrue($this->tokenManager()->logout());

        $request = $this->http->lastRequest();
        $this->assertSame('/api2.0/v1/authentication/logout', $request->getUri()->getPath());
        $this->assertSame('stored-access-token', $request->getHeaderLine('CJ-Access-Token'));
        $this->assertNull($this->tokenStore->get(TokenManager::storeKeyFor(self::API_KEY)));
    }

    public function test_logout_without_token_does_nothing(): void
    {
        $this->assertTrue($this->tokenManager()->logout());
        $this->assertSame([], $this->http->requests);
    }

    private function storeToken(string $accessExpiresIn, string $refreshExpiresIn): void
    {
        $this->tokenStore->put(TokenManager::storeKeyFor(self::API_KEY), new AccessToken(
            'stored-access-token',
            $this->clock->now()->modify($accessExpiresIn),
            'stored-refresh-token',
            $this->clock->now()->modify($refreshExpiresIn),
            '123456789',
        ));
    }
}
