<?php

declare(strict_types=1);

namespace Thayron\CjDropshipping\Tests\Unit\Webhooks;

use PHPUnit\Framework\TestCase;
use Thayron\CjDropshipping\Exceptions\InvalidSignatureException;
use Thayron\CjDropshipping\Exceptions\ValidationException;
use Thayron\CjDropshipping\Webhooks\SignatureVerifier;
use Thayron\CjDropshipping\Webhooks\WebhookEvent;
use Thayron\CjDropshipping\Webhooks\WebhookType;

final class WebhookEventTest extends TestCase
{
    private const OPEN_ID = '123456789';

    private const BODY = '{"messageId":"m-1","type":"PRODUCT","messageType":"UPDATE","params":{"pid":"p-1"}}';

    private const SIGNATURE = 'q32rM7mvpETNmxRoY1SPSMnhnUh6NxElkKGvpRh2Bl8=';

    public function test_signs_with_hmac_sha256_base64(): void
    {
        $this->assertSame(self::SIGNATURE, (new SignatureVerifier)->sign(self::BODY, self::OPEN_ID));
    }

    public function test_verifies_signatures(): void
    {
        $verifier = new SignatureVerifier;

        $this->assertTrue($verifier->verify(self::BODY, self::SIGNATURE, self::OPEN_ID));
        $this->assertFalse($verifier->verify(self::BODY, 'invalid', self::OPEN_ID));
        $this->assertFalse($verifier->verify(self::BODY, self::SIGNATURE, 'another-open-id'));
        $this->assertFalse($verifier->verify(self::BODY, null, self::OPEN_ID));
        $this->assertFalse($verifier->verify(self::BODY, '', self::OPEN_ID));
    }

    public function test_re_serialized_body_does_not_verify(): void
    {
        $reSerialized = json_encode(json_decode(self::BODY, true), JSON_PRETTY_PRINT);

        $this->assertFalse((new SignatureVerifier)->verify((string) $reSerialized, self::SIGNATURE, self::OPEN_ID));
    }

    public function test_builds_event_from_signed_request(): void
    {
        $event = WebhookEvent::fromRequest(self::BODY, self::SIGNATURE, self::OPEN_ID);

        $this->assertSame('m-1', $event->messageId);
        $this->assertSame(WebhookType::Product, $event->type);
        $this->assertSame('UPDATE', $event->messageType);
        $this->assertSame(['pid' => 'p-1'], $event->params);
        $this->assertSame(json_decode(self::BODY, true), $event->raw());
    }

    public function test_rejects_invalid_signature(): void
    {
        $this->expectException(InvalidSignatureException::class);

        WebhookEvent::fromRequest(self::BODY, 'invalid', self::OPEN_ID);
    }

    public function test_rejects_missing_signature(): void
    {
        $this->expectException(InvalidSignatureException::class);

        WebhookEvent::fromRequest(self::BODY, null, self::OPEN_ID);
    }

    public function test_normalizes_type_case(): void
    {
        $event = WebhookEvent::fromPayload('{"messageId":"m-2","type":"stock","messageType":"UPDATE","params":{}}');

        $this->assertSame(WebhookType::Stock, $event->type);
        $this->assertSame([], $event->params);
    }

    public function test_keeps_unknown_type_name(): void
    {
        $event = WebhookEvent::fromPayload('{"messageId":"m-3","type":"INVOICE","messageType":"INSERT","params":{}}');

        $this->assertNull($event->type);
        $this->assertSame('INVOICE', $event->typeName);
    }

    public function test_rejects_invalid_json(): void
    {
        $this->expectException(ValidationException::class);

        WebhookEvent::fromPayload('not-json');
    }

    public function test_rejects_payload_without_type(): void
    {
        $this->expectException(ValidationException::class);

        WebhookEvent::fromPayload('{"messageId":"m-4","messageType":"UPDATE","params":{}}');
    }

    public function test_rejects_payload_without_message_id(): void
    {
        $this->expectException(ValidationException::class);

        WebhookEvent::fromPayload('{"type":"PRODUCT","messageType":"UPDATE","params":{}}');
    }
}
