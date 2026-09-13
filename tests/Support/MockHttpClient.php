<?php

declare(strict_types=1);

namespace Thayron\CjDropshipping\Tests\Support;

use GuzzleHttp\Psr7\Response;
use LogicException;
use Psr\Http\Client\ClientExceptionInterface;
use Psr\Http\Client\ClientInterface;
use Psr\Http\Message\RequestInterface;
use Psr\Http\Message\ResponseInterface;

final class MockHttpClient implements ClientInterface
{
    /** @var list<ResponseInterface|ClientExceptionInterface> */
    private array $queue = [];

    /** @var list<RequestInterface> */
    public array $requests = [];

    /**
     * @param  array<array-key, mixed>  $body
     */
    public function queueJson(array $body, int $status = 200): self
    {
        $this->queue[] = new Response($status, ['Content-Type' => 'application/json'], json_encode($body, JSON_THROW_ON_ERROR));

        return $this;
    }

    public function queueRaw(string $body, int $status = 200): self
    {
        $this->queue[] = new Response($status, [], $body);

        return $this;
    }

    public function queueSuccess(mixed $data): self
    {
        return $this->queueJson([
            'code' => 200,
            'result' => true,
            'message' => 'Success',
            'data' => $data,
            'requestId' => 'test-request-id',
        ]);
    }

    public function queueError(int $code, string $message = 'Error', int $status = 200): self
    {
        return $this->queueJson([
            'code' => $code,
            'result' => false,
            'message' => $message,
            'data' => null,
            'requestId' => 'test-request-id',
        ], $status);
    }

    public function queueFixture(string $name): self
    {
        return $this->queueRaw((string) file_get_contents(__DIR__."/../Fixtures/{$name}.json"));
    }

    public function queueException(ClientExceptionInterface $exception): self
    {
        $this->queue[] = $exception;

        return $this;
    }

    public function sendRequest(RequestInterface $request): ResponseInterface
    {
        $this->requests[] = $request;

        $next = array_shift($this->queue)
            ?? throw new LogicException("No queued response for {$request->getMethod()} {$request->getUri()}");

        if ($next instanceof ClientExceptionInterface) {
            throw $next;
        }

        return $next;
    }

    public function lastRequest(): RequestInterface
    {
        return $this->requests[array_key_last($this->requests)] ?? throw new LogicException('No request was sent.');
    }
}
