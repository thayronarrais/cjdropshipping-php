<?php

declare(strict_types=1);

namespace Thayron\CjDropshipping\Webhooks;

use Thayron\CjDropshipping\Exceptions\InvalidSignatureException;
use Thayron\CjDropshipping\Exceptions\ValidationException;
use Thayron\CjDropshipping\Support\Arr;

final readonly class WebhookEvent
{
    /**
     * @param  string  $messageId  Unique per message; use it to deduplicate retries.
     * @param  string  $messageType  INSERT, UPDATE, DELETE, CANCEL, PAID...
     * @param  array<array-key, mixed>  $params
     * @param  array<array-key, mixed>  $raw
     */
    public function __construct(
        public string $messageId,
        public WebhookType $type,
        public string $messageType,
        public array $params,
        private array $raw = [],
    ) {
    }

    /**
     * Verify the `sign` header and build the event.
     */
    public static function fromRequest(string $rawBody, ?string $signature, string $openId): self
    {
        if (! (new SignatureVerifier())->verify($rawBody, $signature, $openId)) {
            throw new InvalidSignatureException('The CJdropshipping webhook signature is missing or invalid.');
        }

        return self::fromPayload($rawBody);
    }

    /**
     * Build the event without verifying the signature.
     */
    public static function fromPayload(string $rawBody): self
    {
        $data = json_decode($rawBody, true);

        if (! is_array($data)) {
            throw new ValidationException('The CJdropshipping webhook body is not valid JSON.');
        }

        $typeName = strtoupper(Arr::string($data, 'type') ?? '');
        $type = WebhookType::tryFrom($typeName)
            ?? throw new ValidationException("Unknown CJdropshipping webhook type [{$typeName}].", response: $data);

        $messageId = Arr::string($data, 'messageId');

        if ($messageId === null || $messageId === '') {
            throw new ValidationException('The CJdropshipping webhook is missing [messageId].', response: $data);
        }

        return new self(
            $messageId,
            $type,
            strtoupper(Arr::string($data, 'messageType') ?? ''),
            is_array($data['params'] ?? null) ? $data['params'] : [],
            $data,
        );
    }

    /**
     * @return array<array-key, mixed>
     */
    public function raw(): array
    {
        return $this->raw;
    }
}
