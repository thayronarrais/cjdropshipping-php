<?php

declare(strict_types=1);

namespace Thayron\CjDropshipping\Criteria;

use InvalidArgumentException;
use Thayron\CjDropshipping\Enums\WebhookTopic;

final readonly class WebhookSettings
{
    private const LOOPBACK_HOSTS = ['localhost', '127.0.0.1', '::1', '[::1]'];

    /**
     * @param  array<string, string>  $callbacks  Topic value => callback URL.
     */
    private function __construct(private array $callbacks = [])
    {
    }

    public static function make(): self
    {
        return new self();
    }

    public function product(string $url): self
    {
        return $this->enable(WebhookTopic::Product, $url);
    }

    public function stock(string $url): self
    {
        return $this->enable(WebhookTopic::Stock, $url);
    }

    public function order(string $url): self
    {
        return $this->enable(WebhookTopic::Order, $url);
    }

    public function logistics(string $url): self
    {
        return $this->enable(WebhookTopic::Logistics, $url);
    }

    public function enable(WebhookTopic $topic, string $url): self
    {
        self::assertPublicHttpsUrl($url);

        return new self([...$this->callbacks, $topic->value => $url]);
    }

    public function cancel(WebhookTopic $topic): self
    {
        $callbacks = $this->callbacks;
        unset($callbacks[$topic->value]);

        return new self($callbacks);
    }

    /**
     * @return array<string, array{type: string, callbackUrls: list<string>}>
     */
    public function toPayload(): array
    {
        $payload = [];

        foreach (WebhookTopic::cases() as $topic) {
            $url = $this->callbacks[$topic->value] ?? null;

            $payload[$topic->value] = $url === null
                ? ['type' => 'CANCEL', 'callbackUrls' => []]
                : ['type' => 'ENABLE', 'callbackUrls' => [$url]];
        }

        return $payload;
    }

    private static function assertPublicHttpsUrl(string $url): void
    {
        $parts = parse_url($url);
        $scheme = is_array($parts) ? strtolower($parts['scheme'] ?? '') : '';
        $host = is_array($parts) ? strtolower($parts['host'] ?? '') : '';

        if ($scheme !== 'https' || $host === '' || in_array($host, self::LOOPBACK_HOSTS, true)) {
            throw new InvalidArgumentException("CJdropshipping webhooks require a public HTTPS URL, [{$url}] given.");
        }
    }
}
