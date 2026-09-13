<?php

declare(strict_types=1);

namespace Thayron\CjDropshipping\Webhooks;

/**
 * CJ signs webhook bodies with Base64(HMAC-SHA256(secret: openId, message: raw body)).
 */
final class SignatureVerifier
{
    public function sign(string $rawBody, #[\SensitiveParameter] string $openId): string
    {
        return base64_encode(hash_hmac('sha256', $rawBody, $openId, true));
    }

    /**
     * Always pass the raw request body; re-encoded JSON will not match.
     */
    public function verify(string $rawBody, ?string $signature, #[\SensitiveParameter] string $openId): bool
    {
        if ($signature === null || $signature === '') {
            return false;
        }

        return hash_equals($this->sign($rawBody, $openId), $signature);
    }
}
