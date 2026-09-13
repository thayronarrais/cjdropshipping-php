<?php

declare(strict_types=1);

namespace Thayron\CjDropshipping\Tests\Laravel;

use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Testing\TestResponse;
use Thayron\CjDropshipping\Laravel\Middleware\VerifyCjWebhookSignature;
use Thayron\CjDropshipping\Webhooks\SignatureVerifier;
use Thayron\CjDropshipping\Webhooks\WebhookEvent;

final class VerifyCjWebhookSignatureTest extends LaravelTestCase
{
    private const BODY = '{"messageId":"m-1","type":"PRODUCT","messageType":"UPDATE","params":{"pid":"p-1"}}';

    private const SIGNATURE = 'q32rM7mvpETNmxRoY1SPSMnhnUh6NxElkKGvpRh2Bl8=';

    protected function setUp(): void
    {
        parent::setUp();

        $this->fakeCjHttp()->queueFixture('token');
    }

    protected function defineRoutes($router): void
    {
        $router->post('/cj/webhook', function (Request $request): JsonResponse {
            /** @var WebhookEvent $event */
            $event = $request->attributes->get(VerifyCjWebhookSignature::EVENT_ATTRIBUTE);

            return new JsonResponse(['type' => $event->typeName, 'messageId' => $event->messageId]);
        })->middleware(VerifyCjWebhookSignature::class);
    }

    public function test_accepts_signed_webhook_and_exposes_event(): void
    {
        $this->postWebhook(self::BODY, self::SIGNATURE)
            ->assertOk()
            ->assertExactJson(['type' => 'PRODUCT', 'messageId' => 'm-1']);
    }

    public function test_rejects_invalid_signature(): void
    {
        $this->postWebhook(self::BODY, 'invalid')->assertUnauthorized();
    }

    public function test_rejects_missing_signature(): void
    {
        $this->postWebhook(self::BODY, null)->assertUnauthorized();
    }

    public function test_accepts_signed_payload_with_unknown_type(): void
    {
        $body = '{"messageId":"m-9","type":"INVOICE","messageType":"INSERT","params":{}}';

        $this->postWebhook($body, (new SignatureVerifier)->sign($body, '123456789'))
            ->assertOk()
            ->assertExactJson(['type' => 'INVOICE', 'messageId' => 'm-9']);
    }

    public function test_rejects_signed_payload_with_invalid_json(): void
    {
        $body = 'not-json';

        $this->postWebhook($body, (new SignatureVerifier)->sign($body, '123456789'))->assertStatus(422);
    }

    private function postWebhook(string $body, ?string $signature): TestResponse
    {
        $server = ['CONTENT_TYPE' => 'application/json'];

        if ($signature !== null) {
            $server['HTTP_SIGN'] = $signature;
        }

        return $this->call('POST', '/cj/webhook', [], [], [], $server, $body);
    }
}
