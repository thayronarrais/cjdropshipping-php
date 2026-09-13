<?php

declare(strict_types=1);

namespace Thayron\CjDropshipping\Laravel\Middleware;

use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpKernel\Exception\HttpException;
use Thayron\CjDropshipping\CjClient;
use Thayron\CjDropshipping\Exceptions\InvalidSignatureException;
use Thayron\CjDropshipping\Exceptions\ValidationException;
use Thayron\CjDropshipping\Webhooks\WebhookEvent;

final class VerifyCjWebhookSignature
{
    public const EVENT_ATTRIBUTE = 'cjWebhookEvent';

    public function __construct(private readonly CjClient $client)
    {
    }

    /**
     * @param  Closure(Request): mixed  $next
     */
    public function handle(Request $request, Closure $next): mixed
    {
        try {
            $event = WebhookEvent::fromRequest($request->getContent(), $request->headers->get('sign'), $this->client->openId());
        } catch (InvalidSignatureException $exception) {
            throw new HttpException(401, $exception->getMessage(), $exception);
        } catch (ValidationException $exception) {
            throw new HttpException(422, $exception->getMessage(), $exception);
        }

        $request->attributes->set(self::EVENT_ATTRIBUTE, $event);

        return $next($request);
    }
}
