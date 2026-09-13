# cjdropshipping-php — Fase A Implementation Plan

> **For agentic workers:** REQUIRED SUB-SKILL: Use superpowers:subagent-driven-development (recommended) or superpowers:executing-plans to implement this plan task-by-task. Steps use checkbox (`- [ ]`) syntax for tracking.

**Goal:** SDK PHP agnóstico para a API 2.0 da CJdropshipping focado em importar produtos (auth, produtos, estoque, webhooks) com bridge Laravel.

**Architecture:** `Transport` (PSR-18/17) fala HTTP, decodifica o envelope e aplica retry; `TokenManager` obtém/renova tokens usando o `Transport` sem autenticação; `Connector` junta os dois (header `CJ-Access-Token` + retry único em token inválido); Resources (`ProductResource`, `WebhookResource`) usam o `Connector` e hidratam DTOs `readonly`. `CjClient` é a fachada pública. `Laravel/` contém ServiceProvider, Facade e middleware.

**Tech Stack:** PHP ^8.2, PSR-18/17/16/20, php-http/discovery, PHPUnit 11, Guzzle 7 (dev), Orchestra Testbench 9 (dev, Laravel 11), PHPStan 2, Pint.

**Spec:** `docs/specs/2026-09-13-cjdropshipping-php-design.md`

## Global Constraints

- Diretório do package: `C:\laraenv\www\lunar\packages\cjdropshipping-php` (repo git próprio, branch `main`). Todos os comandos rodam nesse diretório.
- Nome Composer `thayron/cjdropshipping-php`; namespace `Thayron\CjDropshipping\`; testes em `Thayron\CjDropshipping\Tests\`.
- PHP `^8.2`; todo arquivo PHP começa com `<?php` + `declare(strict_types=1);`.
- Base URI padrão: `https://developers.cjdropshipping.com/api2.0/v1/`.
- Sucesso de resposta: HTTP 200 **e** (`code` ausente ou `code == 200`). Nunca decidir por `message`.
- Preços, pesos e dimensões nos DTOs são `?string`, nunca `float`.
- Nenhum teste faz rede, exceto `tests/Integration/LiveApiTest.php` (grupo `live`, excluído por padrão).
- Métodos de teste em `snake_case` com prefixo `test_`; data providers `public static`.
- PHPStan nível 8 em `src/` deve passar ao final.
- Commits terminam com:
  ```
  Co-Authored-By: Claude Opus 5 (1M context) <noreply@anthropic.com>
  Claude-Session: https://claude.ai/code/session_01PM2YNtdYm3owoDmHrMKCZw
  ```

## Ajustes em relação à spec (descobertos na documentação real)

1. Endpoints reais de variante/estoque: `product/variant/queryByVid` (`vid`, `features=enable_inventory`), `product/stock/queryByVid` (`vid`), `product/stock/queryBySku` (`sku`), `product/stock/getInventoryByPid` (`pid`). Este último retorna `{inventories: [...por armazém], variantInventories: [{vid, inventory: [...]}]}` → `inventoryByProduct()` retorna `ProductInventory`.
2. Estoque vem em dois formatos (`totalInventoryNum/cjInventoryNum/factoryInventoryNum/areaId/areaEn` e `totalInventory/cjInventory/factoryInventory/verifiedWarehouse`); `Inventory::fromArray` normaliza ambos.
3. `NotFoundException`: códigos 1600101, 1602000, 1602001, 1602002, 1602003, 1603100. `AuthenticationException` inclui 1601000 ("User not find", retornado por apiKey inválida) e 1600030.
4. `openId` chega como número → sempre convertido para `string`.
5. `Illuminate\Contracts\Cache\Repository` já estende PSR-16 → o bridge Laravel usa `Psr16TokenStore`; `LaravelCacheTokenStore` não é criado.
6. Camada extra `Http/Connector.php` (evita dependência circular Transport ↔ TokenManager). Classes auxiliares: `Support/Arr.php`, `Support/SystemClock.php`, `Exceptions/UnexpectedResponseException.php`.
7. `features` em GET é enviado separado por vírgula (`enable_description,enable_category`) — confirmado pelo teste live da Task 14.
8. O bridge usa `Psr\Http\Client\ClientInterface` do container quando estiver bound (permite testes e clientes customizados).

## File Map

```
composer.json, phpunit.xml, phpstan.neon, .gitignore
config/cjdropshipping.php
src/
  CjClient.php                         fachada pública                         (Task 12)
  Config.php                           configuração imutável                    (Task 1)
  Exceptions/*.php                     hierarquia de exceções                   (Task 2)
  Http/ErrorMapper.php                 código CJ/HTTP -> exceção                (Task 2)
  Http/Sleeper.php, NativeSleeper.php  espera injetável                         (Task 3)
  Http/Transport.php                   HTTP + envelope + retry                  (Task 3)
  Auth/AccessToken.php                 DTO do token                             (Task 4)
  Auth/TokenStore.php, InMemoryTokenStore.php, Psr16TokenStore.php  (Task 4)
  Support/SystemClock.php              PSR-20                                   (Task 4)
  Auth/TokenManager.php                obtém/renova/invalida token              (Task 5)
  Http/Connector.php                   requisição autenticada                   (Task 5)
  Support/Arr.php                      leitura tipada de arrays                 (Task 6)
  Data/Paginated.php, Category.php, Warehouse.php, Inventory.php, ProductInventory.php (Task 6)
  Data/Variant.php, Product.php, ProductSummary.php, MyProduct.php         (Task 7)
  Enums/ProductSort.php, SortDirection.php, ProductFeature.php              (Task 8)
  Criteria/ProductSearch.php, MyProductSearch.php                            (Task 8)
  Resources/ProductResource.php                                              (Task 9)
  Webhooks/SignatureVerifier.php, WebhookType.php, WebhookEvent.php          (Task 10)
  Enums/WebhookTopic.php, Criteria/WebhookSettings.php                       (Task 11)
  Data/SubscribedProduct.php, ProductSubscriptionResult.php                  (Task 11)
  Resources/WebhookResource.php                                              (Task 11)
  Laravel/CjDropshippingServiceProvider.php, Facades/CjDropshipping.php,
  Laravel/Middleware/VerifyCjWebhookSignature.php                            (Task 13)
tests/
  TestCase.php                         base unit (cresce nas Tasks 3, 4, 5)
  Support/MockHttpClient.php, FakeSleeper.php, FrozenClock.php
  Fixtures/*.json                      exemplos da documentação CJ
  Unit/...                             um arquivo de teste por unidade
  Laravel/LaravelTestCase.php, ServiceProviderTest.php, VerifyCjWebhookSignatureTest.php
  Integration/LiveApiTest.php
```

---

### Task 1: Scaffold do package + Config

**Files:**
- Create: `composer.json`, `phpunit.xml`, `phpstan.neon`, `.gitignore`
- Create: `src/Config.php`
- Test: `tests/Unit/ConfigTest.php`

**Interfaces:**
- Produces: `Thayron\CjDropshipping\Config` — `final readonly class Config { const DEFAULT_BASE_URI; __construct(string $apiKey, string $baseUri = self::DEFAULT_BASE_URI, float $timeout = 30.0, int $maxRetries = 2, int $retryBaseDelayMs = 1000) }`

- [ ] **Step 1: Criar `composer.json`**

```json
{
    "name": "thayron/cjdropshipping-php",
    "description": "Framework-agnostic PHP SDK for the CJdropshipping API 2.0, with an optional Laravel bridge.",
    "type": "library",
    "license": "MIT",
    "keywords": ["cjdropshipping", "dropshipping", "sdk", "api", "laravel"],
    "require": {
        "php": "^8.2",
        "php-http/discovery": "^1.19",
        "psr/clock": "^1.0",
        "psr/http-client": "^1.0",
        "psr/http-factory": "^1.1",
        "psr/simple-cache": "^2.0|^3.0"
    },
    "require-dev": {
        "guzzlehttp/guzzle": "^7.8",
        "laravel/pint": "^1.18",
        "orchestra/testbench": "^9.0",
        "phpstan/phpstan": "^2.0",
        "phpunit/phpunit": "^11.0"
    },
    "suggest": {
        "guzzlehttp/guzzle": "PSR-18 HTTP client used automatically when installed.",
        "illuminate/support": "Required for the Laravel service provider, facade and webhook middleware."
    },
    "autoload": {
        "psr-4": {
            "Thayron\\CjDropshipping\\": "src/"
        }
    },
    "autoload-dev": {
        "psr-4": {
            "Thayron\\CjDropshipping\\Tests\\": "tests/"
        }
    },
    "extra": {
        "laravel": {
            "providers": [
                "Thayron\\CjDropshipping\\Laravel\\CjDropshippingServiceProvider"
            ],
            "aliases": {
                "CjDropshipping": "Thayron\\CjDropshipping\\Laravel\\Facades\\CjDropshipping"
            }
        }
    },
    "scripts": {
        "test": "phpunit",
        "analyse": "phpstan analyse --memory-limit=1G",
        "format": "pint"
    },
    "config": {
        "sort-packages": true,
        "allow-plugins": {
            "php-http/discovery": true
        }
    },
    "minimum-stability": "stable",
    "prefer-stable": true
}
```

- [ ] **Step 2: Criar `phpunit.xml`, `phpstan.neon`, `.gitignore`**

`phpunit.xml`:
```xml
<?xml version="1.0" encoding="UTF-8"?>
<phpunit xmlns:xsi="http://www.w3.org/2001/XMLSchema-instance"
         xsi:noNamespaceSchemaLocation="vendor/phpunit/phpunit/phpunit.xsd"
         bootstrap="vendor/autoload.php"
         colors="true"
         cacheDirectory=".phpunit.cache">
    <testsuites>
        <testsuite name="SDK">
            <directory>tests</directory>
        </testsuite>
    </testsuites>
    <groups>
        <exclude>
            <group>live</group>
        </exclude>
    </groups>
    <source>
        <include>
            <directory>src</directory>
        </include>
    </source>
</phpunit>
```

`phpstan.neon`:
```neon
parameters:
    level: 8
    paths:
        - src
```

(`config/` fica fora: usa `env()`, que só existe com o Laravel carregado.)

`.gitignore`:
```
/vendor/
composer.lock
.phpunit.cache/
.phpunit.result.cache
```

- [ ] **Step 3: Instalar dependências**

Run: `composer install --no-interaction`
Expected: termina com `Generating autoload files` sem erros.

- [ ] **Step 4: Escrever o teste que falha**

`tests/Unit/ConfigTest.php`:
```php
<?php

declare(strict_types=1);

namespace Thayron\CjDropshipping\Tests\Unit;

use InvalidArgumentException;
use PHPUnit\Framework\TestCase;
use Thayron\CjDropshipping\Config;

final class ConfigTest extends TestCase
{
    public function test_uses_sensible_defaults(): void
    {
        $config = new Config('my-api-key');

        $this->assertSame('my-api-key', $config->apiKey);
        $this->assertSame('https://developers.cjdropshipping.com/api2.0/v1/', $config->baseUri);
        $this->assertSame(30.0, $config->timeout);
        $this->assertSame(2, $config->maxRetries);
        $this->assertSame(1000, $config->retryBaseDelayMs);
    }

    public function test_rejects_empty_api_key(): void
    {
        $this->expectException(InvalidArgumentException::class);

        new Config('');
    }

    public function test_rejects_negative_retry_settings(): void
    {
        $this->expectException(InvalidArgumentException::class);

        new Config('my-api-key', maxRetries: -1);
    }
}
```

- [ ] **Step 5: Rodar e ver falhar**

Run: `vendor/bin/phpunit tests/Unit/ConfigTest.php`
Expected: FAIL — `Class "Thayron\CjDropshipping\Config" not found`.

- [ ] **Step 6: Implementar `src/Config.php`**

```php
<?php

declare(strict_types=1);

namespace Thayron\CjDropshipping;

use InvalidArgumentException;

final readonly class Config
{
    public const DEFAULT_BASE_URI = 'https://developers.cjdropshipping.com/api2.0/v1/';

    public function __construct(
        public string $apiKey,
        public string $baseUri = self::DEFAULT_BASE_URI,
        public float $timeout = 30.0,
        public int $maxRetries = 2,
        public int $retryBaseDelayMs = 1000,
    ) {
        if ($apiKey === '') {
            throw new InvalidArgumentException('The CJdropshipping API key cannot be empty.');
        }

        if ($maxRetries < 0 || $retryBaseDelayMs < 0) {
            throw new InvalidArgumentException('Retry settings cannot be negative.');
        }
    }
}
```

- [ ] **Step 7: Rodar e ver passar**

Run: `vendor/bin/phpunit tests/Unit/ConfigTest.php`
Expected: `OK (3 tests, 7 assertions)`.

- [ ] **Step 8: Commit**

```bash
git add composer.json phpunit.xml phpstan.neon .gitignore src/Config.php tests/Unit/ConfigTest.php
git commit -m "chore: scaffold package and add Config" -m "Co-Authored-By: Claude Opus 5 (1M context) <noreply@anthropic.com>
Claude-Session: https://claude.ai/code/session_01PM2YNtdYm3owoDmHrMKCZw"
```

---

### Task 2: Exceções + ErrorMapper

**Files:**
- Create: `src/Exceptions/CjException.php`, `InvalidTokenException.php`, `AuthenticationException.php`, `RateLimitException.php`, `QuotaExceededException.php`, `ValidationException.php`, `ServerException.php`, `NotFoundException.php`, `ApiException.php`, `TransportException.php`, `InvalidSignatureException.php`, `UnexpectedResponseException.php`
- Create: `src/Http/ErrorMapper.php`
- Test: `tests/Unit/Http/ErrorMapperTest.php`

**Interfaces:**
- Produces: `CjException extends RuntimeException { __construct(string $message, ?int $errorCode = null, ?string $requestId = null, ?array $response = null, ?Throwable $previous = null); public readonly ?int $errorCode; public readonly ?string $requestId; public readonly ?array $response }`. Todas as outras exceções estendem `CjException` sem adicionar nada.
- Produces: `ErrorMapper::map(int $httpStatus, ?array $envelope, bool $authenticated): CjException`

- [ ] **Step 1: Escrever o teste que falha**

`tests/Unit/Http/ErrorMapperTest.php`:
```php
<?php

declare(strict_types=1);

namespace Thayron\CjDropshipping\Tests\Unit\Http;

use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;
use Thayron\CjDropshipping\Exceptions\ApiException;
use Thayron\CjDropshipping\Exceptions\AuthenticationException;
use Thayron\CjDropshipping\Exceptions\InvalidTokenException;
use Thayron\CjDropshipping\Exceptions\NotFoundException;
use Thayron\CjDropshipping\Exceptions\QuotaExceededException;
use Thayron\CjDropshipping\Exceptions\RateLimitException;
use Thayron\CjDropshipping\Exceptions\ServerException;
use Thayron\CjDropshipping\Exceptions\ValidationException;
use Thayron\CjDropshipping\Http\ErrorMapper;

final class ErrorMapperTest extends TestCase
{
    /**
     * @return array<string, array{int, int, bool, class-string}>
     */
    public static function errorCodes(): array
    {
        return [
            'invalid token on authenticated call' => [200, 1600001, true, InvalidTokenException::class],
            'empty token on authenticated call' => [200, 1600002, true, InvalidTokenException::class],
            'invalid platform token' => [200, 1600031, true, InvalidTokenException::class],
            'invalid api key on auth call' => [200, 1600001, false, AuthenticationException::class],
            'invalid refresh token' => [200, 1600003, false, AuthenticationException::class],
            'authorization failed' => [200, 1600005, false, AuthenticationException::class],
            'user not found' => [200, 1601000, false, AuthenticationException::class],
            'qps exceeded' => [200, 1600200, true, RateLimitException::class],
            'daily quota' => [200, 1600201, true, QuotaExceededException::class],
            'daily points' => [200, 16900500, true, QuotaExceededException::class],
            'param error' => [200, 1600300, true, ValidationException::class],
            'invalid json' => [200, 16900205, true, ValidationException::class],
            'required param empty' => [200, 16900403, true, ValidationException::class],
            'system busy' => [200, 1600000, true, ServerException::class],
            'read timeout' => [200, 1600301, true, ServerException::class],
            'interface not found' => [200, 1600101, true, NotFoundException::class],
            'variant not found' => [200, 1602000, true, NotFoundException::class],
            'product not found' => [200, 1602001, true, NotFoundException::class],
            'product removed' => [200, 1602002, true, NotFoundException::class],
            'order not found' => [200, 1603100, true, NotFoundException::class],
            'insufficient balance' => [200, 1604000, true, ApiException::class],
        ];
    }

    /**
     * @param class-string $expected
     */
    #[DataProvider('errorCodes')]
    public function test_maps_cj_error_codes(int $httpStatus, int $code, bool $authenticated, string $expected): void
    {
        $exception = (new ErrorMapper())->map($httpStatus, [
            'code' => $code,
            'result' => false,
            'message' => 'Something failed',
            'data' => null,
            'requestId' => 'req-123',
        ], $authenticated);

        $this->assertInstanceOf($expected, $exception);
        $this->assertSame($code, $exception->errorCode);
        $this->assertSame('req-123', $exception->requestId);
        $this->assertSame("CJdropshipping API error {$code}: Something failed", $exception->getMessage());
    }

    public function test_maps_http_status_when_body_has_no_code(): void
    {
        $mapper = new ErrorMapper();

        $this->assertInstanceOf(RateLimitException::class, $mapper->map(429, null, true));
        $this->assertInstanceOf(ServerException::class, $mapper->map(502, null, true));
        $this->assertInstanceOf(ApiException::class, $mapper->map(404, null, true));
        $this->assertSame('CJdropshipping API error: HTTP 502', $mapper->map(502, null, true)->getMessage());
    }

    public function test_unknown_code_with_server_status_is_a_server_error(): void
    {
        $exception = (new ErrorMapper())->map(503, ['code' => 999, 'message' => 'Down'], true);

        $this->assertInstanceOf(ServerException::class, $exception);
    }
}
```

- [ ] **Step 2: Rodar e ver falhar**

Run: `vendor/bin/phpunit tests/Unit/Http/ErrorMapperTest.php`
Expected: FAIL — `Class "Thayron\CjDropshipping\Http\ErrorMapper" not found`.

- [ ] **Step 3: Implementar a exceção base**

`src/Exceptions/CjException.php`:
```php
<?php

declare(strict_types=1);

namespace Thayron\CjDropshipping\Exceptions;

use RuntimeException;
use Throwable;

class CjException extends RuntimeException
{
    /**
     * @param  array<array-key, mixed>|null  $response  Raw CJ response envelope, when available.
     */
    public function __construct(
        string $message,
        public readonly ?int $errorCode = null,
        public readonly ?string $requestId = null,
        public readonly ?array $response = null,
        ?Throwable $previous = null,
    ) {
        parent::__construct($message, 0, $previous);
    }
}
```

- [ ] **Step 4: Criar as subclasses**

Crie cada arquivo abaixo com exatamente este conteúdo, trocando só o nome da classe (`InvalidTokenException`, `AuthenticationException`, `RateLimitException`, `QuotaExceededException`, `ValidationException`, `ServerException`, `NotFoundException`, `ApiException`, `TransportException`, `InvalidSignatureException`, `UnexpectedResponseException`). Exemplo para `src/Exceptions/RateLimitException.php`:

```php
<?php

declare(strict_types=1);

namespace Thayron\CjDropshipping\Exceptions;

class RateLimitException extends CjException
{
}
```

- [ ] **Step 5: Implementar `src/Http/ErrorMapper.php`**

```php
<?php

declare(strict_types=1);

namespace Thayron\CjDropshipping\Http;

use Thayron\CjDropshipping\Exceptions\ApiException;
use Thayron\CjDropshipping\Exceptions\AuthenticationException;
use Thayron\CjDropshipping\Exceptions\CjException;
use Thayron\CjDropshipping\Exceptions\InvalidTokenException;
use Thayron\CjDropshipping\Exceptions\NotFoundException;
use Thayron\CjDropshipping\Exceptions\QuotaExceededException;
use Thayron\CjDropshipping\Exceptions\RateLimitException;
use Thayron\CjDropshipping\Exceptions\ServerException;
use Thayron\CjDropshipping\Exceptions\ValidationException;

final class ErrorMapper
{
    private const INVALID_TOKEN_CODES = [1600001, 1600002, 1600031];

    private const AUTHENTICATION_CODES = [
        1600003, 1600004, 1600005, 1600006, 1600007, 1600008, 1600009,
        1600010, 1600011, 1600012, 1600013, 1600030, 1601000,
    ];

    private const RATE_LIMIT_CODES = [1600200];

    private const QUOTA_CODES = [1600201, 16900500];

    private const VALIDATION_CODES = [1600300, 16900202, 16900203, 16900204, 16900205, 16900403];

    private const SERVER_CODES = [1600000, 1600301];

    private const NOT_FOUND_CODES = [1600101, 1602000, 1602001, 1602002, 1602003, 1603100];

    /**
     * Build the exception for a failed CJ response.
     *
     * @param  array<array-key, mixed>|null  $envelope
     */
    public function map(int $httpStatus, ?array $envelope, bool $authenticated): CjException
    {
        $code = isset($envelope['code']) && is_numeric($envelope['code']) ? (int) $envelope['code'] : null;
        $requestId = isset($envelope['requestId']) && is_string($envelope['requestId']) ? $envelope['requestId'] : null;
        $apiMessage = isset($envelope['message']) && is_string($envelope['message']) && $envelope['message'] !== ''
            ? $envelope['message']
            : "HTTP {$httpStatus}";

        $message = $code !== null
            ? "CJdropshipping API error {$code}: {$apiMessage}"
            : "CJdropshipping API error: {$apiMessage}";

        $class = ($code !== null ? $this->classForCode($code, $authenticated) : null)
            ?? $this->classForHttpStatus($httpStatus);

        return new $class($message, $code, $requestId, $envelope);
    }

    /**
     * @return class-string<CjException>|null
     */
    private function classForCode(int $code, bool $authenticated): ?string
    {
        return match (true) {
            in_array($code, self::INVALID_TOKEN_CODES, true) => $authenticated
                ? InvalidTokenException::class
                : AuthenticationException::class,
            in_array($code, self::AUTHENTICATION_CODES, true) => AuthenticationException::class,
            in_array($code, self::RATE_LIMIT_CODES, true) => RateLimitException::class,
            in_array($code, self::QUOTA_CODES, true) => QuotaExceededException::class,
            in_array($code, self::VALIDATION_CODES, true) => ValidationException::class,
            in_array($code, self::SERVER_CODES, true) => ServerException::class,
            in_array($code, self::NOT_FOUND_CODES, true) => NotFoundException::class,
            default => null,
        };
    }

    /**
     * @return class-string<CjException>
     */
    private function classForHttpStatus(int $httpStatus): string
    {
        return match (true) {
            $httpStatus === 429 => RateLimitException::class,
            $httpStatus >= 500 => ServerException::class,
            default => ApiException::class,
        };
    }
}
```

- [ ] **Step 6: Rodar e ver passar**

Run: `vendor/bin/phpunit tests/Unit/Http/ErrorMapperTest.php`
Expected: `OK (23 tests, ...)`.

- [ ] **Step 7: Commit**

```bash
git add src/Exceptions src/Http/ErrorMapper.php tests/Unit/Http/ErrorMapperTest.php
git commit -m "feat: add exception hierarchy and CJ error code mapping" -m "Co-Authored-By: Claude Opus 5 (1M context) <noreply@anthropic.com>
Claude-Session: https://claude.ai/code/session_01PM2YNtdYm3owoDmHrMKCZw"
```

---

### Task 3: Suporte de testes + Sleeper + Transport

**Files:**
- Create: `src/Http/Sleeper.php`, `src/Http/NativeSleeper.php`, `src/Http/Transport.php`
- Create: `tests/Support/MockHttpClient.php`, `tests/Support/FakeSleeper.php`, `tests/TestCase.php`
- Create: `tests/Fixtures/token.json`
- Test: `tests/Unit/Http/TransportTest.php`

**Interfaces:**
- Consumes: `Config` (Task 1); `ErrorMapper::map()` e as exceções (Task 2).
- Produces: `interface Sleeper { public function sleep(int $milliseconds): void; }`
- Produces: `Transport::__construct(Config $config, ClientInterface $httpClient, RequestFactoryInterface $requestFactory, StreamFactoryInterface $streamFactory, Sleeper $sleeper = new NativeSleeper(), ErrorMapper $errorMapper = new ErrorMapper())`
- Produces: `Transport::send(string $method, string $path, array $query = [], ?array $body = null, ?string $accessToken = null): mixed` — retorna o `data` do envelope. `$accessToken === null` significa chamada não autenticada (sem header). Valores `null` na query são omitidos, `bool` vira `true`/`false` e arrays viram lista separada por vírgula.
- Produces (testes): `MockHttpClient` com `queueJson(array $body, int $status = 200)`, `queueRaw(string $body, int $status = 200)`, `queueSuccess(mixed $data)`, `queueError(int $code, string $message = 'Error', int $status = 200)`, `queueFixture(string $name)`, `queueException(ClientExceptionInterface $e)`, `lastRequest(): RequestInterface` e `public array $requests`. `FakeSleeper` com `public array $sleeps`. `Tests\TestCase` com `$http`, `$sleeper`, `API_KEY`, `config()`, `transport()`, `fixture()`, `fixtureData()`, `queryOf()` e `jsonBodyOf()`.

- [ ] **Step 1: Criar o suporte de testes**

`tests/Support/MockHttpClient.php`:
```php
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
```

`tests/Support/FakeSleeper.php`:
```php
<?php

declare(strict_types=1);

namespace Thayron\CjDropshipping\Tests\Support;

use Thayron\CjDropshipping\Http\Sleeper;

final class FakeSleeper implements Sleeper
{
    /** @var list<int> */
    public array $sleeps = [];

    public function sleep(int $milliseconds): void
    {
        $this->sleeps[] = $milliseconds;
    }
}
```

`tests/TestCase.php`:
```php
<?php

declare(strict_types=1);

namespace Thayron\CjDropshipping\Tests;

use GuzzleHttp\Psr7\HttpFactory;
use PHPUnit\Framework\TestCase as BaseTestCase;
use Psr\Http\Message\RequestInterface;
use Thayron\CjDropshipping\Config;
use Thayron\CjDropshipping\Http\Transport;
use Thayron\CjDropshipping\Tests\Support\FakeSleeper;
use Thayron\CjDropshipping\Tests\Support\MockHttpClient;

abstract class TestCase extends BaseTestCase
{
    protected const API_KEY = 'test-api-key';

    protected MockHttpClient $http;

    protected FakeSleeper $sleeper;

    protected function setUp(): void
    {
        parent::setUp();

        $this->http = new MockHttpClient();
        $this->sleeper = new FakeSleeper();
    }

    protected function config(int $maxRetries = 2, int $retryBaseDelayMs = 1000): Config
    {
        return new Config(self::API_KEY, maxRetries: $maxRetries, retryBaseDelayMs: $retryBaseDelayMs);
    }

    protected function transport(?Config $config = null): Transport
    {
        $factory = new HttpFactory();

        return new Transport($config ?? $this->config(), $this->http, $factory, $factory, $this->sleeper);
    }

    /**
     * @return array<array-key, mixed>
     */
    protected static function fixture(string $name): array
    {
        $envelope = json_decode((string) file_get_contents(__DIR__."/Fixtures/{$name}.json"), true, flags: JSON_THROW_ON_ERROR);

        return is_array($envelope) ? $envelope : [];
    }

    /**
     * @return array<array-key, mixed>
     */
    protected static function fixtureData(string $name): array
    {
        $data = self::fixture($name)['data'] ?? null;

        return is_array($data) ? $data : [];
    }

    /**
     * @return array<array-key, mixed>
     */
    protected static function queryOf(RequestInterface $request): array
    {
        parse_str($request->getUri()->getQuery(), $query);

        return $query;
    }

    /**
     * @return array<array-key, mixed>
     */
    protected static function jsonBodyOf(RequestInterface $request): array
    {
        $body = json_decode((string) $request->getBody(), true);

        return is_array($body) ? $body : [];
    }
}
```

`tests/Fixtures/token.json`:
```json
{
    "code": 200,
    "result": true,
    "message": "Success",
    "data": {
        "openId": 123456789,
        "accessToken": "fixture-access-token",
        "accessTokenExpiryDate": "2026-09-28T12:00:00+08:00",
        "refreshToken": "fixture-refresh-token",
        "refreshTokenExpiryDate": "2027-03-12T12:00:00+08:00",
        "createDate": "2026-09-13T12:00:00+08:00"
    },
    "requestId": "8b3d9ea1-00c3-4d10-9e2b-d18041d98080",
    "success": true
}
```

- [ ] **Step 2: Escrever o teste que falha**

`tests/Unit/Http/TransportTest.php`:
```php
<?php

declare(strict_types=1);

namespace Thayron\CjDropshipping\Tests\Unit\Http;

use GuzzleHttp\Exception\ConnectException;
use GuzzleHttp\Psr7\Request;
use Thayron\CjDropshipping\Exceptions\InvalidTokenException;
use Thayron\CjDropshipping\Exceptions\QuotaExceededException;
use Thayron\CjDropshipping\Exceptions\RateLimitException;
use Thayron\CjDropshipping\Exceptions\ServerException;
use Thayron\CjDropshipping\Exceptions\TransportException;
use Thayron\CjDropshipping\Exceptions\ValidationException;
use Thayron\CjDropshipping\Tests\TestCase;

final class TransportTest extends TestCase
{
    public function test_returns_envelope_data_on_success(): void
    {
        $this->http->queueSuccess(['id' => 'abc']);

        $this->assertSame(['id' => 'abc'], $this->transport()->send('GET', 'product/query', ['pid' => 'abc'], accessToken: 'token-1'));
    }

    public function test_accepts_envelope_without_code(): void
    {
        $this->http->queueJson(['success' => true, 'data' => [1, 2]]);

        $this->assertSame([1, 2], $this->transport()->send('GET', 'product/getCategory', accessToken: 'token-1'));
    }

    public function test_builds_get_request_with_query_and_token_header(): void
    {
        $this->http->queueSuccess([]);

        $this->transport()->send('get', '/product/listV2', [
            'keyWord' => 'yoga mat',
            'page' => 2,
            'categoryId' => null,
            'isWarehouse' => true,
            'features' => ['enable_description', 'enable_category'],
        ], accessToken: 'token-1');

        $request = $this->http->lastRequest();
        $this->assertSame('GET', $request->getMethod());
        $this->assertSame(
            'https://developers.cjdropshipping.com/api2.0/v1/product/listV2?keyWord=yoga%20mat&page=2&isWarehouse=true&features=enable_description%2Cenable_category',
            (string) $request->getUri(),
        );
        $this->assertSame('token-1', $request->getHeaderLine('CJ-Access-Token'));
        $this->assertSame('application/json', $request->getHeaderLine('Accept'));
    }

    public function test_builds_post_request_with_json_body_without_token(): void
    {
        $this->http->queueSuccess(true);

        $this->transport()->send('POST', 'authentication/getAccessToken', body: ['apiKey' => 'key']);

        $request = $this->http->lastRequest();
        $this->assertSame('POST', $request->getMethod());
        $this->assertSame('application/json', $request->getHeaderLine('Content-Type'));
        $this->assertSame('{"apiKey":"key"}', (string) $request->getBody());
        $this->assertFalse($request->hasHeader('CJ-Access-Token'));
    }

    public function test_sends_empty_object_for_empty_body(): void
    {
        $this->http->queueSuccess(true);

        $this->transport()->send('POST', 'authentication/logout', body: [], accessToken: 'token-1');

        $this->assertSame('{}', (string) $this->http->lastRequest()->getBody());
    }

    public function test_maps_failed_envelope_to_exception_with_request_id(): void
    {
        $this->http->queueError(1600001, 'Invalid token');

        try {
            $this->transport()->send('GET', 'product/query', accessToken: 'token-1');
            $this->fail('Expected InvalidTokenException.');
        } catch (InvalidTokenException $exception) {
            $this->assertSame(1600001, $exception->errorCode);
            $this->assertSame('test-request-id', $exception->requestId);
        }
    }

    public function test_retries_rate_limited_requests_with_exponential_backoff(): void
    {
        $this->http->queueError(1600200, 'Too many requests')
            ->queueJson([], 429)
            ->queueSuccess('ok');

        $this->assertSame('ok', $this->transport()->send('GET', 'product/getCategory', accessToken: 'token-1'));

        $this->assertCount(3, $this->http->requests);
        $this->assertCount(2, $this->sleeper->sleeps);
        $this->assertGreaterThanOrEqual(1000, $this->sleeper->sleeps[0]);
        $this->assertLessThanOrEqual(2000, $this->sleeper->sleeps[0]);
        $this->assertGreaterThanOrEqual(2000, $this->sleeper->sleeps[1]);
        $this->assertLessThanOrEqual(3000, $this->sleeper->sleeps[1]);
    }

    public function test_gives_up_after_max_retries(): void
    {
        $this->http->queueError(1600000)->queueError(1600000)->queueError(1600000);

        try {
            $this->transport()->send('GET', 'product/getCategory', accessToken: 'token-1');
            $this->fail('Expected ServerException.');
        } catch (ServerException) {
            $this->assertCount(3, $this->http->requests);
        }
    }

    public function test_retries_network_errors(): void
    {
        $this->http->queueException(new ConnectException('Connection timed out', new Request('GET', '/')))
            ->queueSuccess('ok');

        $this->assertSame('ok', $this->transport()->send('GET', 'product/getCategory', accessToken: 'token-1'));
    }

    public function test_wraps_network_errors(): void
    {
        $this->http->queueException(new ConnectException('Connection timed out', new Request('GET', '/')));

        $this->expectException(TransportException::class);

        $this->transport($this->config(maxRetries: 0))->send('GET', 'product/getCategory', accessToken: 'token-1');
    }

    public function test_does_not_retry_quota_errors(): void
    {
        $this->http->queueError(1600201);

        try {
            $this->transport()->send('GET', 'product/getCategory', accessToken: 'token-1');
            $this->fail('Expected QuotaExceededException.');
        } catch (QuotaExceededException) {
            $this->assertCount(1, $this->http->requests);
            $this->assertSame([], $this->sleeper->sleeps);
        }
    }

    public function test_does_not_retry_validation_errors(): void
    {
        $this->http->queueError(1600300);

        try {
            $this->transport()->send('GET', 'product/getCategory', accessToken: 'token-1');
            $this->fail('Expected ValidationException.');
        } catch (ValidationException) {
            $this->assertCount(1, $this->http->requests);
        }
    }

    public function test_invalid_json_is_a_transport_error(): void
    {
        $this->http->queueRaw('<html>gateway</html>');

        $this->expectException(TransportException::class);

        $this->transport($this->config(maxRetries: 0))->send('GET', 'product/getCategory', accessToken: 'token-1');
    }

    public function test_http_error_without_json_uses_status(): void
    {
        $this->http->queueRaw('Too Many Requests', 429);

        $this->expectException(RateLimitException::class);

        $this->transport($this->config(maxRetries: 0))->send('GET', 'product/getCategory', accessToken: 'token-1');
    }
}
```

- [ ] **Step 3: Rodar e ver falhar**

Run: `vendor/bin/phpunit tests/Unit/Http/TransportTest.php`
Expected: FAIL — `Class "Thayron\CjDropshipping\Http\Transport" not found` (ou `Interface ... Sleeper not found`).

- [ ] **Step 4: Implementar Sleeper**

`src/Http/Sleeper.php`:
```php
<?php

declare(strict_types=1);

namespace Thayron\CjDropshipping\Http;

interface Sleeper
{
    public function sleep(int $milliseconds): void;
}
```

`src/Http/NativeSleeper.php`:
```php
<?php

declare(strict_types=1);

namespace Thayron\CjDropshipping\Http;

final class NativeSleeper implements Sleeper
{
    public function sleep(int $milliseconds): void
    {
        if ($milliseconds > 0) {
            usleep($milliseconds * 1000);
        }
    }
}
```

- [ ] **Step 5: Implementar `src/Http/Transport.php`**

```php
<?php

declare(strict_types=1);

namespace Thayron\CjDropshipping\Http;

use Psr\Http\Client\ClientExceptionInterface;
use Psr\Http\Client\ClientInterface;
use Psr\Http\Message\RequestFactoryInterface;
use Psr\Http\Message\StreamFactoryInterface;
use Thayron\CjDropshipping\Config;
use Thayron\CjDropshipping\Exceptions\RateLimitException;
use Thayron\CjDropshipping\Exceptions\ServerException;
use Thayron\CjDropshipping\Exceptions\TransportException;

final class Transport
{
    public function __construct(
        private readonly Config $config,
        private readonly ClientInterface $httpClient,
        private readonly RequestFactoryInterface $requestFactory,
        private readonly StreamFactoryInterface $streamFactory,
        private readonly Sleeper $sleeper = new NativeSleeper(),
        private readonly ErrorMapper $errorMapper = new ErrorMapper(),
    ) {
    }

    /**
     * Send a request and return the `data` of the CJ envelope.
     *
     * Rate limit, server and network failures are retried with exponential backoff.
     *
     * @param  array<string, mixed>  $query
     * @param  array<string, mixed>|null  $body
     */
    public function send(string $method, string $path, array $query = [], ?array $body = null, ?string $accessToken = null): mixed
    {
        $attempt = 0;

        while (true) {
            try {
                return $this->sendOnce($method, $path, $query, $body, $accessToken);
            } catch (RateLimitException|ServerException|TransportException $exception) {
                if ($attempt >= $this->config->maxRetries) {
                    throw $exception;
                }

                $this->sleeper->sleep($this->backoffDelay($attempt));
                $attempt++;
            }
        }
    }

    /**
     * @param  array<string, mixed>  $query
     * @param  array<string, mixed>|null  $body
     */
    private function sendOnce(string $method, string $path, array $query, ?array $body, ?string $accessToken): mixed
    {
        $uri = rtrim($this->config->baseUri, '/').'/'.ltrim($path, '/');
        $queryString = $this->buildQuery($query);

        if ($queryString !== '') {
            $uri .= '?'.$queryString;
        }

        $request = $this->requestFactory
            ->createRequest(strtoupper($method), $uri)
            ->withHeader('Accept', 'application/json');

        if ($accessToken !== null) {
            $request = $request->withHeader('CJ-Access-Token', $accessToken);
        }

        if ($body !== null) {
            $json = $body === []
                ? '{}'
                : json_encode($body, JSON_THROW_ON_ERROR | JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE);

            $request = $request
                ->withHeader('Content-Type', 'application/json')
                ->withBody($this->streamFactory->createStream($json));
        }

        try {
            $response = $this->httpClient->sendRequest($request);
        } catch (ClientExceptionInterface $exception) {
            throw new TransportException("Could not reach the CJdropshipping API: {$exception->getMessage()}", previous: $exception);
        }

        $status = $response->getStatusCode();
        $envelope = $this->decode((string) $response->getBody());

        if ($status === 200 && $envelope === null) {
            throw new TransportException('The CJdropshipping API returned an invalid JSON response.');
        }

        $code = $envelope['code'] ?? null;

        if ($status === 200 && ($code === null || (is_numeric($code) && (int) $code === 200))) {
            return $envelope['data'] ?? null;
        }

        throw $this->errorMapper->map($status, $envelope, $accessToken !== null);
    }

    /**
     * @param  array<string, mixed>  $query
     */
    private function buildQuery(array $query): string
    {
        $normalized = [];

        foreach ($query as $key => $value) {
            $normalized[$key] = match (true) {
                is_bool($value) => $value ? 'true' : 'false',
                is_array($value) => implode(',', array_map(strval(...), array_filter($value, is_scalar(...)))),
                is_scalar($value) => (string) $value,
                default => null,
            };
        }

        return http_build_query(
            array_filter($normalized, fn (?string $value): bool => $value !== null),
            '',
            '&',
            PHP_QUERY_RFC3986,
        );
    }

    /**
     * @return array<array-key, mixed>|null
     */
    private function decode(string $body): ?array
    {
        $decoded = json_decode($body, true);

        return is_array($decoded) ? $decoded : null;
    }

    private function backoffDelay(int $attempt): int
    {
        $base = $this->config->retryBaseDelayMs;

        return $base * (2 ** $attempt) + random_int(0, $base);
    }
}
```

- [ ] **Step 6: Rodar e ver passar**

Run: `vendor/bin/phpunit tests/Unit/Http/TransportTest.php`
Expected: `OK (14 tests, ...)`.

- [ ] **Step 7: Commit**

```bash
git add src/Http tests/Support tests/TestCase.php tests/Fixtures/token.json tests/Unit/Http/TransportTest.php
git commit -m "feat: add PSR-18 transport with envelope decoding and retries" -m "Co-Authored-By: Claude Opus 5 (1M context) <noreply@anthropic.com>
Claude-Session: https://claude.ai/code/session_01PM2YNtdYm3owoDmHrMKCZw"
```

---

### Task 4: AccessToken + TokenStores + relógio

**Files:**
- Create: `src/Auth/AccessToken.php`, `src/Auth/TokenStore.php`, `src/Auth/InMemoryTokenStore.php`, `src/Auth/Psr16TokenStore.php`
- Create: `src/Support/SystemClock.php`
- Create: `tests/Support/FrozenClock.php`
- Modify: `tests/TestCase.php` (adicionar `$clock` e `$tokenStore`)
- Test: `tests/Unit/Auth/AccessTokenTest.php`, `tests/Unit/Auth/TokenStoreTest.php`

**Interfaces:**
- Consumes: `UnexpectedResponseException` (Task 2); `tests/Fixtures/token.json` e `TestCase::fixtureData()` (Task 3).
- Produces: `final readonly class AccessToken { string $accessToken; DateTimeImmutable $accessTokenExpiresAt; string $refreshToken; DateTimeImmutable $refreshTokenExpiresAt; ?string $openId; static fromApiResponse(mixed $data, ?string $fallbackOpenId = null): self; static fromArray(array $data): self; toArray(): array; isAccessTokenExpiringSoon(DateTimeImmutable $now, int $thresholdSeconds = 86400): bool; isRefreshTokenExpired(DateTimeImmutable $now): bool }`
- Produces: `interface TokenStore { get(string $key): ?AccessToken; put(string $key, AccessToken $token): void; forget(string $key): void; }`; `InMemoryTokenStore`; `Psr16TokenStore(CacheInterface $cache, ClockInterface $clock = new SystemClock())`.
- Produces: `Support\SystemClock implements Psr\Clock\ClockInterface`; `Tests\Support\FrozenClock(DateTimeImmutable $now)` com `travelTo(DateTimeImmutable $now)`.
- Produces (TestCase): `protected FrozenClock $clock` (fixo em `2026-09-13T12:00:00+00:00`) e `protected InMemoryTokenStore $tokenStore`.

- [ ] **Step 1: Criar `tests/Support/FrozenClock.php` e atualizar o `TestCase`**

```php
<?php

declare(strict_types=1);

namespace Thayron\CjDropshipping\Tests\Support;

use DateTimeImmutable;
use Psr\Clock\ClockInterface;

final class FrozenClock implements ClockInterface
{
    public function __construct(private DateTimeImmutable $now)
    {
    }

    public function now(): DateTimeImmutable
    {
        return $this->now;
    }

    public function travelTo(DateTimeImmutable $now): void
    {
        $this->now = $now;
    }
}
```

Em `tests/TestCase.php`, adicionar os imports `use DateTimeImmutable;`, `use Thayron\CjDropshipping\Auth\InMemoryTokenStore;`, `use Thayron\CjDropshipping\Tests\Support\FrozenClock;`, as propriedades e as linhas no `setUp()`:

```php
    protected FrozenClock $clock;

    protected InMemoryTokenStore $tokenStore;

    protected function setUp(): void
    {
        parent::setUp();

        $this->http = new MockHttpClient();
        $this->sleeper = new FakeSleeper();
        $this->clock = new FrozenClock(new DateTimeImmutable('2026-09-13T12:00:00+00:00'));
        $this->tokenStore = new InMemoryTokenStore();
    }
```

- [ ] **Step 2: Escrever os testes que falham**

`tests/Unit/Auth/AccessTokenTest.php`:
```php
<?php

declare(strict_types=1);

namespace Thayron\CjDropshipping\Tests\Unit\Auth;

use DateTimeImmutable;
use Thayron\CjDropshipping\Auth\AccessToken;
use Thayron\CjDropshipping\Exceptions\UnexpectedResponseException;
use Thayron\CjDropshipping\Tests\TestCase;

final class AccessTokenTest extends TestCase
{
    public function test_builds_from_api_response(): void
    {
        $token = AccessToken::fromApiResponse(self::fixtureData('token'));

        $this->assertSame('fixture-access-token', $token->accessToken);
        $this->assertSame('fixture-refresh-token', $token->refreshToken);
        $this->assertSame('123456789', $token->openId);
        $this->assertSame('2026-09-28T12:00:00+08:00', $token->accessTokenExpiresAt->format(DATE_ATOM));
        $this->assertSame('2027-03-12T12:00:00+08:00', $token->refreshTokenExpiresAt->format(DATE_ATOM));
    }

    public function test_uses_fallback_open_id_when_response_has_none(): void
    {
        $data = self::fixtureData('token');
        unset($data['openId']);

        $this->assertSame('987', AccessToken::fromApiResponse($data, '987')->openId);
    }

    public function test_rejects_response_without_access_token(): void
    {
        $data = self::fixtureData('token');
        unset($data['accessToken']);

        $this->expectException(UnexpectedResponseException::class);

        AccessToken::fromApiResponse($data);
    }

    public function test_rejects_non_array_response(): void
    {
        $this->expectException(UnexpectedResponseException::class);

        AccessToken::fromApiResponse(null);
    }

    public function test_detects_access_token_expiring_soon(): void
    {
        $token = new AccessToken('a', new DateTimeImmutable('2026-09-14T06:00:00+00:00'), 'r', new DateTimeImmutable('2027-01-01T00:00:00+00:00'));

        $this->assertTrue($token->isAccessTokenExpiringSoon(new DateTimeImmutable('2026-09-13T12:00:00+00:00')));
        $this->assertFalse($token->isAccessTokenExpiringSoon(new DateTimeImmutable('2026-09-12T12:00:00+00:00')));
    }

    public function test_detects_expired_refresh_token(): void
    {
        $token = new AccessToken('a', new DateTimeImmutable('2026-09-01T00:00:00+00:00'), 'r', new DateTimeImmutable('2026-09-10T00:00:00+00:00'));

        $this->assertTrue($token->isRefreshTokenExpired(new DateTimeImmutable('2026-09-13T12:00:00+00:00')));
        $this->assertFalse($token->isRefreshTokenExpired(new DateTimeImmutable('2026-09-09T12:00:00+00:00')));
    }

    public function test_round_trips_through_array(): void
    {
        $token = AccessToken::fromApiResponse(self::fixtureData('token'));

        $this->assertEquals($token, AccessToken::fromArray($token->toArray()));
    }
}
```

`tests/Unit/Auth/TokenStoreTest.php`:
```php
<?php

declare(strict_types=1);

namespace Thayron\CjDropshipping\Tests\Unit\Auth;

use Illuminate\Cache\ArrayStore;
use Illuminate\Cache\Repository;
use Thayron\CjDropshipping\Auth\AccessToken;
use Thayron\CjDropshipping\Auth\InMemoryTokenStore;
use Thayron\CjDropshipping\Auth\Psr16TokenStore;
use Thayron\CjDropshipping\Auth\TokenStore;
use Thayron\CjDropshipping\Tests\TestCase;

final class TokenStoreTest extends TestCase
{
    public function test_in_memory_store_puts_gets_and_forgets(): void
    {
        $this->assertStoreWorks(new InMemoryTokenStore());
    }

    public function test_psr16_store_puts_gets_and_forgets(): void
    {
        $this->assertStoreWorks(new Psr16TokenStore(new Repository(new ArrayStore()), $this->clock));
    }

    public function test_psr16_store_ignores_corrupted_entries(): void
    {
        $cache = new Repository(new ArrayStore());
        $cache->set('token-key', ['accessToken' => 'only-this']);

        $this->assertNull((new Psr16TokenStore($cache, $this->clock))->get('token-key'));
    }

    private function assertStoreWorks(TokenStore $store): void
    {
        $token = AccessToken::fromApiResponse(self::fixtureData('token'));

        $this->assertNull($store->get('token-key'));

        $store->put('token-key', $token);
        $this->assertEquals($token, $store->get('token-key'));

        $store->forget('token-key');
        $this->assertNull($store->get('token-key'));
    }
}
```

- [ ] **Step 3: Rodar e ver falhar**

Run: `vendor/bin/phpunit tests/Unit/Auth`
Expected: FAIL — `Class "Thayron\CjDropshipping\Auth\AccessToken" not found`.

- [ ] **Step 4: Implementar `src/Auth/AccessToken.php`**

```php
<?php

declare(strict_types=1);

namespace Thayron\CjDropshipping\Auth;

use DateTimeImmutable;
use Exception;
use Thayron\CjDropshipping\Exceptions\UnexpectedResponseException;

final readonly class AccessToken
{
    public function __construct(
        public string $accessToken,
        public DateTimeImmutable $accessTokenExpiresAt,
        public string $refreshToken,
        public DateTimeImmutable $refreshTokenExpiresAt,
        public ?string $openId = null,
    ) {
    }

    /**
     * Build a token from the `data` of getAccessToken / refreshAccessToken.
     */
    public static function fromApiResponse(mixed $data, ?string $fallbackOpenId = null): self
    {
        if (! is_array($data)) {
            throw new UnexpectedResponseException('The CJdropshipping token response is not an object.');
        }

        return new self(
            self::requiredString($data, 'accessToken'),
            self::requiredDate($data, 'accessTokenExpiryDate'),
            self::requiredString($data, 'refreshToken'),
            self::requiredDate($data, 'refreshTokenExpiryDate'),
            isset($data['openId']) && is_scalar($data['openId']) ? (string) $data['openId'] : $fallbackOpenId,
        );
    }

    /**
     * @param  array<array-key, mixed>  $data  Output of toArray().
     */
    public static function fromArray(array $data): self
    {
        return new self(
            self::requiredString($data, 'accessToken'),
            self::requiredDate($data, 'accessTokenExpiresAt'),
            self::requiredString($data, 'refreshToken'),
            self::requiredDate($data, 'refreshTokenExpiresAt'),
            isset($data['openId']) && is_string($data['openId']) ? $data['openId'] : null,
        );
    }

    /**
     * @return array{accessToken: string, accessTokenExpiresAt: string, refreshToken: string, refreshTokenExpiresAt: string, openId: string|null}
     */
    public function toArray(): array
    {
        return [
            'accessToken' => $this->accessToken,
            'accessTokenExpiresAt' => $this->accessTokenExpiresAt->format(DATE_ATOM),
            'refreshToken' => $this->refreshToken,
            'refreshTokenExpiresAt' => $this->refreshTokenExpiresAt->format(DATE_ATOM),
            'openId' => $this->openId,
        ];
    }

    public function isAccessTokenExpiringSoon(DateTimeImmutable $now, int $thresholdSeconds = 86400): bool
    {
        return $this->accessTokenExpiresAt->getTimestamp() - $now->getTimestamp() < $thresholdSeconds;
    }

    public function isRefreshTokenExpired(DateTimeImmutable $now): bool
    {
        return $this->refreshTokenExpiresAt <= $now;
    }

    /**
     * @param  array<array-key, mixed>  $data
     */
    private static function requiredString(array $data, string $key): string
    {
        if (! isset($data[$key]) || ! is_string($data[$key]) || $data[$key] === '') {
            throw new UnexpectedResponseException("The CJdropshipping token data is missing [{$key}].");
        }

        return $data[$key];
    }

    /**
     * @param  array<array-key, mixed>  $data
     */
    private static function requiredDate(array $data, string $key): DateTimeImmutable
    {
        $value = self::requiredString($data, $key);

        try {
            return new DateTimeImmutable($value);
        } catch (Exception $exception) {
            throw new UnexpectedResponseException("The CJdropshipping token data has an invalid [{$key}].", previous: $exception);
        }
    }
}
```

- [ ] **Step 5: Implementar os stores e o relógio**

`src/Auth/TokenStore.php`:
```php
<?php

declare(strict_types=1);

namespace Thayron\CjDropshipping\Auth;

interface TokenStore
{
    public function get(string $key): ?AccessToken;

    public function put(string $key, AccessToken $token): void;

    public function forget(string $key): void;
}
```

`src/Auth/InMemoryTokenStore.php`:
```php
<?php

declare(strict_types=1);

namespace Thayron\CjDropshipping\Auth;

final class InMemoryTokenStore implements TokenStore
{
    /** @var array<string, AccessToken> */
    private array $tokens = [];

    public function get(string $key): ?AccessToken
    {
        return $this->tokens[$key] ?? null;
    }

    public function put(string $key, AccessToken $token): void
    {
        $this->tokens[$key] = $token;
    }

    public function forget(string $key): void
    {
        unset($this->tokens[$key]);
    }
}
```

`src/Auth/Psr16TokenStore.php`:
```php
<?php

declare(strict_types=1);

namespace Thayron\CjDropshipping\Auth;

use Psr\Clock\ClockInterface;
use Psr\SimpleCache\CacheInterface;
use Thayron\CjDropshipping\Exceptions\UnexpectedResponseException;
use Thayron\CjDropshipping\Support\SystemClock;

final class Psr16TokenStore implements TokenStore
{
    public function __construct(
        private readonly CacheInterface $cache,
        private readonly ClockInterface $clock = new SystemClock(),
    ) {
    }

    public function get(string $key): ?AccessToken
    {
        $value = $this->cache->get($key);

        if (! is_array($value)) {
            return null;
        }

        try {
            return AccessToken::fromArray($value);
        } catch (UnexpectedResponseException) {
            return null;
        }
    }

    public function put(string $key, AccessToken $token): void
    {
        $ttl = $token->refreshTokenExpiresAt->getTimestamp() - $this->clock->now()->getTimestamp();

        $this->cache->set($key, $token->toArray(), max(1, $ttl));
    }

    public function forget(string $key): void
    {
        $this->cache->delete($key);
    }
}
```

`src/Support/SystemClock.php`:
```php
<?php

declare(strict_types=1);

namespace Thayron\CjDropshipping\Support;

use DateTimeImmutable;
use Psr\Clock\ClockInterface;

final class SystemClock implements ClockInterface
{
    public function now(): DateTimeImmutable
    {
        return new DateTimeImmutable();
    }
}
```

- [ ] **Step 6: Rodar e ver passar**

Run: `vendor/bin/phpunit tests/Unit/Auth`
Expected: `OK (10 tests, ...)`.

- [ ] **Step 7: Rodar a suíte inteira (o TestCase mudou)**

Run: `vendor/bin/phpunit`
Expected: `OK`.

- [ ] **Step 8: Commit**

```bash
git add src/Auth src/Support/SystemClock.php tests/Support/FrozenClock.php tests/TestCase.php tests/Unit/Auth
git commit -m "feat: add access token value object and token stores" -m "Co-Authored-By: Claude Opus 5 (1M context) <noreply@anthropic.com>
Claude-Session: https://claude.ai/code/session_01PM2YNtdYm3owoDmHrMKCZw"
```

---

### Task 5: TokenManager + Connector

**Files:**
- Create: `src/Auth/TokenManager.php`, `src/Http/Connector.php`
- Modify: `tests/TestCase.php` (adicionar `tokenManager()`, `connector()`, `storeValidToken()`)
- Test: `tests/Unit/Auth/TokenManagerTest.php`, `tests/Unit/Http/ConnectorTest.php`

**Interfaces:**
- Consumes: `Transport::send()` (Task 3); `AccessToken`, `TokenStore`, `SystemClock` (Task 4); `AuthenticationException`, `InvalidTokenException` (Task 2).
- Produces: `TokenManager::__construct(Config $config, Transport $transport, TokenStore $store, ClockInterface $clock = new SystemClock())`, `accessToken(): string`, `openId(): string`, `invalidate(): void`, `logout(): bool` e `static storeKeyFor(string $apiKey): string` (retorna `'cjdropshipping.token.'.sha1($apiKey)`).
- Produces: `Connector::__construct(Transport $transport, TokenManager $tokens)`, `request(string $method, string $path, array $query = [], ?array $body = null): mixed`, `get(string $path, array $query = []): mixed` e `post(string $path, array $body = []): mixed`.
- Produces (TestCase): `tokenManager(): TokenManager`, `connector(): Connector` e `storeValidToken(?string $openId = '123456789'): void` (token `stored-access-token`, expira em +10 dias; refresh `stored-refresh-token`, expira em +170 dias).

- [ ] **Step 1: Adicionar helpers ao `tests/TestCase.php`**

Imports novos: `use Thayron\CjDropshipping\Auth\AccessToken;`, `use Thayron\CjDropshipping\Auth\TokenManager;`, `use Thayron\CjDropshipping\Http\Connector;`. Métodos:

```php
    protected function tokenManager(): TokenManager
    {
        return new TokenManager($this->config(), $this->transport(), $this->tokenStore, $this->clock);
    }

    protected function connector(): Connector
    {
        $transport = $this->transport();

        return new Connector($transport, new TokenManager($this->config(), $transport, $this->tokenStore, $this->clock));
    }

    protected function storeValidToken(?string $openId = '123456789'): void
    {
        $this->tokenStore->put(TokenManager::storeKeyFor(self::API_KEY), new AccessToken(
            'stored-access-token',
            $this->clock->now()->modify('+10 days'),
            'stored-refresh-token',
            $this->clock->now()->modify('+170 days'),
            $openId,
        ));
    }
```

- [ ] **Step 2: Escrever os testes que falham**

`tests/Unit/Auth/TokenManagerTest.php`:
```php
<?php

declare(strict_types=1);

namespace Thayron\CjDropshipping\Tests\Unit\Auth;

use Thayron\CjDropshipping\Auth\AccessToken;
use Thayron\CjDropshipping\Auth\TokenManager;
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
```

`tests/Unit/Http/ConnectorTest.php`:
```php
<?php

declare(strict_types=1);

namespace Thayron\CjDropshipping\Tests\Unit\Http;

use Thayron\CjDropshipping\Exceptions\InvalidTokenException;
use Thayron\CjDropshipping\Tests\TestCase;

final class ConnectorTest extends TestCase
{
    public function test_sends_authenticated_get_request(): void
    {
        $this->storeValidToken();
        $this->http->queueSuccess(['ok' => true]);

        $this->assertSame(['ok' => true], $this->connector()->get('product/query', ['pid' => 'p-1']));

        $request = $this->http->lastRequest();
        $this->assertSame('GET', $request->getMethod());
        $this->assertSame('stored-access-token', $request->getHeaderLine('CJ-Access-Token'));
        $this->assertSame(['pid' => 'p-1'], self::queryOf($request));
    }

    public function test_sends_authenticated_post_request(): void
    {
        $this->storeValidToken();
        $this->http->queueSuccess(true);

        $this->assertTrue($this->connector()->post('product/addToMyProduct', ['productId' => 'p-1']));

        $this->assertSame(['productId' => 'p-1'], self::jsonBodyOf($this->http->lastRequest()));
    }

    public function test_retries_once_with_new_token_after_invalid_token(): void
    {
        $this->storeValidToken();
        $this->http->queueError(1600001, 'Invalid token')
            ->queueFixture('token')
            ->queueSuccess(['ok' => true]);

        $this->assertSame(['ok' => true], $this->connector()->get('product/query', ['pid' => 'p-1']));

        $this->assertCount(3, $this->http->requests);
        $this->assertSame('fixture-access-token', $this->http->lastRequest()->getHeaderLine('CJ-Access-Token'));
    }

    public function test_throws_when_token_is_still_invalid_after_retry(): void
    {
        $this->storeValidToken();
        $this->http->queueError(1600001)->queueFixture('token')->queueError(1600001);

        $this->expectException(InvalidTokenException::class);

        $this->connector()->get('product/query', ['pid' => 'p-1']);
    }
}
```

- [ ] **Step 3: Rodar e ver falhar**

Run: `vendor/bin/phpunit tests/Unit/Auth/TokenManagerTest.php tests/Unit/Http/ConnectorTest.php`
Expected: FAIL — `Class "Thayron\CjDropshipping\Auth\TokenManager" not found`.

- [ ] **Step 4: Implementar `src/Auth/TokenManager.php`**

```php
<?php

declare(strict_types=1);

namespace Thayron\CjDropshipping\Auth;

use Psr\Clock\ClockInterface;
use Thayron\CjDropshipping\Config;
use Thayron\CjDropshipping\Exceptions\AuthenticationException;
use Thayron\CjDropshipping\Http\Transport;
use Thayron\CjDropshipping\Support\SystemClock;

final class TokenManager
{
    private const REFRESH_THRESHOLD_SECONDS = 86400;

    public function __construct(
        private readonly Config $config,
        private readonly Transport $transport,
        private readonly TokenStore $store,
        private readonly ClockInterface $clock = new SystemClock(),
    ) {
    }

    public static function storeKeyFor(string $apiKey): string
    {
        return 'cjdropshipping.token.'.sha1($apiKey);
    }

    public function accessToken(): string
    {
        return $this->token()->accessToken;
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

    public function invalidate(): void
    {
        $this->store->forget(self::storeKeyFor($this->config->apiKey));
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
```

- [ ] **Step 5: Implementar `src/Http/Connector.php`**

```php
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
    ) {
    }

    /**
     * Send an authenticated request, renewing the token once if CJ rejects it.
     *
     * @param  array<string, mixed>  $query
     * @param  array<string, mixed>|null  $body
     */
    public function request(string $method, string $path, array $query = [], ?array $body = null): mixed
    {
        try {
            return $this->transport->send($method, $path, $query, $body, $this->tokens->accessToken());
        } catch (InvalidTokenException) {
            $this->tokens->invalidate();

            return $this->transport->send($method, $path, $query, $body, $this->tokens->accessToken());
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
```

- [ ] **Step 6: Rodar e ver passar**

Run: `vendor/bin/phpunit tests/Unit/Auth/TokenManagerTest.php tests/Unit/Http/ConnectorTest.php`
Expected: `OK (13 tests, ...)`.

- [ ] **Step 7: Commit**

```bash
git add src/Auth/TokenManager.php src/Http/Connector.php tests/TestCase.php tests/Unit/Auth/TokenManagerTest.php tests/Unit/Http/ConnectorTest.php
git commit -m "feat: add token manager with proactive refresh and authenticated connector" -m "Co-Authored-By: Claude Opus 5 (1M context) <noreply@anthropic.com>
Claude-Session: https://claude.ai/code/session_01PM2YNtdYm3owoDmHrMKCZw"
```

---

### Task 6: Arr + DTOs básicos (Paginated, Category, Warehouse, Inventory, ProductInventory)

**Files:**
- Create: `src/Support/Arr.php`
- Create: `src/Data/Paginated.php`, `src/Data/Category.php`, `src/Data/Warehouse.php`, `src/Data/Inventory.php`, `src/Data/ProductInventory.php`
- Create: `tests/Fixtures/categories.json`, `warehouses.json`, `stock-by-sku.json`, `stock-by-vid.json`, `stock-by-pid.json`
- Test: `tests/Unit/Support/ArrTest.php`, `tests/Unit/Data/InventoryDataTest.php`

**Interfaces:**
- Consumes: `UnexpectedResponseException` (Task 2); `TestCase::fixtureData()` (Task 3).
- Produces: `Support\Arr` (estático):
  - `ensureArray(mixed $value, string $context): array` (lança `UnexpectedResponseException`)
  - `string(array $data, string $key): ?string`, `requiredString(array $data, string $key): string`
  - `int(array $data, string $key): ?int`, `bool(array $data, string $key): ?bool`
  - `records(array $data, string $key): list<array>`, `strings(array $data, string $key): list<string>`
  - `dateFromMilliseconds(array $data, string $key): ?DateTimeImmutable`
- Produces: `Paginated<T>` com `list<T> $items`, `int $page`, `int $perPage`, `int $total`, `int $totalPages`, `static fromPage(array $data, array $items): self`, `hasMorePages(): bool` e `raw(): array`.
- Produces: `Category(?string $id, string $name, int $level, ?string $parentName)` com `static flattenTree(array $tree): list<Category>`.
- Produces: `Warehouse` com `?string $id`, `?string $name`, `?string $countryCode`, `?string $countryName`, `bool $disabled`, `static fromArray(array $data)` e `raw()`.
- Produces: `Inventory` com `?string $countryCode`, `int $total`, `?int $cjInventory`, `?int $factoryInventory`, `?int $verifiedWarehouse`, `?string $warehouseId`, `?string $warehouseName`, `static fromArray(array $data)`, `static collect(array $records): list<Inventory>` e `raw()`.
- Produces: `ProductInventory` com `list<Inventory> $warehouses`, `array<string, list<Inventory>> $variants` (chave = vid), `static fromArray(array $data)` e `raw()`.

- [ ] **Step 1: Criar as fixtures**

`tests/Fixtures/categories.json`:
```json
{
    "code": 200,
    "result": true,
    "message": "Success",
    "data": [
        {
            "categoryFirstName": "Computer & Office",
            "categoryFirstList": [
                {
                    "categorySecondName": "Office Electronics",
                    "categorySecondList": [
                        { "categoryId": "2252588B-72E3-4397-8C92-7D9967161084", "categoryName": "Office & School Supplies" },
                        { "categoryId": "3352588B-72E3-4397-8C92-7D9967161085", "categoryName": "Printers" }
                    ]
                }
            ]
        }
    ],
    "requestId": "ae543fd1-cdd7-4a61-974a-1340fea678c6"
}
```

`tests/Fixtures/warehouses.json`:
```json
{
    "code": 200,
    "success": true,
    "message": "Success",
    "data": [
        { "areaCn": "中国仓", "areaEn": "China Warehouse", "areaId": 1, "countryCode": "CN", "nameEn": "China", "valueEn": "CN", "disabled": false, "id": "1" },
        { "areaCn": "美国仓", "areaEn": "US Warehouse", "areaId": 2, "countryCode": "US", "nameEn": "United States", "valueEn": "US", "disabled": true, "id": "2" }
    ],
    "requestId": "ae543fd1-cdd7-4a61-974a-1340fea678c6"
}
```

`tests/Fixtures/stock-by-sku.json`:
```json
{
    "code": 200,
    "result": true,
    "message": "Success",
    "data": [
        { "areaEn": "China Warehouse", "areaId": 1, "countryCode": "CN", "totalInventoryNum": 777566, "cjInventoryNum": 0, "factoryInventoryNum": 777566, "countryNameEn": "China", "stock": null },
        { "areaEn": "US Warehouse", "areaId": 2, "countryCode": "US", "totalInventoryNum": 36, "cjInventoryNum": 36, "factoryInventoryNum": 0, "countryNameEn": "United States of America (the)", "stock": null }
    ],
    "requestId": "dd4c7d122df24b80a094a4aba073724f",
    "success": true
}
```

`tests/Fixtures/stock-by-vid.json`:
```json
{
    "code": 200,
    "result": true,
    "message": "Success",
    "data": [
        {
            "vid": "7874B45D-E971-4DC8-8F59-40530B0F6B77",
            "areaId": "1",
            "areaEn": "China Warehouse",
            "countryCode": "CN",
            "storageNum": 10877,
            "totalInventoryNum": 10877,
            "cjInventoryNum": 700,
            "factoryInventoryNum": 10177,
            "stock": [
                { "stockId": "{6709CCD7-0DC7-43B1-B310-17AB499E9B0A}", "inventory": 0, "factoryInventory": 11092 }
            ]
        }
    ],
    "requestId": "bcde45ac-da31-4fc7-a05e-e3b23a1e6694"
}
```

`tests/Fixtures/stock-by-pid.json`:
```json
{
    "success": true,
    "code": 200,
    "message": "",
    "data": {
        "inventories": [
            { "areaEn": "US Warehouse", "areaId": 2, "countryCode": "US", "totalInventoryNum": 264, "cjInventoryNum": 264, "factoryInventoryNum": 0, "countryNameEn": "US Warehouse", "stock": null }
        ],
        "variantInventories": [
            {
                "vid": "1796078021431009280",
                "inventory": [
                    { "countryCode": "CN", "totalInventory": 10044, "cjInventory": 0, "factoryInventory": 10044, "verifiedWarehouse": 2, "stock": [] }
                ]
            }
        ]
    },
    "requestId": "cb927bfa8400421e923a55f81eaafce0"
}
```

- [ ] **Step 2: Escrever os testes que falham**

`tests/Unit/Support/ArrTest.php`:
```php
<?php

declare(strict_types=1);

namespace Thayron\CjDropshipping\Tests\Unit\Support;

use PHPUnit\Framework\TestCase;
use Thayron\CjDropshipping\Exceptions\UnexpectedResponseException;
use Thayron\CjDropshipping\Support\Arr;

final class ArrTest extends TestCase
{
    public function test_reads_scalars_as_typed_values(): void
    {
        $data = ['price' => 58.09, 'weight' => 1580.0, 'count' => '12', 'flag' => 1, 'off' => 'false', 'nested' => ['x']];

        $this->assertSame('58.09', Arr::string($data, 'price'));
        $this->assertSame('1580', Arr::string($data, 'weight'));
        $this->assertNull(Arr::string($data, 'nested'));
        $this->assertNull(Arr::string($data, 'missing'));
        $this->assertSame(12, Arr::int($data, 'count'));
        $this->assertTrue(Arr::bool($data, 'flag'));
        $this->assertFalse(Arr::bool($data, 'off'));
        $this->assertNull(Arr::bool($data, 'missing'));
    }

    public function test_required_string_throws_when_missing(): void
    {
        $this->expectException(UnexpectedResponseException::class);

        Arr::requiredString([], 'pid');
    }

    public function test_strings_accepts_arrays_and_json_encoded_strings(): void
    {
        $this->assertSame(['a.jpg', 'b.jpg'], Arr::strings(['images' => ['a.jpg', '', 'b.jpg']], 'images'));
        $this->assertSame(['a.jpg', 'b.jpg'], Arr::strings(['images' => '["a.jpg","b.jpg"]'], 'images'));
        $this->assertSame(['a.jpg'], Arr::strings(['images' => 'a.jpg'], 'images'));
        $this->assertSame([], Arr::strings(['images' => null], 'images'));
    }

    public function test_records_keeps_only_arrays(): void
    {
        $this->assertSame([['id' => 1]], Arr::records(['items' => [['id' => 1], 'junk', null]], 'items'));
        $this->assertSame([], Arr::records(['items' => null], 'items'));
    }

    public function test_date_from_milliseconds(): void
    {
        $this->assertSame('2025-03-29T03:16:54+00:00', Arr::dateFromMilliseconds(['createAt' => 1743218214000], 'createAt')?->format(DATE_ATOM));
        $this->assertNull(Arr::dateFromMilliseconds([], 'createAt'));
    }

    public function test_ensure_array_throws_for_non_arrays(): void
    {
        $this->assertSame(['a' => 1], Arr::ensureArray(['a' => 1], 'product'));

        $this->expectException(UnexpectedResponseException::class);
        $this->expectExceptionMessage('Unexpected CJdropshipping response for product.');

        Arr::ensureArray(null, 'product');
    }
}
```

`tests/Unit/Data/InventoryDataTest.php`:
```php
<?php

declare(strict_types=1);

namespace Thayron\CjDropshipping\Tests\Unit\Data;

use Thayron\CjDropshipping\Data\Category;
use Thayron\CjDropshipping\Data\Inventory;
use Thayron\CjDropshipping\Data\Paginated;
use Thayron\CjDropshipping\Data\ProductInventory;
use Thayron\CjDropshipping\Data\Warehouse;
use Thayron\CjDropshipping\Tests\TestCase;

final class InventoryDataTest extends TestCase
{
    public function test_flattens_category_tree(): void
    {
        $categories = Category::flattenTree(self::fixtureData('categories'));

        $this->assertCount(4, $categories);
        $this->assertEquals(new Category(null, 'Computer & Office', 1, null), $categories[0]);
        $this->assertEquals(new Category(null, 'Office Electronics', 2, 'Computer & Office'), $categories[1]);
        $this->assertEquals(new Category('2252588B-72E3-4397-8C92-7D9967161084', 'Office & School Supplies', 3, 'Office Electronics'), $categories[2]);
        $this->assertSame('Printers', $categories[3]->name);
    }

    public function test_builds_warehouse(): void
    {
        $records = self::fixtureData('warehouses');
        $warehouse = Warehouse::fromArray($records[1]);

        $this->assertSame('2', $warehouse->id);
        $this->assertSame('US Warehouse', $warehouse->name);
        $this->assertSame('US', $warehouse->countryCode);
        $this->assertSame('United States', $warehouse->countryName);
        $this->assertTrue($warehouse->disabled);
        $this->assertSame($records[1], $warehouse->raw());
    }

    public function test_builds_inventory_from_warehouse_format(): void
    {
        $inventories = Inventory::collect(self::fixtureData('stock-by-sku'));

        $this->assertCount(2, $inventories);
        $this->assertSame('US', $inventories[1]->countryCode);
        $this->assertSame(36, $inventories[1]->total);
        $this->assertSame(36, $inventories[1]->cjInventory);
        $this->assertSame(0, $inventories[1]->factoryInventory);
        $this->assertSame('2', $inventories[1]->warehouseId);
        $this->assertSame('US Warehouse', $inventories[1]->warehouseName);
        $this->assertNull($inventories[1]->verifiedWarehouse);
    }

    public function test_builds_inventory_from_variant_format(): void
    {
        $inventory = Inventory::fromArray(['countryCode' => 'CN', 'totalInventory' => 12912, 'cjInventory' => 0, 'factoryInventory' => 12912, 'verifiedWarehouse' => 2]);

        $this->assertSame(12912, $inventory->total);
        $this->assertSame(12912, $inventory->factoryInventory);
        $this->assertSame(2, $inventory->verifiedWarehouse);
        $this->assertNull($inventory->warehouseId);
    }

    public function test_builds_product_inventory(): void
    {
        $inventory = ProductInventory::fromArray(self::fixtureData('stock-by-pid'));

        $this->assertCount(1, $inventory->warehouses);
        $this->assertSame(264, $inventory->warehouses[0]->total);
        $this->assertSame(['1796078021431009280'], array_keys($inventory->variants));
        $this->assertSame(10044, $inventory->variants['1796078021431009280'][0]->total);
    }

    public function test_paginates(): void
    {
        $data = ['pageNumber' => 1, 'pageSize' => 20, 'totalRecords' => 45, 'totalPages' => 3, 'content' => []];
        $page = Paginated::fromPage($data, ['a', 'b']);

        $this->assertSame(['a', 'b'], $page->items);
        $this->assertSame(1, $page->page);
        $this->assertSame(20, $page->perPage);
        $this->assertSame(45, $page->total);
        $this->assertSame(3, $page->totalPages);
        $this->assertTrue($page->hasMorePages());
        $this->assertSame($data, $page->raw());
        $this->assertFalse(Paginated::fromPage(['pageNumber' => 3, 'totalPages' => 3], [])->hasMorePages());
    }
}
```

- [ ] **Step 3: Rodar e ver falhar**

Run: `vendor/bin/phpunit tests/Unit/Support/ArrTest.php tests/Unit/Data/InventoryDataTest.php`
Expected: FAIL — `Class "Thayron\CjDropshipping\Support\Arr" not found`.

- [ ] **Step 4: Implementar `src/Support/Arr.php`**

```php
<?php

declare(strict_types=1);

namespace Thayron\CjDropshipping\Support;

use DateTimeImmutable;
use Thayron\CjDropshipping\Exceptions\UnexpectedResponseException;

/**
 * Typed, tolerant readers for decoded CJ payloads.
 */
final class Arr
{
    /**
     * @return array<array-key, mixed>
     */
    public static function ensureArray(mixed $value, string $context): array
    {
        if (! is_array($value)) {
            throw new UnexpectedResponseException("Unexpected CJdropshipping response for {$context}.");
        }

        return $value;
    }

    /**
     * @param  array<array-key, mixed>  $data
     */
    public static function string(array $data, string $key): ?string
    {
        $value = $data[$key] ?? null;

        return is_scalar($value) && ! is_bool($value) ? (string) $value : null;
    }

    /**
     * @param  array<array-key, mixed>  $data
     */
    public static function requiredString(array $data, string $key): string
    {
        $value = self::string($data, $key);

        if ($value === null || $value === '') {
            throw new UnexpectedResponseException("The CJdropshipping response is missing [{$key}].");
        }

        return $value;
    }

    /**
     * @param  array<array-key, mixed>  $data
     */
    public static function int(array $data, string $key): ?int
    {
        $value = $data[$key] ?? null;

        return is_numeric($value) ? (int) $value : null;
    }

    /**
     * @param  array<array-key, mixed>  $data
     */
    public static function bool(array $data, string $key): ?bool
    {
        $value = $data[$key] ?? null;

        return match (true) {
            is_bool($value) => $value,
            $value === 1, $value === '1', $value === 'true' => true,
            $value === 0, $value === '0', $value === 'false' => false,
            default => null,
        };
    }

    /**
     * @param  array<array-key, mixed>  $data
     * @return list<array<array-key, mixed>>
     */
    public static function records(array $data, string $key): array
    {
        $value = $data[$key] ?? null;

        if (! is_array($value)) {
            return [];
        }

        return array_values(array_filter($value, is_array(...)));
    }

    /**
     * Read a list of strings that CJ may send as an array or as a JSON-encoded string.
     *
     * @param  array<array-key, mixed>  $data
     * @return list<string>
     */
    public static function strings(array $data, string $key): array
    {
        $value = $data[$key] ?? null;

        if (is_string($value)) {
            $decoded = json_decode($value, true);
            $value = is_array($decoded) ? $decoded : [$value];
        }

        if (! is_array($value)) {
            return [];
        }

        $strings = [];

        foreach ($value as $item) {
            if (is_scalar($item) && ! is_bool($item) && (string) $item !== '') {
                $strings[] = (string) $item;
            }
        }

        return $strings;
    }

    /**
     * @param  array<array-key, mixed>  $data
     */
    public static function dateFromMilliseconds(array $data, string $key): ?DateTimeImmutable
    {
        $milliseconds = self::int($data, $key);

        if ($milliseconds === null) {
            return null;
        }

        $date = DateTimeImmutable::createFromFormat('U', (string) intdiv($milliseconds, 1000));

        return $date === false ? null : $date;
    }
}
```

- [ ] **Step 5: Implementar os DTOs**

`src/Data/Paginated.php`:
```php
<?php

declare(strict_types=1);

namespace Thayron\CjDropshipping\Data;

use Thayron\CjDropshipping\Support\Arr;

/**
 * @template T
 */
final readonly class Paginated
{
    /**
     * @param  list<T>  $items
     * @param  array<array-key, mixed>  $raw
     */
    public function __construct(
        public array $items,
        public int $page,
        public int $perPage,
        public int $total,
        public int $totalPages,
        private array $raw = [],
    ) {
    }

    /**
     * @template TItem
     *
     * @param  array<array-key, mixed>  $data  CJ page object (pageNumber, pageSize, totalRecords, totalPages).
     * @param  list<TItem>  $items
     * @return self<TItem>
     */
    public static function fromPage(array $data, array $items): self
    {
        return new self(
            $items,
            Arr::int($data, 'pageNumber') ?? 1,
            Arr::int($data, 'pageSize') ?? count($items),
            Arr::int($data, 'totalRecords') ?? count($items),
            Arr::int($data, 'totalPages') ?? 1,
            $data,
        );
    }

    public function hasMorePages(): bool
    {
        return $this->page < $this->totalPages;
    }

    /**
     * @return array<array-key, mixed>
     */
    public function raw(): array
    {
        return $this->raw;
    }
}
```

`src/Data/Category.php`:
```php
<?php

declare(strict_types=1);

namespace Thayron\CjDropshipping\Data;

use Thayron\CjDropshipping\Support\Arr;

final readonly class Category
{
    /**
     * @param  string|null  $id  Only third-level categories have an id in CJ.
     */
    public function __construct(
        public ?string $id,
        public string $name,
        public int $level,
        public ?string $parentName,
    ) {
    }

    /**
     * @param  array<array-key, mixed>  $tree  The `data` of product/getCategory.
     * @return list<self>
     */
    public static function flattenTree(array $tree): array
    {
        $categories = [];

        foreach (array_filter($tree, is_array(...)) as $first) {
            $firstName = Arr::string($first, 'categoryFirstName') ?? '';
            $categories[] = new self(null, $firstName, 1, null);

            foreach (Arr::records($first, 'categoryFirstList') as $second) {
                $secondName = Arr::string($second, 'categorySecondName') ?? '';
                $categories[] = new self(null, $secondName, 2, $firstName);

                foreach (Arr::records($second, 'categorySecondList') as $third) {
                    $categories[] = new self(Arr::string($third, 'categoryId'), Arr::string($third, 'categoryName') ?? '', 3, $secondName);
                }
            }
        }

        return $categories;
    }
}
```

`src/Data/Warehouse.php`:
```php
<?php

declare(strict_types=1);

namespace Thayron\CjDropshipping\Data;

use Thayron\CjDropshipping\Support\Arr;

final readonly class Warehouse
{
    /**
     * @param  array<array-key, mixed>  $raw
     */
    public function __construct(
        public ?string $id,
        public ?string $name,
        public ?string $countryCode,
        public ?string $countryName,
        public bool $disabled,
        private array $raw = [],
    ) {
    }

    /**
     * @param  array<array-key, mixed>  $data
     */
    public static function fromArray(array $data): self
    {
        return new self(
            Arr::string($data, 'areaId') ?? Arr::string($data, 'id'),
            Arr::string($data, 'areaEn'),
            Arr::string($data, 'countryCode'),
            Arr::string($data, 'nameEn'),
            Arr::bool($data, 'disabled') ?? false,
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
```

`src/Data/Inventory.php`:
```php
<?php

declare(strict_types=1);

namespace Thayron\CjDropshipping\Data;

use Thayron\CjDropshipping\Support\Arr;

/**
 * Stock level in one country/warehouse. Normalizes both CJ inventory formats.
 */
final readonly class Inventory
{
    /**
     * @param  int|null  $verifiedWarehouse  1 = verified, 2 = unverified.
     * @param  array<array-key, mixed>  $raw
     */
    public function __construct(
        public ?string $countryCode,
        public int $total,
        public ?int $cjInventory,
        public ?int $factoryInventory,
        public ?int $verifiedWarehouse,
        public ?string $warehouseId,
        public ?string $warehouseName,
        private array $raw = [],
    ) {
    }

    /**
     * @param  array<array-key, mixed>  $data
     */
    public static function fromArray(array $data): self
    {
        return new self(
            Arr::string($data, 'countryCode'),
            Arr::int($data, 'totalInventoryNum') ?? Arr::int($data, 'totalInventory') ?? 0,
            Arr::int($data, 'cjInventoryNum') ?? Arr::int($data, 'cjInventory'),
            Arr::int($data, 'factoryInventoryNum') ?? Arr::int($data, 'factoryInventory'),
            Arr::int($data, 'verifiedWarehouse'),
            Arr::string($data, 'areaId'),
            Arr::string($data, 'areaEn'),
            $data,
        );
    }

    /**
     * @param  array<array-key, mixed>  $records
     * @return list<self>
     */
    public static function collect(array $records): array
    {
        return array_values(array_map(self::fromArray(...), array_filter($records, is_array(...))));
    }

    /**
     * @return array<array-key, mixed>
     */
    public function raw(): array
    {
        return $this->raw;
    }
}
```

`src/Data/ProductInventory.php`:
```php
<?php

declare(strict_types=1);

namespace Thayron\CjDropshipping\Data;

use Thayron\CjDropshipping\Support\Arr;

final readonly class ProductInventory
{
    /**
     * @param  list<Inventory>  $warehouses  Product stock per warehouse.
     * @param  array<string, list<Inventory>>  $variants  Stock per variant id.
     * @param  array<array-key, mixed>  $raw
     */
    public function __construct(
        public array $warehouses,
        public array $variants,
        private array $raw = [],
    ) {
    }

    /**
     * @param  array<array-key, mixed>  $data  The `data` of product/stock/getInventoryByPid.
     */
    public static function fromArray(array $data): self
    {
        $variants = [];

        foreach (Arr::records($data, 'variantInventories') as $variant) {
            $vid = Arr::string($variant, 'vid');

            if ($vid !== null) {
                $variants[$vid] = Inventory::collect(Arr::records($variant, 'inventory'));
            }
        }

        return new self(Inventory::collect(Arr::records($data, 'inventories')), $variants, $data);
    }

    /**
     * @return array<array-key, mixed>
     */
    public function raw(): array
    {
        return $this->raw;
    }
}
```

- [ ] **Step 6: Rodar e ver passar**

Run: `vendor/bin/phpunit tests/Unit/Support/ArrTest.php tests/Unit/Data/InventoryDataTest.php`
Expected: `OK (12 tests, ...)`.

- [ ] **Step 7: Commit**

```bash
git add src/Support/Arr.php src/Data tests/Fixtures tests/Unit/Support tests/Unit/Data
git commit -m "feat: add response readers and pagination, category, warehouse and inventory data" -m "Co-Authored-By: Claude Opus 5 (1M context) <noreply@anthropic.com>
Claude-Session: https://claude.ai/code/session_01PM2YNtdYm3owoDmHrMKCZw"
```

---

### Task 7: DTOs de produto (Variant, Product, ProductSummary, MyProduct)

**Files:**
- Create: `src/Data/Variant.php`, `src/Data/Product.php`, `src/Data/ProductSummary.php`, `src/Data/MyProduct.php`
- Create: `tests/Fixtures/product-detail.json`, `variant-by-vid.json`, `product-list-v2.json`, `my-products.json`
- Test: `tests/Unit/Data/ProductDataTest.php`

**Interfaces:**
- Consumes: `Support\Arr` e `Data\Inventory::collect()` (Task 6); `TestCase::fixtureData()` (Task 3).
- Produces: `Variant` com `string $id`, `?string $productId`, `?string $name`, `?string $sku`, `?string $barcode`, `?string $key`, `?string $image`, `?string $weight` (g), `?string $length`/`$width`/`$height` (mm), `?string $sellPrice` (USD) e `list<Inventory> $inventories`, mais `static fromArray(array $data)`, `static collect(array $records): list<Variant>` e `raw()`.
- Produces: `Product` com `string $id`, `?string $name`, `?string $sku`, `?string $description`, `?string $mainImage`, `list<string> $images`, `?string $categoryId`, `?string $categoryName`, `?string $sellPrice`, `?string $weight`, `?string $status` e `list<Variant> $variants`, mais `static fromArray(array $data)` e `raw()`.
- Produces: `ProductSummary` com `string $id`, `?string $name`, `?string $sku`, `?string $image`, `?string $sellPrice`, `?string $categoryId`, `?int $listedCount`, `?int $warehouseInventory`, `?int $verifiedWarehouse` e `?string $description`, mais `static fromArray(array $data)` e `raw()`.
- Produces: `MyProduct` com `string $productId`, `?string $variantId`, `?string $name`, `?string $sku`, `?string $image`, `?string $sellPrice`, `?int $listedShopCount`, `?DateTimeImmutable $createdAt`, `?string $weight` e `?string $packWeight`, mais `static fromArray(array $data)` e `raw()`.

- [ ] **Step 1: Criar as fixtures**

`tests/Fixtures/product-detail.json`:
```json
{
    "code": 200,
    "result": true,
    "message": "Success",
    "data": {
        "pid": "000B9312-456A-4D31-94BD-B083E2A198E8",
        "productName": "[\"攀爬车 拖斗车 \"]",
        "productNameEn": "Small trailer model",
        "productSku": "CJJJJTJT05843",
        "bigImage": "https://cf.cjdropshipping.com/quick/product/c1f9aae8.jpg",
        "productImageSet": [
            "https://cf.cjdropshipping.com/quick/product/c1f9aae8.jpg",
            "https://cf.cjdropshipping.com/quick/product/a7657750.jpg"
        ],
        "productWeight": "1500.0",
        "productType": "ORDINARY_PRODUCT",
        "categoryId": "87CF251F-8D11-4DE0-A154-9694D9858EB3",
        "categoryName": "Home & Garden, Furniture / Home Storage / Home Office Storage",
        "sellPrice": 58.09,
        "description": "<p>Metal trailer model</p>",
        "status": "3",
        "variants": [
            {
                "vid": "D4057F56-3F09-4541-8461-9D76D014846D",
                "pid": "000B9312-456A-4D31-94BD-B083E2A198E8",
                "variantName": null,
                "variantNameEn": "Small trailer model Black",
                "variantSku": "CJJJJTJT05843-Black",
                "barcode": "6973990191234",
                "variantKey": "Black-XXL",
                "variantLength": 300,
                "variantWidth": 200,
                "variantHeight": 100,
                "variantWeight": 1580.00,
                "variantSellPrice": 58.09,
                "inventories": [
                    { "countryCode": "CN", "totalInventory": 12912, "cjInventory": 0, "factoryInventory": 12912, "verifiedWarehouse": 2 }
                ]
            }
        ]
    },
    "requestId": "d8dc0b6d-0ed8-4e19-8f63-3f207ac39832"
}
```

`tests/Fixtures/variant-by-vid.json`:
```json
{
    "code": 200,
    "result": true,
    "message": "Success",
    "data": {
        "vid": "1371342252697325568",
        "pid": "00006BC5-E1F5-4C65-BE2B-3FE0956DA21C",
        "variantName": null,
        "variantNameEn": "a-Baby pacifier chain test1 Grey",
        "variantSku": "CJJSBGDY00002-Grey",
        "variantImage": "https://cf.cjdropshipping.com/grey.jpg",
        "barcode": "6973990191234",
        "variantKey": "Grey",
        "variantLength": 3,
        "variantWidth": 3,
        "variantHeight": 3,
        "variantWeight": 3.00,
        "variantSellPrice": 3.00,
        "inventories": [
            { "countryCode": "CN", "totalInventory": 11092, "cjInventory": 0, "factoryInventory": 11092, "verifiedWarehouse": 2 }
        ]
    },
    "requestId": "9b86a5e2-40c3-492c-92b2-4634fa4c4a21"
}
```

`tests/Fixtures/product-list-v2.json`:
```json
{
    "code": 200,
    "result": true,
    "message": "Success",
    "data": {
        "pageSize": 2,
        "pageNumber": 1,
        "totalRecords": 3,
        "totalPages": 2,
        "content": [
            {
                "productList": [
                    {
                        "id": "04A22450-67F0-4617-A132-E7AE7F8963B0",
                        "nameEn": "Personalized Belly-baring Cat Ear Hoody Coat",
                        "sku": "CJNSSYWY01847",
                        "bigImage": "https://cc-west-usa.oss-us-west-1.aliyuncs.com/20210129/2167381084610.png",
                        "sellPrice": "11.85",
                        "listedNum": 100,
                        "categoryId": "5E656DFB-9BAE-44DD-A755-40AFA2E0E686",
                        "warehouseInventoryNum": 500,
                        "verifiedWarehouse": 1,
                        "description": "Product description..."
                    },
                    {
                        "id": "15B33561-78F1-5728-B243-F8BF9A9074C1",
                        "nameEn": "Yoga Mat",
                        "sku": "CJYOGA00001",
                        "bigImage": "https://cf.cjdropshipping.com/yoga.png",
                        "sellPrice": "7.20",
                        "listedNum": 12,
                        "categoryId": "6F767EFC-0CBF-55EE-B866-51BFB3F1F797",
                        "warehouseInventoryNum": 80,
                        "verifiedWarehouse": 2
                    }
                ],
                "relatedCategoryList": [],
                "keyWord": "hoodie",
                "keyWordOld": "hoodie"
            }
        ]
    },
    "requestId": "f95cd31d-3907-47ce-ac1a-dfdee4315960"
}
```

`tests/Fixtures/my-products.json`:
```json
{
    "code": 200,
    "result": true,
    "message": "Success",
    "data": {
        "pageSize": 10,
        "pageNumber": 1,
        "totalRecords": 1,
        "totalPages": 1,
        "content": [
            {
                "productId": "01118E21-A8B9-45CE-A16C-75232FB8A14A",
                "packWeight": "530.0",
                "weight": "480.0",
                "bigImage": "https://cf.cjdropshipping.com/15926688/9714688036284.jpg",
                "nameEn": "3D wooden three-dimensional puzzle",
                "sku": "CJWJWJJM00719",
                "sellPrice": "2.4",
                "listedShopNum": "0",
                "vid": "7986724D-7214-4B4B-A184-493E7BD78F47",
                "createAt": 1743218214000
            }
        ]
    },
    "requestId": "0f9a7c1e-7b1b-4a1e-9d4e-2b6f0b1a2c3d"
}
```

- [ ] **Step 2: Escrever o teste que falha**

`tests/Unit/Data/ProductDataTest.php`:
```php
<?php

declare(strict_types=1);

namespace Thayron\CjDropshipping\Tests\Unit\Data;

use Thayron\CjDropshipping\Data\MyProduct;
use Thayron\CjDropshipping\Data\Product;
use Thayron\CjDropshipping\Data\ProductSummary;
use Thayron\CjDropshipping\Data\Variant;
use Thayron\CjDropshipping\Exceptions\UnexpectedResponseException;
use Thayron\CjDropshipping\Tests\TestCase;

final class ProductDataTest extends TestCase
{
    public function test_builds_product_with_variants_and_inventory(): void
    {
        $data = self::fixtureData('product-detail');
        $product = Product::fromArray($data);

        $this->assertSame('000B9312-456A-4D31-94BD-B083E2A198E8', $product->id);
        $this->assertSame('Small trailer model', $product->name);
        $this->assertSame('CJJJJTJT05843', $product->sku);
        $this->assertSame('<p>Metal trailer model</p>', $product->description);
        $this->assertSame('https://cf.cjdropshipping.com/quick/product/c1f9aae8.jpg', $product->mainImage);
        $this->assertCount(2, $product->images);
        $this->assertSame('87CF251F-8D11-4DE0-A154-9694D9858EB3', $product->categoryId);
        $this->assertSame('58.09', $product->sellPrice);
        $this->assertSame('1500.0', $product->weight);
        $this->assertSame('3', $product->status);
        $this->assertSame($data, $product->raw());

        $this->assertCount(1, $product->variants);
        $variant = $product->variants[0];
        $this->assertSame('D4057F56-3F09-4541-8461-9D76D014846D', $variant->id);
        $this->assertSame('Small trailer model Black', $variant->name);
        $this->assertSame('CJJJJTJT05843-Black', $variant->sku);
        $this->assertSame('Black-XXL', $variant->key);
        $this->assertSame('58.09', $variant->sellPrice);
        $this->assertSame('1580', $variant->weight);
        $this->assertSame('300', $variant->length);
        $this->assertSame(12912, $variant->inventories[0]->total);
    }

    public function test_product_images_accept_json_string_and_fall_back_to_main_image(): void
    {
        $fromString = Product::fromArray(['pid' => 'p-1', 'productImageSet' => '["a.jpg","b.jpg"]']);
        $fallback = Product::fromArray(['pid' => 'p-2', 'bigImage' => 'main.jpg']);

        $this->assertSame(['a.jpg', 'b.jpg'], $fromString->images);
        $this->assertSame(['main.jpg'], $fallback->images);
        $this->assertSame([], $fallback->variants);
    }

    public function test_product_requires_id(): void
    {
        $this->expectException(UnexpectedResponseException::class);

        Product::fromArray(['productNameEn' => 'No id']);
    }

    public function test_builds_variant_by_vid(): void
    {
        $variant = Variant::fromArray(self::fixtureData('variant-by-vid'));

        $this->assertSame('1371342252697325568', $variant->id);
        $this->assertSame('00006BC5-E1F5-4C65-BE2B-3FE0956DA21C', $variant->productId);
        $this->assertSame('https://cf.cjdropshipping.com/grey.jpg', $variant->image);
        $this->assertSame('3', $variant->sellPrice);
        $this->assertCount(1, $variant->inventories);
    }

    public function test_builds_product_summary(): void
    {
        $record = self::fixtureData('product-list-v2')['content'][0]['productList'][0];
        $summary = ProductSummary::fromArray($record);

        $this->assertSame('04A22450-67F0-4617-A132-E7AE7F8963B0', $summary->id);
        $this->assertSame('Personalized Belly-baring Cat Ear Hoody Coat', $summary->name);
        $this->assertSame('CJNSSYWY01847', $summary->sku);
        $this->assertSame('11.85', $summary->sellPrice);
        $this->assertSame(100, $summary->listedCount);
        $this->assertSame(500, $summary->warehouseInventory);
        $this->assertSame(1, $summary->verifiedWarehouse);
        $this->assertSame('Product description...', $summary->description);
    }

    public function test_builds_my_product(): void
    {
        $record = self::fixtureData('my-products')['content'][0];
        $myProduct = MyProduct::fromArray($record);

        $this->assertSame('01118E21-A8B9-45CE-A16C-75232FB8A14A', $myProduct->productId);
        $this->assertSame('7986724D-7214-4B4B-A184-493E7BD78F47', $myProduct->variantId);
        $this->assertSame('2.4', $myProduct->sellPrice);
        $this->assertSame(0, $myProduct->listedShopCount);
        $this->assertSame('2025-03-29T03:16:54+00:00', $myProduct->createdAt?->format(DATE_ATOM));
        $this->assertSame('530.0', $myProduct->packWeight);
    }
}
```

- [ ] **Step 3: Rodar e ver falhar**

Run: `vendor/bin/phpunit tests/Unit/Data/ProductDataTest.php`
Expected: FAIL — `Class "Thayron\CjDropshipping\Data\Product" not found`.

- [ ] **Step 4: Implementar `src/Data/Variant.php`**

```php
<?php

declare(strict_types=1);

namespace Thayron\CjDropshipping\Data;

use Thayron\CjDropshipping\Support\Arr;

final readonly class Variant
{
    /**
     * @param  string|null  $key  Option values joined by "-", e.g. "Black-XXL".
     * @param  string|null  $weight  Grams.
     * @param  string|null  $length  Millimeters.
     * @param  string|null  $sellPrice  USD.
     * @param  list<Inventory>  $inventories
     * @param  array<array-key, mixed>  $raw
     */
    public function __construct(
        public string $id,
        public ?string $productId,
        public ?string $name,
        public ?string $sku,
        public ?string $barcode,
        public ?string $key,
        public ?string $image,
        public ?string $weight,
        public ?string $length,
        public ?string $width,
        public ?string $height,
        public ?string $sellPrice,
        public array $inventories = [],
        private array $raw = [],
    ) {
    }

    /**
     * @param  array<array-key, mixed>  $data
     */
    public static function fromArray(array $data): self
    {
        return new self(
            Arr::requiredString($data, 'vid'),
            Arr::string($data, 'pid'),
            Arr::string($data, 'variantNameEn') ?? Arr::string($data, 'variantName'),
            Arr::string($data, 'variantSku'),
            Arr::string($data, 'barcode'),
            Arr::string($data, 'variantKey'),
            Arr::string($data, 'variantImage'),
            Arr::string($data, 'variantWeight'),
            Arr::string($data, 'variantLength'),
            Arr::string($data, 'variantWidth'),
            Arr::string($data, 'variantHeight'),
            Arr::string($data, 'variantSellPrice'),
            Inventory::collect(Arr::records($data, 'inventories')),
            $data,
        );
    }

    /**
     * @param  array<array-key, mixed>  $records
     * @return list<self>
     */
    public static function collect(array $records): array
    {
        return array_values(array_map(self::fromArray(...), array_filter($records, is_array(...))));
    }

    /**
     * @return array<array-key, mixed>
     */
    public function raw(): array
    {
        return $this->raw;
    }
}
```

- [ ] **Step 5: Implementar `src/Data/Product.php`**

```php
<?php

declare(strict_types=1);

namespace Thayron\CjDropshipping\Data;

use Thayron\CjDropshipping\Support\Arr;

final readonly class Product
{
    /**
     * @param  string|null  $description  HTML.
     * @param  list<string>  $images
     * @param  string|null  $sellPrice  USD.
     * @param  string|null  $weight  Grams.
     * @param  list<Variant>  $variants
     * @param  array<array-key, mixed>  $raw
     */
    public function __construct(
        public string $id,
        public ?string $name,
        public ?string $sku,
        public ?string $description,
        public ?string $mainImage,
        public array $images,
        public ?string $categoryId,
        public ?string $categoryName,
        public ?string $sellPrice,
        public ?string $weight,
        public ?string $status,
        public array $variants = [],
        private array $raw = [],
    ) {
    }

    /**
     * @param  array<array-key, mixed>  $data  The `data` of product/query.
     */
    public static function fromArray(array $data): self
    {
        $mainImage = Arr::string($data, 'bigImage');
        $images = Arr::strings($data, 'productImageSet');

        if ($images === [] && $mainImage !== null) {
            $images = [$mainImage];
        }

        return new self(
            Arr::requiredString($data, 'pid'),
            Arr::string($data, 'productNameEn'),
            Arr::string($data, 'productSku'),
            Arr::string($data, 'description'),
            $mainImage,
            $images,
            Arr::string($data, 'categoryId'),
            Arr::string($data, 'categoryName'),
            Arr::string($data, 'sellPrice'),
            Arr::string($data, 'productWeight'),
            Arr::string($data, 'status'),
            Variant::collect(Arr::records($data, 'variants')),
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
```

- [ ] **Step 6: Implementar `src/Data/ProductSummary.php` e `src/Data/MyProduct.php`**

`src/Data/ProductSummary.php`:
```php
<?php

declare(strict_types=1);

namespace Thayron\CjDropshipping\Data;

use Thayron\CjDropshipping\Support\Arr;

final readonly class ProductSummary
{
    /**
     * @param  string|null  $description  Only present when searching with ProductFeature::Description.
     * @param  array<array-key, mixed>  $raw
     */
    public function __construct(
        public string $id,
        public ?string $name,
        public ?string $sku,
        public ?string $image,
        public ?string $sellPrice,
        public ?string $categoryId,
        public ?int $listedCount,
        public ?int $warehouseInventory,
        public ?int $verifiedWarehouse,
        public ?string $description,
        private array $raw = [],
    ) {
    }

    /**
     * @param  array<array-key, mixed>  $data  One item of listV2 `productList`.
     */
    public static function fromArray(array $data): self
    {
        return new self(
            Arr::requiredString($data, 'id'),
            Arr::string($data, 'nameEn'),
            Arr::string($data, 'sku'),
            Arr::string($data, 'bigImage'),
            Arr::string($data, 'sellPrice'),
            Arr::string($data, 'categoryId'),
            Arr::int($data, 'listedNum'),
            Arr::int($data, 'warehouseInventoryNum'),
            Arr::int($data, 'verifiedWarehouse'),
            Arr::string($data, 'description'),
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
```

`src/Data/MyProduct.php`:
```php
<?php

declare(strict_types=1);

namespace Thayron\CjDropshipping\Data;

use DateTimeImmutable;
use Thayron\CjDropshipping\Support\Arr;

final readonly class MyProduct
{
    /**
     * @param  array<array-key, mixed>  $raw
     */
    public function __construct(
        public string $productId,
        public ?string $variantId,
        public ?string $name,
        public ?string $sku,
        public ?string $image,
        public ?string $sellPrice,
        public ?int $listedShopCount,
        public ?DateTimeImmutable $createdAt,
        public ?string $weight,
        public ?string $packWeight,
        private array $raw = [],
    ) {
    }

    /**
     * @param  array<array-key, mixed>  $data  One item of myProduct/query `content`.
     */
    public static function fromArray(array $data): self
    {
        return new self(
            Arr::requiredString($data, 'productId'),
            Arr::string($data, 'vid'),
            Arr::string($data, 'nameEn'),
            Arr::string($data, 'sku'),
            Arr::string($data, 'bigImage'),
            Arr::string($data, 'sellPrice'),
            Arr::int($data, 'listedShopNum'),
            Arr::dateFromMilliseconds($data, 'createAt'),
            Arr::string($data, 'weight'),
            Arr::string($data, 'packWeight'),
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
```

- [ ] **Step 7: Rodar e ver passar**

Run: `vendor/bin/phpunit tests/Unit/Data/ProductDataTest.php`
Expected: `OK (6 tests, ...)`.

- [ ] **Step 8: Commit**

```bash
git add src/Data tests/Fixtures tests/Unit/Data/ProductDataTest.php
git commit -m "feat: add product, variant, product summary and my product data" -m "Co-Authored-By: Claude Opus 5 (1M context) <noreply@anthropic.com>
Claude-Session: https://claude.ai/code/session_01PM2YNtdYm3owoDmHrMKCZw"
```

---

### Task 8: Enums + critérios de busca (ProductSearch, MyProductSearch)

**Files:**
- Create: `src/Enums/ProductSort.php`, `src/Enums/SortDirection.php`, `src/Enums/ProductFeature.php`
- Create: `src/Criteria/ProductSearch.php`, `src/Criteria/MyProductSearch.php`
- Test: `tests/Unit/Criteria/ProductSearchTest.php`

**Interfaces:**
- Produces: `enum ProductSort: int { BestMatch = 0; ListingCount = 1; Price = 2; CreatedAt = 3; Inventory = 4 }`, `enum SortDirection: string { Asc = 'asc'; Desc = 'desc' }`, `enum ProductFeature: string { Description = 'enable_description'; Category = 'enable_category'; Combine = 'enable_combine'; Video = 'enable_video' }`.
- Produces: `ProductSearch` (imutável) com:
  - `static make(): self`
  - `keyword(string)`, `category(string $categoryId)`, `country(string $countryCode)`, `priceBetween(?string $min, ?string $max)`
  - `orderBy(ProductSort $sort, SortDirection $direction = SortDirection::Desc)`, `withFeatures(ProductFeature ...$features)`
  - `page(int)` (1–1000), `perPage(int)` (1–100, padrão 20)
  - `toQuery(): array<string, mixed>` com as chaves `keyWord`, `categoryId`, `countryCode`, `startSellPrice`, `endSellPrice`, `orderBy`, `sort`, `features` (list<string>), `page`, `size`
  - propriedades públicas `readonly` `$page` e `$perPage`, e constantes `MAX_PAGE = 1000` e `MAX_PER_PAGE = 100`
- Produces: `MyProductSearch` (imutável) com:
  - `static make()`, `keyword(string)`, `category(string)`, `between(DateTimeInterface $start, DateTimeInterface $end)`, `page(int)`, `perPage(int)` (1–100, padrão 20)
  - `toQuery(): array<string, mixed>` com as chaves `keyword`, `categoryId`, `startAt`, `endAt` (formato `Y-m-d H:i:s`), `pageNum`, `pageSize`

- [ ] **Step 1: Escrever o teste que falha**

`tests/Unit/Criteria/ProductSearchTest.php`:
```php
<?php

declare(strict_types=1);

namespace Thayron\CjDropshipping\Tests\Unit\Criteria;

use DateTimeImmutable;
use InvalidArgumentException;
use PHPUnit\Framework\TestCase;
use Thayron\CjDropshipping\Criteria\MyProductSearch;
use Thayron\CjDropshipping\Criteria\ProductSearch;
use Thayron\CjDropshipping\Enums\ProductFeature;
use Thayron\CjDropshipping\Enums\ProductSort;
use Thayron\CjDropshipping\Enums\SortDirection;

final class ProductSearchTest extends TestCase
{
    public function test_default_query_only_has_pagination(): void
    {
        $this->assertSame(['page' => 1, 'size' => 20], ProductSearch::make()->toQuery());
    }

    public function test_builds_full_query(): void
    {
        $query = ProductSearch::make()
            ->keyword('yoga mat')
            ->category('cat-3')
            ->country('US')
            ->priceBetween('5.00', '20.00')
            ->orderBy(ProductSort::Price, SortDirection::Asc)
            ->withFeatures(ProductFeature::Description, ProductFeature::Category)
            ->page(3)
            ->perPage(50)
            ->toQuery();

        $this->assertSame([
            'keyWord' => 'yoga mat',
            'categoryId' => 'cat-3',
            'countryCode' => 'US',
            'startSellPrice' => '5.00',
            'endSellPrice' => '20.00',
            'orderBy' => 2,
            'sort' => 'asc',
            'features' => ['enable_description', 'enable_category'],
            'page' => 3,
            'size' => 50,
        ], $query);
    }

    public function test_is_immutable(): void
    {
        $original = ProductSearch::make();
        $changed = $original->keyword('hoodie')->page(2);

        $this->assertSame(['page' => 1, 'size' => 20], $original->toQuery());
        $this->assertSame(2, $changed->page);
    }

    public function test_rejects_page_above_cj_limit(): void
    {
        $this->expectException(InvalidArgumentException::class);

        ProductSearch::make()->page(1001);
    }

    public function test_rejects_page_below_one(): void
    {
        $this->expectException(InvalidArgumentException::class);

        ProductSearch::make()->page(0);
    }

    public function test_rejects_per_page_above_cj_limit(): void
    {
        $this->expectException(InvalidArgumentException::class);

        ProductSearch::make()->perPage(101);
    }

    public function test_builds_my_product_query(): void
    {
        $query = MyProductSearch::make()
            ->keyword('CJWJWJYZ02543')
            ->category('cat-3')
            ->between(new DateTimeImmutable('2026-01-01 00:00:00'), new DateTimeImmutable('2026-01-31 23:59:59'))
            ->page(2)
            ->perPage(50)
            ->toQuery();

        $this->assertSame([
            'keyword' => 'CJWJWJYZ02543',
            'categoryId' => 'cat-3',
            'startAt' => '2026-01-01 00:00:00',
            'endAt' => '2026-01-31 23:59:59',
            'pageNum' => 2,
            'pageSize' => 50,
        ], $query);
    }

    public function test_my_product_search_rejects_invalid_per_page(): void
    {
        $this->expectException(InvalidArgumentException::class);

        MyProductSearch::make()->perPage(0);
    }
}
```

- [ ] **Step 2: Rodar e ver falhar**

Run: `vendor/bin/phpunit tests/Unit/Criteria/ProductSearchTest.php`
Expected: FAIL — `Class "Thayron\CjDropshipping\Criteria\ProductSearch" not found`.

- [ ] **Step 3: Implementar os enums**

`src/Enums/ProductSort.php`:
```php
<?php

declare(strict_types=1);

namespace Thayron\CjDropshipping\Enums;

enum ProductSort: int
{
    case BestMatch = 0;
    case ListingCount = 1;
    case Price = 2;
    case CreatedAt = 3;
    case Inventory = 4;
}
```

`src/Enums/SortDirection.php`:
```php
<?php

declare(strict_types=1);

namespace Thayron\CjDropshipping\Enums;

enum SortDirection: string
{
    case Asc = 'asc';
    case Desc = 'desc';
}
```

`src/Enums/ProductFeature.php`:
```php
<?php

declare(strict_types=1);

namespace Thayron\CjDropshipping\Enums;

enum ProductFeature: string
{
    case Description = 'enable_description';
    case Category = 'enable_category';
    case Combine = 'enable_combine';
    case Video = 'enable_video';
}
```

- [ ] **Step 4: Implementar `src/Criteria/ProductSearch.php`**

```php
<?php

declare(strict_types=1);

namespace Thayron\CjDropshipping\Criteria;

use InvalidArgumentException;
use Thayron\CjDropshipping\Enums\ProductFeature;
use Thayron\CjDropshipping\Enums\ProductSort;
use Thayron\CjDropshipping\Enums\SortDirection;

/**
 * Criteria for product/listV2.
 */
final readonly class ProductSearch
{
    public const MAX_PAGE = 1000;

    public const MAX_PER_PAGE = 100;

    /**
     * @param  list<ProductFeature>  $features
     */
    private function __construct(
        public ?string $keyword = null,
        public ?string $categoryId = null,
        public ?string $countryCode = null,
        public ?string $minPrice = null,
        public ?string $maxPrice = null,
        public ?ProductSort $sort = null,
        public SortDirection $direction = SortDirection::Desc,
        public array $features = [],
        public int $page = 1,
        public int $perPage = 20,
    ) {
    }

    public static function make(): self
    {
        return new self();
    }

    public function keyword(string $keyword): self
    {
        return $this->with(['keyword' => $keyword]);
    }

    public function category(string $categoryId): self
    {
        return $this->with(['categoryId' => $categoryId]);
    }

    public function country(string $countryCode): self
    {
        return $this->with(['countryCode' => strtoupper($countryCode)]);
    }

    public function priceBetween(?string $min, ?string $max): self
    {
        return $this->with(['minPrice' => $min, 'maxPrice' => $max]);
    }

    public function orderBy(ProductSort $sort, SortDirection $direction = SortDirection::Desc): self
    {
        return $this->with(['sort' => $sort, 'direction' => $direction]);
    }

    public function withFeatures(ProductFeature ...$features): self
    {
        return $this->with(['features' => array_values($features)]);
    }

    public function page(int $page): self
    {
        if ($page < 1 || $page > self::MAX_PAGE) {
            throw new InvalidArgumentException(sprintf('The page must be between 1 and %d, %d given.', self::MAX_PAGE, $page));
        }

        return $this->with(['page' => $page]);
    }

    public function perPage(int $perPage): self
    {
        if ($perPage < 1 || $perPage > self::MAX_PER_PAGE) {
            throw new InvalidArgumentException(sprintf('Results per page must be between 1 and %d, %d given.', self::MAX_PER_PAGE, $perPage));
        }

        return $this->with(['perPage' => $perPage]);
    }

    /**
     * @return array<string, mixed>
     */
    public function toQuery(): array
    {
        return array_filter([
            'keyWord' => $this->keyword,
            'categoryId' => $this->categoryId,
            'countryCode' => $this->countryCode,
            'startSellPrice' => $this->minPrice,
            'endSellPrice' => $this->maxPrice,
            'orderBy' => $this->sort?->value,
            'sort' => $this->sort !== null ? $this->direction->value : null,
            'features' => $this->features === []
                ? null
                : array_map(fn (ProductFeature $feature): string => $feature->value, $this->features),
            'page' => $this->page,
            'size' => $this->perPage,
        ], fn (mixed $value): bool => $value !== null);
    }

    /**
     * @param  array<string, mixed>  $changes
     */
    private function with(array $changes): self
    {
        return new self(...array_merge(get_object_vars($this), $changes));
    }
}
```

- [ ] **Step 5: Implementar `src/Criteria/MyProductSearch.php`**

```php
<?php

declare(strict_types=1);

namespace Thayron\CjDropshipping\Criteria;

use DateTimeInterface;
use InvalidArgumentException;

/**
 * Criteria for product/myProduct/query.
 */
final readonly class MyProductSearch
{
    public const MAX_PER_PAGE = 100;

    private function __construct(
        public ?string $keyword = null,
        public ?string $categoryId = null,
        public ?string $startAt = null,
        public ?string $endAt = null,
        public int $page = 1,
        public int $perPage = 20,
    ) {
    }

    public static function make(): self
    {
        return new self();
    }

    public function keyword(string $keyword): self
    {
        return $this->with(['keyword' => $keyword]);
    }

    public function category(string $categoryId): self
    {
        return $this->with(['categoryId' => $categoryId]);
    }

    public function between(DateTimeInterface $start, DateTimeInterface $end): self
    {
        return $this->with(['startAt' => $start->format('Y-m-d H:i:s'), 'endAt' => $end->format('Y-m-d H:i:s')]);
    }

    public function page(int $page): self
    {
        if ($page < 1) {
            throw new InvalidArgumentException("The page must be at least 1, {$page} given.");
        }

        return $this->with(['page' => $page]);
    }

    public function perPage(int $perPage): self
    {
        if ($perPage < 1 || $perPage > self::MAX_PER_PAGE) {
            throw new InvalidArgumentException(sprintf('Results per page must be between 1 and %d, %d given.', self::MAX_PER_PAGE, $perPage));
        }

        return $this->with(['perPage' => $perPage]);
    }

    /**
     * @return array<string, mixed>
     */
    public function toQuery(): array
    {
        return array_filter([
            'keyword' => $this->keyword,
            'categoryId' => $this->categoryId,
            'startAt' => $this->startAt,
            'endAt' => $this->endAt,
            'pageNum' => $this->page,
            'pageSize' => $this->perPage,
        ], fn (mixed $value): bool => $value !== null);
    }

    /**
     * @param  array<string, mixed>  $changes
     */
    private function with(array $changes): self
    {
        return new self(...array_merge(get_object_vars($this), $changes));
    }
}
```

- [ ] **Step 6: Rodar e ver passar**

Run: `vendor/bin/phpunit tests/Unit/Criteria/ProductSearchTest.php`
Expected: `OK (8 tests, ...)`.

- [ ] **Step 7: Commit**

```bash
git add src/Enums src/Criteria tests/Unit/Criteria
git commit -m "feat: add immutable product search criteria" -m "Co-Authored-By: Claude Opus 5 (1M context) <noreply@anthropic.com>
Claude-Session: https://claude.ai/code/session_01PM2YNtdYm3owoDmHrMKCZw"
```

---

### Task 9: ProductResource

**Files:**
- Create: `src/Resources/ProductResource.php`
- Test: `tests/Unit/Resources/ProductResourceTest.php`

**Interfaces:**
- Consumes: `Connector::get()/post()` (Task 5); `Arr`, `Paginated`, `Category`, `Warehouse`, `Inventory`, `ProductInventory` (Task 6); `Product`, `Variant`, `ProductSummary`, `MyProduct` (Task 7); `ProductSearch`, `MyProductSearch` (Task 8); fixtures das Tasks 3, 6 e 7; `TestCase::connector()/storeValidToken()` (Task 5).
- Produces: `ProductResource::__construct(Connector $connector)` com os métodos:
  - `categories(): list<Category>`
  - `search(ProductSearch $criteria): Paginated<ProductSummary>`, `searchAll(ProductSearch $criteria): Generator<int, ProductSummary>`
  - `find(string $productId): Product`, `findBySku(string $productSku): Product`, `findByVariantSku(string $variantSku): Product`
  - `variants(string $productId, ?string $countryCode = null): list<Variant>`, `variant(string $variantId, bool $withInventory = true): Variant`
  - `inventoryByVariant(string $variantId): list<Inventory>`, `inventoryBySku(string $sku): list<Inventory>`, `inventoryByProduct(string $productId): ProductInventory`
  - `warehouses(): list<Warehouse>`
  - `myProducts(MyProductSearch $criteria): Paginated<MyProduct>`, `addToMyProducts(string $productId): bool`

- [ ] **Step 1: Escrever o teste que falha**

`tests/Unit/Resources/ProductResourceTest.php`:
```php
<?php

declare(strict_types=1);

namespace Thayron\CjDropshipping\Tests\Unit\Resources;

use Thayron\CjDropshipping\Criteria\MyProductSearch;
use Thayron\CjDropshipping\Criteria\ProductSearch;
use Thayron\CjDropshipping\Data\ProductInventory;
use Thayron\CjDropshipping\Data\ProductSummary;
use Thayron\CjDropshipping\Exceptions\NotFoundException;
use Thayron\CjDropshipping\Resources\ProductResource;
use Thayron\CjDropshipping\Tests\TestCase;

final class ProductResourceTest extends TestCase
{
    private ProductResource $products;

    protected function setUp(): void
    {
        parent::setUp();

        $this->storeValidToken();
        $this->products = new ProductResource($this->connector());
    }

    public function test_lists_categories(): void
    {
        $this->http->queueFixture('categories');

        $categories = $this->products->categories();

        $this->assertCount(4, $categories);
        $this->assertRequest('GET', 'product/getCategory');
    }

    public function test_searches_products(): void
    {
        $this->http->queueFixture('product-list-v2');

        $page = $this->products->search(ProductSearch::make()->keyword('hoodie')->perPage(2));

        $this->assertCount(2, $page->items);
        $this->assertContainsOnlyInstancesOf(ProductSummary::class, $page->items);
        $this->assertSame('CJNSSYWY01847', $page->items[0]->sku);
        $this->assertSame(3, $page->total);
        $this->assertTrue($page->hasMorePages());
        $this->assertRequest('GET', 'product/listV2', ['keyWord' => 'hoodie', 'page' => '1', 'size' => '2']);
    }

    public function test_search_all_walks_every_page(): void
    {
        $this->http->queueFixture('product-list-v2')->queueSuccess([
            'pageSize' => 2,
            'pageNumber' => 2,
            'totalRecords' => 3,
            'totalPages' => 2,
            'content' => [['productList' => [['id' => 'last-product', 'nameEn' => 'Last', 'sku' => 'CJLAST']]]],
        ]);

        $products = iterator_to_array($this->products->searchAll(ProductSearch::make()->perPage(2)));

        $this->assertCount(3, $products);
        $this->assertSame('last-product', $products[2]->id);
        $this->assertCount(2, $this->http->requests);
        $this->assertSame('2', self::queryOf($this->http->lastRequest())['page']);
    }

    public function test_search_all_stops_on_empty_page(): void
    {
        $this->http->queueSuccess(['pageSize' => 20, 'pageNumber' => 1, 'totalRecords' => 0, 'totalPages' => 5, 'content' => []]);

        $this->assertSame([], iterator_to_array($this->products->searchAll(ProductSearch::make())));
        $this->assertCount(1, $this->http->requests);
    }

    public function test_finds_product_by_id_sku_and_variant_sku(): void
    {
        $this->http->queueFixture('product-detail')->queueFixture('product-detail')->queueFixture('product-detail');

        $this->assertSame('000B9312-456A-4D31-94BD-B083E2A198E8', $this->products->find('000B9312-456A-4D31-94BD-B083E2A198E8')->id);
        $this->assertSame(['pid' => '000B9312-456A-4D31-94BD-B083E2A198E8'], self::queryOf($this->http->requests[0]));

        $this->products->findBySku('CJJJJTJT05843');
        $this->assertSame(['productSku' => 'CJJJJTJT05843'], self::queryOf($this->http->requests[1]));

        $this->products->findByVariantSku('CJJJJTJT05843-Black');
        $this->assertRequest('GET', 'product/query', ['variantSku' => 'CJJJJTJT05843-Black']);
    }

    public function test_find_throws_not_found(): void
    {
        $this->http->queueError(1602001, 'Product not found');

        $this->expectException(NotFoundException::class);

        $this->products->find('missing');
    }

    public function test_lists_variants_of_a_product(): void
    {
        $variant = self::fixtureData('variant-by-vid');
        $this->http->queueSuccess([$variant])->queueSuccess([$variant]);

        $this->assertSame('1371342252697325568', $this->products->variants('p-1', 'US')[0]->id);
        $this->assertSame(['pid' => 'p-1', 'countryCode' => 'US'], self::queryOf($this->http->requests[0]));

        $this->products->variants('p-1');
        $this->assertRequest('GET', 'product/variant/query', ['pid' => 'p-1']);
    }

    public function test_finds_variant_with_inventory(): void
    {
        $this->http->queueFixture('variant-by-vid')->queueFixture('variant-by-vid');

        $variant = $this->products->variant('1371342252697325568');

        $this->assertCount(1, $variant->inventories);
        $this->assertSame(['vid' => '1371342252697325568', 'features' => 'enable_inventory'], self::queryOf($this->http->requests[0]));

        $this->products->variant('1371342252697325568', withInventory: false);
        $this->assertRequest('GET', 'product/variant/queryByVid', ['vid' => '1371342252697325568']);
    }

    public function test_reads_inventory_by_variant(): void
    {
        $this->http->queueFixture('stock-by-vid');

        $inventories = $this->products->inventoryByVariant('7874B45D-E971-4DC8-8F59-40530B0F6B77');

        $this->assertSame(10877, $inventories[0]->total);
        $this->assertRequest('GET', 'product/stock/queryByVid', ['vid' => '7874B45D-E971-4DC8-8F59-40530B0F6B77']);
    }

    public function test_reads_inventory_by_sku(): void
    {
        $this->http->queueFixture('stock-by-sku');

        $this->assertCount(2, $this->products->inventoryBySku('CJDS2012593'));
        $this->assertRequest('GET', 'product/stock/queryBySku', ['sku' => 'CJDS2012593']);
    }

    public function test_reads_inventory_by_product(): void
    {
        $this->http->queueFixture('stock-by-pid');

        $inventory = $this->products->inventoryByProduct('1444929719182168064');

        $this->assertInstanceOf(ProductInventory::class, $inventory);
        $this->assertArrayHasKey('1796078021431009280', $inventory->variants);
        $this->assertRequest('GET', 'product/stock/getInventoryByPid', ['pid' => '1444929719182168064']);
    }

    public function test_empty_inventory_data_returns_empty_list(): void
    {
        $this->http->queueSuccess(null);

        $this->assertSame([], $this->products->inventoryBySku('CJ-NO-STOCK'));
    }

    public function test_lists_warehouses(): void
    {
        $this->http->queueFixture('warehouses');

        $this->assertSame('China Warehouse', $this->products->warehouses()[0]->name);
        $this->assertRequest('GET', 'product/globalWarehouseList');
    }

    public function test_lists_my_products(): void
    {
        $this->http->queueFixture('my-products');

        $page = $this->products->myProducts(MyProductSearch::make()->keyword('CJWJWJJM00719'));

        $this->assertSame('01118E21-A8B9-45CE-A16C-75232FB8A14A', $page->items[0]->productId);
        $this->assertFalse($page->hasMorePages());
        $this->assertRequest('GET', 'product/myProduct/query', ['keyword' => 'CJWJWJJM00719', 'pageNum' => '1', 'pageSize' => '20']);
    }

    public function test_adds_product_to_my_products(): void
    {
        $this->http->queueSuccess(true);

        $this->assertTrue($this->products->addToMyProducts('1658748072937136128'));

        $this->assertRequest('POST', 'product/addToMyProduct');
        $this->assertSame(['productId' => '1658748072937136128'], self::jsonBodyOf($this->http->lastRequest()));
    }

    /**
     * @param  array<string, string>  $query
     */
    private function assertRequest(string $method, string $path, array $query = []): void
    {
        $request = $this->http->lastRequest();

        $this->assertSame($method, $request->getMethod());
        $this->assertSame('/api2.0/v1/'.$path, $request->getUri()->getPath());
        $this->assertSame($query, self::queryOf($request));
    }
}
```

- [ ] **Step 2: Rodar e ver falhar**

Run: `vendor/bin/phpunit tests/Unit/Resources/ProductResourceTest.php`
Expected: FAIL — `Class "Thayron\CjDropshipping\Resources\ProductResource" not found`.

- [ ] **Step 3: Implementar `src/Resources/ProductResource.php`**

```php
<?php

declare(strict_types=1);

namespace Thayron\CjDropshipping\Resources;

use Generator;
use Thayron\CjDropshipping\Criteria\MyProductSearch;
use Thayron\CjDropshipping\Criteria\ProductSearch;
use Thayron\CjDropshipping\Data\Category;
use Thayron\CjDropshipping\Data\Inventory;
use Thayron\CjDropshipping\Data\MyProduct;
use Thayron\CjDropshipping\Data\Paginated;
use Thayron\CjDropshipping\Data\Product;
use Thayron\CjDropshipping\Data\ProductInventory;
use Thayron\CjDropshipping\Data\ProductSummary;
use Thayron\CjDropshipping\Data\Variant;
use Thayron\CjDropshipping\Data\Warehouse;
use Thayron\CjDropshipping\Http\Connector;
use Thayron\CjDropshipping\Support\Arr;

final class ProductResource
{
    public function __construct(private readonly Connector $connector)
    {
    }

    /**
     * @return list<Category>
     */
    public function categories(): array
    {
        return Category::flattenTree(self::listOf($this->connector->get('product/getCategory')));
    }

    /**
     * @return Paginated<ProductSummary>
     */
    public function search(ProductSearch $criteria): Paginated
    {
        $data = Arr::ensureArray($this->connector->get('product/listV2', $criteria->toQuery()), 'product search');
        $items = [];

        foreach (Arr::records($data, 'content') as $group) {
            foreach (Arr::records($group, 'productList') as $record) {
                $items[] = ProductSummary::fromArray($record);
            }
        }

        return Paginated::fromPage($data, $items);
    }

    /**
     * Iterate every result page (CJ caps listV2 at page 1000).
     *
     * @return Generator<int, ProductSummary>
     */
    public function searchAll(ProductSearch $criteria): Generator
    {
        while (true) {
            $page = $this->search($criteria);

            foreach ($page->items as $item) {
                yield $item;
            }

            if ($page->items === [] || ! $page->hasMorePages() || $criteria->page >= ProductSearch::MAX_PAGE) {
                return;
            }

            $criteria = $criteria->page($criteria->page + 1);
        }
    }

    public function find(string $productId): Product
    {
        return $this->findBy(['pid' => $productId]);
    }

    public function findBySku(string $productSku): Product
    {
        return $this->findBy(['productSku' => $productSku]);
    }

    public function findByVariantSku(string $variantSku): Product
    {
        return $this->findBy(['variantSku' => $variantSku]);
    }

    /**
     * @return list<Variant>
     */
    public function variants(string $productId, ?string $countryCode = null): array
    {
        return Variant::collect(self::listOf($this->connector->get('product/variant/query', [
            'pid' => $productId,
            'countryCode' => $countryCode,
        ])));
    }

    public function variant(string $variantId, bool $withInventory = true): Variant
    {
        $data = $this->connector->get('product/variant/queryByVid', [
            'vid' => $variantId,
            'features' => $withInventory ? 'enable_inventory' : null,
        ]);

        return Variant::fromArray(Arr::ensureArray($data, 'variant'));
    }

    /**
     * @return list<Inventory>
     */
    public function inventoryByVariant(string $variantId): array
    {
        return Inventory::collect(self::listOf($this->connector->get('product/stock/queryByVid', ['vid' => $variantId])));
    }

    /**
     * @param  string  $sku  Variant SKU or product SPU.
     * @return list<Inventory>
     */
    public function inventoryBySku(string $sku): array
    {
        return Inventory::collect(self::listOf($this->connector->get('product/stock/queryBySku', ['sku' => $sku])));
    }

    public function inventoryByProduct(string $productId): ProductInventory
    {
        return ProductInventory::fromArray(self::listOf($this->connector->get('product/stock/getInventoryByPid', ['pid' => $productId])));
    }

    /**
     * @return list<Warehouse>
     */
    public function warehouses(): array
    {
        $records = array_filter(self::listOf($this->connector->get('product/globalWarehouseList')), is_array(...));

        return array_values(array_map(Warehouse::fromArray(...), $records));
    }

    /**
     * @return Paginated<MyProduct>
     */
    public function myProducts(MyProductSearch $criteria): Paginated
    {
        $data = Arr::ensureArray($this->connector->get('product/myProduct/query', $criteria->toQuery()), 'my products');

        return Paginated::fromPage($data, array_map(MyProduct::fromArray(...), Arr::records($data, 'content')));
    }

    public function addToMyProducts(string $productId): bool
    {
        return $this->connector->post('product/addToMyProduct', ['productId' => $productId]) === true;
    }

    /**
     * @param  array<string, string>  $query
     */
    private function findBy(array $query): Product
    {
        return Product::fromArray(Arr::ensureArray($this->connector->get('product/query', $query), 'product'));
    }

    /**
     * CJ returns `data: null` for empty collections.
     *
     * @return array<array-key, mixed>
     */
    private static function listOf(mixed $data): array
    {
        return is_array($data) ? $data : [];
    }
}
```

- [ ] **Step 4: Rodar e ver passar**

Run: `vendor/bin/phpunit tests/Unit/Resources/ProductResourceTest.php`
Expected: `OK (15 tests, ...)`.

- [ ] **Step 5: Commit**

```bash
git add src/Resources/ProductResource.php tests/Unit/Resources/ProductResourceTest.php
git commit -m "feat: add product resource for catalog, variants and inventory" -m "Co-Authored-By: Claude Opus 5 (1M context) <noreply@anthropic.com>
Claude-Session: https://claude.ai/code/session_01PM2YNtdYm3owoDmHrMKCZw"
```

---

### Task 10: Recebimento de webhooks (SignatureVerifier, WebhookType, WebhookEvent)

**Files:**
- Create: `src/Webhooks/SignatureVerifier.php`, `src/Webhooks/WebhookType.php`, `src/Webhooks/WebhookEvent.php`
- Test: `tests/Unit/Webhooks/WebhookEventTest.php`

**Interfaces:**
- Consumes: `InvalidSignatureException`, `ValidationException` (Task 2); `Support\Arr` (Task 6).
- Produces: `SignatureVerifier::sign(string $rawBody, string $openId): string` (Base64 de HMAC-SHA256 binário) e `verify(string $rawBody, ?string $signature, string $openId): bool`.
- Produces: `enum WebhookType: string { Product = 'PRODUCT'; Variant = 'VARIANT'; Stock = 'STOCK'; Order = 'ORDER'; OrderSplit = 'ORDERSPLIT'; SourcingCreate = 'SOURCINGCREATE'; Logistic = 'LOGISTIC'; Makeup = 'MAKEUP'; PrivateOrder = 'PRIVATE_ORDER' }`.
- Produces: `WebhookEvent` com `string $messageId`, `WebhookType $type`, `string $messageType` e `array $params`, mais `static fromRequest(string $rawBody, ?string $signature, string $openId): self`, `static fromPayload(string $rawBody): self` (sem verificação) e `raw(): array`.

- [ ] **Step 1: Escrever o teste que falha**

`tests/Unit/Webhooks/WebhookEventTest.php`:
```php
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
        $this->assertSame(self::SIGNATURE, (new SignatureVerifier())->sign(self::BODY, self::OPEN_ID));
    }

    public function test_verifies_signatures(): void
    {
        $verifier = new SignatureVerifier();

        $this->assertTrue($verifier->verify(self::BODY, self::SIGNATURE, self::OPEN_ID));
        $this->assertFalse($verifier->verify(self::BODY, 'invalid', self::OPEN_ID));
        $this->assertFalse($verifier->verify(self::BODY, self::SIGNATURE, 'another-open-id'));
        $this->assertFalse($verifier->verify(self::BODY, null, self::OPEN_ID));
        $this->assertFalse($verifier->verify(self::BODY, '', self::OPEN_ID));
    }

    public function test_re_serialized_body_does_not_verify(): void
    {
        $reSerialized = json_encode(json_decode(self::BODY, true), JSON_PRETTY_PRINT);

        $this->assertFalse((new SignatureVerifier())->verify((string) $reSerialized, self::SIGNATURE, self::OPEN_ID));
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

    public function test_rejects_unknown_type(): void
    {
        $this->expectException(ValidationException::class);
        $this->expectExceptionMessage('Unknown CJdropshipping webhook type [INVOICE].');

        WebhookEvent::fromPayload('{"messageId":"m-3","type":"INVOICE","messageType":"INSERT","params":{}}');
    }

    public function test_rejects_invalid_json(): void
    {
        $this->expectException(ValidationException::class);

        WebhookEvent::fromPayload('not-json');
    }

    public function test_rejects_payload_without_message_id(): void
    {
        $this->expectException(ValidationException::class);

        WebhookEvent::fromPayload('{"type":"PRODUCT","messageType":"UPDATE","params":{}}');
    }
}
```

- [ ] **Step 2: Rodar e ver falhar**

Run: `vendor/bin/phpunit tests/Unit/Webhooks/WebhookEventTest.php`
Expected: FAIL — `Class "Thayron\CjDropshipping\Webhooks\SignatureVerifier" not found`.

- [ ] **Step 3: Implementar `src/Webhooks/SignatureVerifier.php` e `WebhookType.php`**

```php
<?php

declare(strict_types=1);

namespace Thayron\CjDropshipping\Webhooks;

/**
 * CJ signs webhook bodies with Base64(HMAC-SHA256(secret: openId, message: raw body)).
 */
final class SignatureVerifier
{
    public function sign(string $rawBody, string $openId): string
    {
        return base64_encode(hash_hmac('sha256', $rawBody, $openId, true));
    }

    /**
     * Always pass the raw request body; re-encoded JSON will not match.
     */
    public function verify(string $rawBody, ?string $signature, string $openId): bool
    {
        if ($signature === null || $signature === '') {
            return false;
        }

        return hash_equals($this->sign($rawBody, $openId), $signature);
    }
}
```

```php
<?php

declare(strict_types=1);

namespace Thayron\CjDropshipping\Webhooks;

enum WebhookType: string
{
    case Product = 'PRODUCT';
    case Variant = 'VARIANT';
    case Stock = 'STOCK';
    case Order = 'ORDER';
    case OrderSplit = 'ORDERSPLIT';
    case SourcingCreate = 'SOURCINGCREATE';
    case Logistic = 'LOGISTIC';
    case Makeup = 'MAKEUP';
    case PrivateOrder = 'PRIVATE_ORDER';
}
```

- [ ] **Step 4: Implementar `src/Webhooks/WebhookEvent.php`**

```php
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
```

- [ ] **Step 5: Rodar e ver passar**

Run: `vendor/bin/phpunit tests/Unit/Webhooks/WebhookEventTest.php`
Expected: `OK (10 tests, ...)`.

- [ ] **Step 6: Commit**

```bash
git add src/Webhooks tests/Unit/Webhooks
git commit -m "feat: add webhook signature verification and event parsing" -m "Co-Authored-By: Claude Opus 5 (1M context) <noreply@anthropic.com>
Claude-Session: https://claude.ai/code/session_01PM2YNtdYm3owoDmHrMKCZw"
```

---

### Task 11: WebhookResource (configuração e assinatura de produtos)

**Files:**
- Create: `src/Enums/WebhookTopic.php`, `src/Criteria/WebhookSettings.php`
- Create: `src/Data/SubscribedProduct.php`, `src/Data/ProductSubscriptionResult.php`
- Create: `src/Resources/WebhookResource.php`
- Create: `tests/Fixtures/subscribed-products.json`
- Test: `tests/Unit/Resources/WebhookResourceTest.php`

**Interfaces:**
- Consumes: `Connector` (Task 5); `Arr`, `Paginated` (Task 6); `TestCase::connector()/storeValidToken()` (Task 5).
- Produces: `enum WebhookTopic: string { Product = 'product'; Stock = 'stock'; Order = 'order'; Logistics = 'logistics' }`.
- Produces: `WebhookSettings` (imutável) com `static make()`, `product(string $url)`, `stock(string $url)`, `order(string $url)`, `logistics(string $url)`, `enable(WebhookTopic $topic, string $url)`, `cancel(WebhookTopic $topic)` e `toPayload(): array<string, array{type: string, callbackUrls: list<string>}>`. Lança `InvalidArgumentException` para URL que não seja HTTPS ou que aponte para localhost, 127.0.0.1 ou ::1.
- Produces: `SubscribedProduct` com `string $productId`, `?string $sku`, `?string $name`, `?string $image`, `?bool $subscribed`, `?string $reason` e `?string $createdAt`, mais `fromArray()` e `raw()`.
- Produces: `ProductSubscriptionResult(list<string> $successProductIds = [], list<string> $failedProductIds = [], ?bool $subscribeAll = null)` com `static fromArray(array $data)` e `merge(self $other): self`.
- Produces: `WebhookResource::__construct(Connector $connector)` com os métodos:
  - `configure(WebhookSettings $settings): bool`
  - `subscribeProducts(array $productIds): ProductSubscriptionResult`
  - `subscribeAll(bool $enabled = true): ProductSubscriptionResult`
  - `unsubscribeProducts(array $productIds): bool`
  - `subscribedProducts(string $shopId, int $page = 1, int $perPage = 20): Paginated<SubscribedProduct>`

- [ ] **Step 1: Criar a fixture**

`tests/Fixtures/subscribed-products.json`:
```json
{
    "code": 200,
    "result": true,
    "message": "Success",
    "data": {
        "pageSize": 20,
        "pageNumber": 1,
        "totalRecords": 1,
        "totalPages": 1,
        "content": [
            {
                "productId": "1952652478987366401",
                "sku": "CJJJJTJT00784",
                "productName": "Wireless Bluetooth Headphone",
                "productImage": "https://cdn.cjdropshipping.com/xxx.jpg",
                "status": true,
                "reason": null,
                "createAt": "2026-04-01 10:30:00"
            }
        ]
    },
    "requestId": "97367e0f-cf3a-4c9b-acea-a36fb56f81b8",
    "success": true
}
```

- [ ] **Step 2: Escrever o teste que falha**

`tests/Unit/Resources/WebhookResourceTest.php`:
```php
<?php

declare(strict_types=1);

namespace Thayron\CjDropshipping\Tests\Unit\Resources;

use InvalidArgumentException;
use PHPUnit\Framework\Attributes\DataProvider;
use Thayron\CjDropshipping\Criteria\WebhookSettings;
use Thayron\CjDropshipping\Enums\WebhookTopic;
use Thayron\CjDropshipping\Resources\WebhookResource;
use Thayron\CjDropshipping\Tests\TestCase;

final class WebhookResourceTest extends TestCase
{
    private WebhookResource $webhooks;

    protected function setUp(): void
    {
        parent::setUp();

        $this->storeValidToken();
        $this->webhooks = new WebhookResource($this->connector());
    }

    public function test_configures_topics_and_cancels_the_rest(): void
    {
        $this->http->queueSuccess(true);

        $settings = WebhookSettings::make()
            ->product('https://shop.example.com/cj/webhook')
            ->stock('https://shop.example.com/cj/webhook')
            ->order('https://shop.example.com/cj/orders')
            ->cancel(WebhookTopic::Order);

        $this->assertTrue($this->webhooks->configure($settings));

        $request = $this->http->lastRequest();
        $this->assertSame('POST', $request->getMethod());
        $this->assertSame('/api2.0/v1/webhook/set', $request->getUri()->getPath());
        $this->assertSame([
            'product' => ['type' => 'ENABLE', 'callbackUrls' => ['https://shop.example.com/cj/webhook']],
            'stock' => ['type' => 'ENABLE', 'callbackUrls' => ['https://shop.example.com/cj/webhook']],
            'order' => ['type' => 'CANCEL', 'callbackUrls' => []],
            'logistics' => ['type' => 'CANCEL', 'callbackUrls' => []],
        ], self::jsonBodyOf($request));
    }

    /**
     * @return array<string, array{string}>
     */
    public static function invalidCallbackUrls(): array
    {
        return [
            'http' => ['http://shop.example.com/cj/webhook'],
            'localhost' => ['https://localhost/cj/webhook'],
            'loopback' => ['https://127.0.0.1/cj/webhook'],
            'not a url' => ['cj-webhook'],
        ];
    }

    #[DataProvider('invalidCallbackUrls')]
    public function test_rejects_non_public_https_callback_urls(string $url): void
    {
        $this->expectException(InvalidArgumentException::class);

        WebhookSettings::make()->product($url);
    }

    public function test_subscribes_products_in_batches_of_100(): void
    {
        $productIds = array_map(fn (int $number): string => "p-{$number}", range(1, 250));
        $productIds[] = 'p-1';

        $this->http
            ->queueSuccess(['successProductIds' => ['p-1'], 'failProductIds' => [], 'subscribeAll' => false])
            ->queueSuccess(['successProductIds' => ['p-101'], 'failProductIds' => ['p-150'], 'subscribeAll' => false])
            ->queueSuccess(['successProductIds' => ['p-201'], 'failProductIds' => [], 'subscribeAll' => false]);

        $result = $this->webhooks->subscribeProducts($productIds);

        $this->assertSame(['p-1', 'p-101', 'p-201'], $result->successProductIds);
        $this->assertSame(['p-150'], $result->failedProductIds);
        $this->assertFalse($result->subscribeAll);
        $this->assertCount(3, $this->http->requests);
        $this->assertCount(100, self::jsonBodyOf($this->http->requests[0])['productIds']);
        $this->assertCount(50, self::jsonBodyOf($this->http->requests[2])['productIds']);
        $this->assertSame('/api2.0/v1/webhook/product/subscribe', $this->http->lastRequest()->getUri()->getPath());
    }

    public function test_subscribing_no_products_sends_nothing(): void
    {
        $result = $this->webhooks->subscribeProducts([]);

        $this->assertSame([], $result->successProductIds);
        $this->assertSame([], $this->http->requests);
    }

    public function test_toggles_subscribe_all(): void
    {
        $this->http->queueSuccess(['successProductIds' => [], 'failProductIds' => [], 'subscribeAll' => true]);

        $this->assertTrue($this->webhooks->subscribeAll()->subscribeAll);
        $this->assertSame(['subscribeAll' => true], self::jsonBodyOf($this->http->lastRequest()));
    }

    public function test_unsubscribes_products_in_batches(): void
    {
        $productIds = array_map(fn (int $number): string => "p-{$number}", range(1, 150));
        $this->http->queueSuccess(true)->queueSuccess(true);

        $this->assertTrue($this->webhooks->unsubscribeProducts($productIds));

        $this->assertCount(2, $this->http->requests);
        $this->assertSame('/api2.0/v1/webhook/product/unsubscribe', $this->http->lastRequest()->getUri()->getPath());
        $this->assertCount(50, self::jsonBodyOf($this->http->lastRequest())['productIds']);
    }

    public function test_unsubscribe_reports_failure_of_any_batch(): void
    {
        $productIds = array_map(fn (int $number): string => "p-{$number}", range(1, 150));
        $this->http->queueSuccess(false)->queueSuccess(true);

        $this->assertFalse($this->webhooks->unsubscribeProducts($productIds));
        $this->assertCount(2, $this->http->requests);
    }

    public function test_lists_subscribed_products(): void
    {
        $this->http->queueFixture('subscribed-products');

        $page = $this->webhooks->subscribedProducts('123456');

        $this->assertSame('1952652478987366401', $page->items[0]->productId);
        $this->assertSame('Wireless Bluetooth Headphone', $page->items[0]->name);
        $this->assertTrue($page->items[0]->subscribed);
        $this->assertSame('/api2.0/v1/webhook/product/subscribe/list', $this->http->lastRequest()->getUri()->getPath());
        $this->assertSame(['shopId' => '123456', 'pageNum' => '1', 'pageSize' => '20'], self::queryOf($this->http->lastRequest()));
    }

    public function test_subscribed_products_rejects_page_size_above_limit(): void
    {
        $this->expectException(InvalidArgumentException::class);

        $this->webhooks->subscribedProducts('123456', perPage: 201);
    }
}
```

- [ ] **Step 3: Rodar e ver falhar**

Run: `vendor/bin/phpunit tests/Unit/Resources/WebhookResourceTest.php`
Expected: FAIL — `Class "Thayron\CjDropshipping\Criteria\WebhookSettings" not found`.

- [ ] **Step 4: Implementar `WebhookTopic` e `WebhookSettings`**

`src/Enums/WebhookTopic.php`:
```php
<?php

declare(strict_types=1);

namespace Thayron\CjDropshipping\Enums;

/**
 * Topics required by webhook/set (the API rejects payloads missing any of them).
 */
enum WebhookTopic: string
{
    case Product = 'product';
    case Stock = 'stock';
    case Order = 'order';
    case Logistics = 'logistics';
}
```

`src/Criteria/WebhookSettings.php`:
```php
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
```

- [ ] **Step 5: Implementar os DTOs de assinatura**

`src/Data/SubscribedProduct.php`:
```php
<?php

declare(strict_types=1);

namespace Thayron\CjDropshipping\Data;

use Thayron\CjDropshipping\Support\Arr;

final readonly class SubscribedProduct
{
    /**
     * @param  array<array-key, mixed>  $raw
     */
    public function __construct(
        public string $productId,
        public ?string $sku,
        public ?string $name,
        public ?string $image,
        public ?bool $subscribed,
        public ?string $reason,
        public ?string $createdAt,
        private array $raw = [],
    ) {
    }

    /**
     * @param  array<array-key, mixed>  $data
     */
    public static function fromArray(array $data): self
    {
        return new self(
            Arr::requiredString($data, 'productId'),
            Arr::string($data, 'sku'),
            Arr::string($data, 'productName'),
            Arr::string($data, 'productImage'),
            Arr::bool($data, 'status'),
            Arr::string($data, 'reason'),
            Arr::string($data, 'createAt'),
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
```

`src/Data/ProductSubscriptionResult.php`:
```php
<?php

declare(strict_types=1);

namespace Thayron\CjDropshipping\Data;

use Thayron\CjDropshipping\Support\Arr;

final readonly class ProductSubscriptionResult
{
    /**
     * @param  list<string>  $successProductIds
     * @param  list<string>  $failedProductIds
     */
    public function __construct(
        public array $successProductIds = [],
        public array $failedProductIds = [],
        public ?bool $subscribeAll = null,
    ) {
    }

    /**
     * @param  array<array-key, mixed>  $data
     */
    public static function fromArray(array $data): self
    {
        return new self(
            Arr::strings($data, 'successProductIds'),
            Arr::strings($data, 'failProductIds'),
            Arr::bool($data, 'subscribeAll'),
        );
    }

    public function merge(self $other): self
    {
        return new self(
            [...$this->successProductIds, ...$other->successProductIds],
            [...$this->failedProductIds, ...$other->failedProductIds],
            $other->subscribeAll ?? $this->subscribeAll,
        );
    }
}
```

- [ ] **Step 6: Implementar `src/Resources/WebhookResource.php`**

```php
<?php

declare(strict_types=1);

namespace Thayron\CjDropshipping\Resources;

use InvalidArgumentException;
use Thayron\CjDropshipping\Criteria\WebhookSettings;
use Thayron\CjDropshipping\Data\Paginated;
use Thayron\CjDropshipping\Data\ProductSubscriptionResult;
use Thayron\CjDropshipping\Data\SubscribedProduct;
use Thayron\CjDropshipping\Http\Connector;
use Thayron\CjDropshipping\Support\Arr;

final class WebhookResource
{
    private const BATCH_SIZE = 100;

    private const MAX_SUBSCRIBED_PER_PAGE = 200;

    public function __construct(private readonly Connector $connector)
    {
    }

    public function configure(WebhookSettings $settings): bool
    {
        return $this->connector->post('webhook/set', $settings->toPayload()) === true;
    }

    /**
     * @param  array<array-key, string>  $productIds
     */
    public function subscribeProducts(array $productIds): ProductSubscriptionResult
    {
        $result = new ProductSubscriptionResult();

        foreach ($this->batches($productIds) as $batch) {
            $data = $this->connector->post('webhook/product/subscribe', ['productIds' => $batch]);
            $result = $result->merge(ProductSubscriptionResult::fromArray(Arr::ensureArray($data, 'product subscription')));
        }

        return $result;
    }

    public function subscribeAll(bool $enabled = true): ProductSubscriptionResult
    {
        $data = $this->connector->post('webhook/product/subscribe', ['subscribeAll' => $enabled]);

        return ProductSubscriptionResult::fromArray(Arr::ensureArray($data, 'product subscription'));
    }

    /**
     * @param  array<array-key, string>  $productIds
     */
    public function unsubscribeProducts(array $productIds): bool
    {
        $succeeded = true;

        foreach ($this->batches($productIds) as $batch) {
            $succeeded = $this->connector->post('webhook/product/unsubscribe', ['productIds' => $batch]) === true && $succeeded;
        }

        return $succeeded;
    }

    /**
     * @return Paginated<SubscribedProduct>
     */
    public function subscribedProducts(string $shopId, int $page = 1, int $perPage = 20): Paginated
    {
        if ($page < 1 || $perPage < 1 || $perPage > self::MAX_SUBSCRIBED_PER_PAGE) {
            throw new InvalidArgumentException(sprintf('The page must be at least 1 and results per page between 1 and %d.', self::MAX_SUBSCRIBED_PER_PAGE));
        }

        $data = Arr::ensureArray($this->connector->get('webhook/product/subscribe/list', [
            'shopId' => $shopId,
            'pageNum' => $page,
            'pageSize' => $perPage,
        ]), 'subscribed products');

        return Paginated::fromPage($data, array_map(SubscribedProduct::fromArray(...), Arr::records($data, 'content')));
    }

    /**
     * @param  array<array-key, string>  $productIds
     * @return list<list<string>>
     */
    private function batches(array $productIds): array
    {
        return array_chunk(array_values(array_unique($productIds)), self::BATCH_SIZE);
    }
}
```

- [ ] **Step 7: Rodar e ver passar**

Run: `vendor/bin/phpunit tests/Unit/Resources/WebhookResourceTest.php`
Expected: `OK (12 tests, ...)`.

- [ ] **Step 8: Commit**

```bash
git add src/Enums/WebhookTopic.php src/Criteria/WebhookSettings.php src/Data/SubscribedProduct.php src/Data/ProductSubscriptionResult.php src/Resources/WebhookResource.php tests/Fixtures/subscribed-products.json tests/Unit/Resources/WebhookResourceTest.php
git commit -m "feat: add webhook resource for topic settings and product subscriptions" -m "Co-Authored-By: Claude Opus 5 (1M context) <noreply@anthropic.com>
Claude-Session: https://claude.ai/code/session_01PM2YNtdYm3owoDmHrMKCZw"
```

---

### Task 12: CjClient (fachada pública)

**Files:**
- Create: `src/CjClient.php`
- Modify: `tests/TestCase.php` (adicionar `client()`)
- Test: `tests/Unit/CjClientTest.php`

**Interfaces:**
- Consumes: `Config` (Task 1); `Transport`, `NativeSleeper`, `Sleeper` (Task 3); `TokenStore`, `InMemoryTokenStore`, `SystemClock` (Task 4); `TokenManager`, `Connector` (Task 5); `ProductResource` (Task 9); `WebhookResource` (Task 11).
- Produces: `CjClient::create(Config $config, ?TokenStore $tokenStore = null, ?ClientInterface $httpClient = null, ?RequestFactoryInterface $requestFactory = null, ?StreamFactoryInterface $streamFactory = null, ?Sleeper $sleeper = null, ?ClockInterface $clock = null): CjClient`
- Produces: `products(): ProductResource`, `webhooks(): WebhookResource` (ambos memoizados), `request(string $method, string $path, array $query = [], ?array $body = null): mixed`, `openId(): string` e `logout(): bool`.
- Produces (TestCase): `client(): CjClient`, construído com `$http`, `$tokenStore`, `$sleeper` e `$clock`.

- [ ] **Step 1: Adicionar `client()` ao `tests/TestCase.php`**

Import novo: `use Thayron\CjDropshipping\CjClient;`.

```php
    protected function client(): CjClient
    {
        $factory = new HttpFactory();

        return CjClient::create($this->config(), $this->tokenStore, $this->http, $factory, $factory, $this->sleeper, $this->clock);
    }
```

- [ ] **Step 2: Escrever o teste que falha**

`tests/Unit/CjClientTest.php`:
```php
<?php

declare(strict_types=1);

namespace Thayron\CjDropshipping\Tests\Unit;

use Thayron\CjDropshipping\Auth\TokenManager;
use Thayron\CjDropshipping\CjClient;
use Thayron\CjDropshipping\Config;
use Thayron\CjDropshipping\Criteria\ProductSearch;
use Thayron\CjDropshipping\Resources\ProductResource;
use Thayron\CjDropshipping\Resources\WebhookResource;
use Thayron\CjDropshipping\Tests\TestCase;

final class CjClientTest extends TestCase
{
    public function test_exposes_memoized_resources(): void
    {
        $client = $this->client();

        $this->assertInstanceOf(ProductResource::class, $client->products());
        $this->assertSame($client->products(), $client->products());
        $this->assertInstanceOf(WebhookResource::class, $client->webhooks());
        $this->assertSame($client->webhooks(), $client->webhooks());
    }

    public function test_searches_products_obtaining_a_token_first(): void
    {
        $this->http->queueFixture('token')->queueFixture('product-list-v2');

        $page = $this->client()->products()->search(ProductSearch::make());

        $this->assertCount(2, $page->items);
        $this->assertCount(2, $this->http->requests);
        $this->assertSame('/api2.0/v1/authentication/getAccessToken', $this->http->requests[0]->getUri()->getPath());
        $this->assertSame('fixture-access-token', $this->http->requests[1]->getHeaderLine('CJ-Access-Token'));
    }

    public function test_request_calls_any_endpoint(): void
    {
        $this->storeValidToken();
        $this->http->queueSuccess(['content' => []]);

        $data = $this->client()->request('POST', 'product/cjPackaging/query', body: ['page' => 1, 'size' => 10]);

        $this->assertSame(['content' => []], $data);
        $request = $this->http->lastRequest();
        $this->assertSame('/api2.0/v1/product/cjPackaging/query', $request->getUri()->getPath());
        $this->assertSame(['page' => 1, 'size' => 10], self::jsonBodyOf($request));
        $this->assertSame('stored-access-token', $request->getHeaderLine('CJ-Access-Token'));
    }

    public function test_returns_open_id(): void
    {
        $this->http->queueFixture('token');

        $this->assertSame('123456789', $this->client()->openId());
    }

    public function test_logs_out(): void
    {
        $this->storeValidToken();
        $this->http->queueSuccess(true);

        $this->assertTrue($this->client()->logout());
        $this->assertNull($this->tokenStore->get(TokenManager::storeKeyFor(self::API_KEY)));
    }

    public function test_create_discovers_http_client_without_sending_requests(): void
    {
        $this->assertInstanceOf(CjClient::class, CjClient::create(new Config('real-looking-key')));
    }
}
```

- [ ] **Step 3: Rodar e ver falhar**

Run: `vendor/bin/phpunit tests/Unit/CjClientTest.php`
Expected: FAIL — `Class "Thayron\CjDropshipping\CjClient" not found`.

- [ ] **Step 4: Implementar `src/CjClient.php`**

```php
<?php

declare(strict_types=1);

namespace Thayron\CjDropshipping;

use GuzzleHttp\Client as GuzzleClient;
use Http\Discovery\Psr17FactoryDiscovery;
use Http\Discovery\Psr18ClientDiscovery;
use Psr\Clock\ClockInterface;
use Psr\Http\Client\ClientInterface;
use Psr\Http\Message\RequestFactoryInterface;
use Psr\Http\Message\StreamFactoryInterface;
use Thayron\CjDropshipping\Auth\InMemoryTokenStore;
use Thayron\CjDropshipping\Auth\TokenManager;
use Thayron\CjDropshipping\Auth\TokenStore;
use Thayron\CjDropshipping\Http\Connector;
use Thayron\CjDropshipping\Http\NativeSleeper;
use Thayron\CjDropshipping\Http\Sleeper;
use Thayron\CjDropshipping\Http\Transport;
use Thayron\CjDropshipping\Resources\ProductResource;
use Thayron\CjDropshipping\Resources\WebhookResource;
use Thayron\CjDropshipping\Support\SystemClock;

final class CjClient
{
    private ?ProductResource $products = null;

    private ?WebhookResource $webhooks = null;

    public function __construct(
        private readonly Connector $connector,
        private readonly TokenManager $tokens,
    ) {
    }

    /**
     * Build a client, discovering any PSR-18/PSR-17 implementation that is not given.
     */
    public static function create(
        Config $config,
        ?TokenStore $tokenStore = null,
        ?ClientInterface $httpClient = null,
        ?RequestFactoryInterface $requestFactory = null,
        ?StreamFactoryInterface $streamFactory = null,
        ?Sleeper $sleeper = null,
        ?ClockInterface $clock = null,
    ): self {
        $transport = new Transport(
            $config,
            $httpClient ?? self::discoverHttpClient($config),
            $requestFactory ?? Psr17FactoryDiscovery::findRequestFactory(),
            $streamFactory ?? Psr17FactoryDiscovery::findStreamFactory(),
            $sleeper ?? new NativeSleeper(),
        );

        $tokens = new TokenManager($config, $transport, $tokenStore ?? new InMemoryTokenStore(), $clock ?? new SystemClock());

        return new self(new Connector($transport, $tokens), $tokens);
    }

    public function products(): ProductResource
    {
        return $this->products ??= new ProductResource($this->connector);
    }

    public function webhooks(): WebhookResource
    {
        return $this->webhooks ??= new WebhookResource($this->connector);
    }

    /**
     * Call any CJ endpoint not covered by a resource and get its `data`.
     *
     * @param  array<string, mixed>  $query
     * @param  array<string, mixed>|null  $body
     */
    public function request(string $method, string $path, array $query = [], ?array $body = null): mixed
    {
        return $this->connector->request($method, $path, $query, $body);
    }

    /**
     * The openId is the secret CJ uses to sign webhooks.
     */
    public function openId(): string
    {
        return $this->tokens->openId();
    }

    public function logout(): bool
    {
        return $this->tokens->logout();
    }

    private static function discoverHttpClient(Config $config): ClientInterface
    {
        if (class_exists(GuzzleClient::class)) {
            return new GuzzleClient([
                'timeout' => $config->timeout,
                'connect_timeout' => min(10.0, $config->timeout),
            ]);
        }

        return Psr18ClientDiscovery::find();
    }
}
```

- [ ] **Step 5: Rodar e ver passar**

Run: `vendor/bin/phpunit tests/Unit/CjClientTest.php`
Expected: `OK (6 tests, ...)`.

- [ ] **Step 6: Rodar a suíte inteira**

Run: `vendor/bin/phpunit`
Expected: `OK` (todas as tasks anteriores continuam passando).

- [ ] **Step 7: Commit**

```bash
git add src/CjClient.php tests/TestCase.php tests/Unit/CjClientTest.php
git commit -m "feat: add CjClient entry point" -m "Co-Authored-By: Claude Opus 5 (1M context) <noreply@anthropic.com>
Claude-Session: https://claude.ai/code/session_01PM2YNtdYm3owoDmHrMKCZw"
```

---

### Task 13: Bridge Laravel (ServiceProvider, Facade, middleware)

**Files:**
- Create: `config/cjdropshipping.php`
- Create: `src/Laravel/CjDropshippingServiceProvider.php`, `src/Laravel/Facades/CjDropshipping.php`, `src/Laravel/Middleware/VerifyCjWebhookSignature.php`
- Create: `tests/Laravel/LaravelTestCase.php`
- Test: `tests/Laravel/ServiceProviderTest.php`, `tests/Laravel/VerifyCjWebhookSignatureTest.php`

**Interfaces:**
- Consumes: `CjClient::create()` (Task 12); `Config` (Task 1); `Psr16TokenStore` (Task 4); `TokenManager::storeKeyFor()` (Task 5); `WebhookEvent`, `SignatureVerifier` (Task 10); `InvalidSignatureException`, `ValidationException` (Task 2); `Tests\Support\MockHttpClient` e `tests/Fixtures/token.json` (Task 3).
- Produces: config `cjdropshipping.*` com as chaves `api_key`, `base_uri`, `timeout`, `max_retries`, `retry_base_delay_ms` e `cache_store`, publicável pela tag `cjdropshipping-config`.
- Produces: singleton `CjClient` no container. Usa `Psr\Http\Client\ClientInterface` do container quando estiver bound; senão, faz discovery.
- Produces: Facade `Thayron\CjDropshipping\Laravel\Facades\CjDropshipping` (alias `CjDropshipping`).
- Produces: middleware `VerifyCjWebhookSignature`, com `const EVENT_ATTRIBUTE = 'cjWebhookEvent'`. Responde 401 para assinatura inválida ou ausente e 422 para payload inválido. Em caso de sucesso, coloca o `WebhookEvent` em `$request->attributes`.

- [ ] **Step 1: Criar `tests/Laravel/LaravelTestCase.php`**

```php
<?php

declare(strict_types=1);

namespace Thayron\CjDropshipping\Tests\Laravel;

use Orchestra\Testbench\TestCase;
use Psr\Http\Client\ClientInterface;
use Thayron\CjDropshipping\CjClient;
use Thayron\CjDropshipping\Laravel\CjDropshippingServiceProvider;
use Thayron\CjDropshipping\Laravel\Facades\CjDropshipping;
use Thayron\CjDropshipping\Tests\Support\MockHttpClient;

abstract class LaravelTestCase extends TestCase
{
    protected const API_KEY = 'test-api-key';

    protected function getPackageProviders($app): array
    {
        return [CjDropshippingServiceProvider::class];
    }

    protected function getPackageAliases($app): array
    {
        return ['CjDropshipping' => CjDropshipping::class];
    }

    protected function defineEnvironment($app): void
    {
        $app['config']->set('cache.default', 'array');
        $app['config']->set('cjdropshipping.api_key', self::API_KEY);
    }

    /**
     * Route the SDK HTTP calls to a mock client.
     */
    protected function fakeCjHttp(): MockHttpClient
    {
        $http = new MockHttpClient();

        $this->app->instance(ClientInterface::class, $http);
        $this->app->forgetInstance(CjClient::class);

        return $http;
    }
}
```

- [ ] **Step 2: Escrever os testes que falham**

`tests/Laravel/ServiceProviderTest.php`:
```php
<?php

declare(strict_types=1);

namespace Thayron\CjDropshipping\Tests\Laravel;

use Illuminate\Support\Facades\Cache;
use InvalidArgumentException;
use Thayron\CjDropshipping\Auth\TokenManager;
use Thayron\CjDropshipping\CjClient;
use Thayron\CjDropshipping\Config;
use Thayron\CjDropshipping\Laravel\Facades\CjDropshipping;

final class ServiceProviderTest extends LaravelTestCase
{
    public function test_registers_client_as_singleton(): void
    {
        $this->assertInstanceOf(CjClient::class, $this->app->make(CjClient::class));
        $this->assertSame($this->app->make(CjClient::class), $this->app->make(CjClient::class));
    }

    public function test_merges_default_config(): void
    {
        $this->assertSame(Config::DEFAULT_BASE_URI, config('cjdropshipping.base_uri'));
        $this->assertSame(2, config('cjdropshipping.max_retries'));
        $this->assertSame(1000, config('cjdropshipping.retry_base_delay_ms'));
    }

    public function test_facade_resolves_client(): void
    {
        $this->assertSame($this->app->make(CjClient::class), CjDropshipping::getFacadeRoot());
    }

    public function test_stores_token_in_laravel_cache(): void
    {
        $this->fakeCjHttp()->queueFixture('token');

        $this->assertSame('123456789', CjDropshipping::openId());

        $stored = Cache::get(TokenManager::storeKeyFor(self::API_KEY));
        $this->assertIsArray($stored);
        $this->assertSame('fixture-access-token', $stored['accessToken']);
    }

    public function test_missing_api_key_fails_when_client_is_resolved(): void
    {
        config()->set('cjdropshipping.api_key', null);
        $this->app->forgetInstance(CjClient::class);

        $this->expectException(InvalidArgumentException::class);

        $this->app->make(CjClient::class);
    }
}
```

`tests/Laravel/VerifyCjWebhookSignatureTest.php`:
```php
<?php

declare(strict_types=1);

namespace Thayron\CjDropshipping\Tests\Laravel;

use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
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

            return new JsonResponse(['type' => $event->type->value, 'messageId' => $event->messageId]);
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

    public function test_rejects_signed_payload_with_unknown_type(): void
    {
        $body = '{"messageId":"m-9","type":"INVOICE","messageType":"INSERT","params":{}}';

        $this->postWebhook($body, (new SignatureVerifier())->sign($body, '123456789'))->assertStatus(422);
    }

    private function postWebhook(string $body, ?string $signature): \Illuminate\Testing\TestResponse
    {
        $server = ['CONTENT_TYPE' => 'application/json'];

        if ($signature !== null) {
            $server['HTTP_SIGN'] = $signature;
        }

        return $this->call('POST', '/cj/webhook', [], [], [], $server, $body);
    }
}
```

- [ ] **Step 3: Rodar e ver falhar**

Run: `vendor/bin/phpunit tests/Laravel`
Expected: FAIL — `Class "Thayron\CjDropshipping\Laravel\CjDropshippingServiceProvider" not found`.

- [ ] **Step 4: Criar `config/cjdropshipping.php`**

```php
<?php

declare(strict_types=1);

use Thayron\CjDropshipping\Config;

return [

    /*
    | API key from CJdropshipping > Authorization > API.
    */
    'api_key' => env('CJ_API_KEY'),

    'base_uri' => env('CJ_BASE_URI', Config::DEFAULT_BASE_URI),

    /*
    | HTTP timeout in seconds and retry policy for rate limit, server and network errors.
    */
    'timeout' => (float) env('CJ_TIMEOUT', 30),

    'max_retries' => (int) env('CJ_MAX_RETRIES', 2),

    'retry_base_delay_ms' => (int) env('CJ_RETRY_BASE_DELAY_MS', 1000),

    /*
    | Cache store used to keep the access token (null = default store).
    */
    'cache_store' => env('CJ_CACHE_STORE'),

];
```

- [ ] **Step 5: Implementar `src/Laravel/CjDropshippingServiceProvider.php`**

```php
<?php

declare(strict_types=1);

namespace Thayron\CjDropshipping\Laravel;

use Illuminate\Contracts\Cache\Factory as CacheFactory;
use Illuminate\Contracts\Foundation\Application;
use Illuminate\Support\ServiceProvider;
use Psr\Http\Client\ClientInterface;
use Thayron\CjDropshipping\Auth\Psr16TokenStore;
use Thayron\CjDropshipping\CjClient;
use Thayron\CjDropshipping\Config;

final class CjDropshippingServiceProvider extends ServiceProvider
{
    private const CONFIG_PATH = __DIR__.'/../../config/cjdropshipping.php';

    public function register(): void
    {
        $this->mergeConfigFrom(self::CONFIG_PATH, 'cjdropshipping');

        $this->app->singleton(CjClient::class, function (Application $app): CjClient {
            /** @var array<string, mixed> $settings */
            $settings = $app->make('config')->get('cjdropshipping', []);
            $cacheStore = $settings['cache_store'] ?? null;

            return CjClient::create(
                new Config(
                    apiKey: is_string($settings['api_key'] ?? null) ? $settings['api_key'] : '',
                    baseUri: is_string($settings['base_uri'] ?? null) ? $settings['base_uri'] : Config::DEFAULT_BASE_URI,
                    timeout: is_numeric($settings['timeout'] ?? null) ? (float) $settings['timeout'] : 30.0,
                    maxRetries: is_numeric($settings['max_retries'] ?? null) ? (int) $settings['max_retries'] : 2,
                    retryBaseDelayMs: is_numeric($settings['retry_base_delay_ms'] ?? null) ? (int) $settings['retry_base_delay_ms'] : 1000,
                ),
                tokenStore: new Psr16TokenStore($app->make(CacheFactory::class)->store(is_string($cacheStore) ? $cacheStore : null)),
                httpClient: $app->bound(ClientInterface::class) ? $app->make(ClientInterface::class) : null,
            );
        });
    }

    public function boot(): void
    {
        if ($this->app->runningInConsole()) {
            $this->publishes([self::CONFIG_PATH => $this->app->configPath('cjdropshipping.php')], 'cjdropshipping-config');
        }
    }
}
```

- [ ] **Step 6: Implementar a Facade e o middleware**

`src/Laravel/Facades/CjDropshipping.php`:
```php
<?php

declare(strict_types=1);

namespace Thayron\CjDropshipping\Laravel\Facades;

use Illuminate\Support\Facades\Facade;
use Thayron\CjDropshipping\CjClient;

/**
 * @method static \Thayron\CjDropshipping\Resources\ProductResource products()
 * @method static \Thayron\CjDropshipping\Resources\WebhookResource webhooks()
 * @method static mixed request(string $method, string $path, array<string, mixed> $query = [], array<string, mixed>|null $body = null)
 * @method static string openId()
 * @method static bool logout()
 *
 * @see CjClient
 */
final class CjDropshipping extends Facade
{
    protected static function getFacadeAccessor(): string
    {
        return CjClient::class;
    }
}
```

`src/Laravel/Middleware/VerifyCjWebhookSignature.php`:
```php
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
```

- [ ] **Step 7: Rodar e ver passar**

Run: `vendor/bin/phpunit tests/Laravel`
Expected: `OK (9 tests, ...)`.

- [ ] **Step 8: Rodar a suíte inteira**

Run: `vendor/bin/phpunit`
Expected: `OK`.

- [ ] **Step 9: Commit**

```bash
git add config src/Laravel tests/Laravel
git commit -m "feat: add Laravel service provider, facade and webhook signature middleware" -m "Co-Authored-By: Claude Opus 5 (1M context) <noreply@anthropic.com>
Claude-Session: https://claude.ai/code/session_01PM2YNtdYm3owoDmHrMKCZw"
```

---

### Task 14: Teste live, qualidade e instalação no lunar

**Files:**
- Create: `tests/Integration/LiveApiTest.php`
- Modify: qualquer arquivo de `src/` apontado pelo PHPStan (só correções de tipo, sem mudança de comportamento)
- Modify (repo lunar, fora do git do package): `C:\laraenv\www\lunar\composer.json`, `composer.lock`, `.env.example`

**Interfaces:**
- Consumes: `CjClient`, `Config`, `ProductSearch`, `ProductFeature`, `ProductInventory` (Tasks 1–12).
- Produces: pacote instalado no lunar via path repository (`packages/*`, já configurado em `C:\laraenv\www\lunar\composer.json`).

- [ ] **Step 1: Escrever o teste live**

`tests/Integration/LiveApiTest.php`:
```php
<?php

declare(strict_types=1);

namespace Thayron\CjDropshipping\Tests\Integration;

use PHPUnit\Framework\Attributes\Group;
use PHPUnit\Framework\TestCase;
use Thayron\CjDropshipping\CjClient;
use Thayron\CjDropshipping\Config;
use Thayron\CjDropshipping\Criteria\ProductSearch;
use Thayron\CjDropshipping\Data\ProductInventory;
use Thayron\CjDropshipping\Enums\ProductFeature;

/**
 * Hits the real CJdropshipping API. Run with: CJ_API_KEY=... vendor/bin/phpunit --group live
 */
#[Group('live')]
final class LiveApiTest extends TestCase
{
    private static ?CjClient $client = null;

    protected function setUp(): void
    {
        $apiKey = getenv('CJ_API_KEY');

        if (! is_string($apiKey) || $apiKey === '') {
            $this->markTestSkipped('Set CJ_API_KEY to run the live CJdropshipping tests.');
        }

        // One shared client keeps a single access token (getAccessToken allows 1 call per second).
        self::$client ??= CjClient::create(new Config($apiKey));
    }

    public function test_lists_categories(): void
    {
        $categories = $this->client()->products()->categories();

        $this->assertNotEmpty($categories);
        $this->assertNotEmpty(array_filter($categories, fn ($category): bool => $category->level === 3 && $category->id !== null));
    }

    public function test_searches_products_with_features_and_loads_details(): void
    {
        $page = $this->client()->products()->search(
            ProductSearch::make()->keyword('phone case')->perPage(5)->withFeatures(ProductFeature::Description, ProductFeature::Category),
        );

        $this->assertNotEmpty($page->items);
        $this->assertArrayHasKey('description', $page->items[0]->raw(), 'The features parameter was not applied; check how listV2 expects the array.');

        $product = $this->client()->products()->find($page->items[0]->id);

        $this->assertSame($page->items[0]->id, $product->id);
        $this->assertNotEmpty($product->variants);
        $this->assertInstanceOf(ProductInventory::class, $this->client()->products()->inventoryByProduct($product->id));
    }

    public function test_returns_open_id(): void
    {
        $this->assertNotSame('', $this->client()->openId());
    }

    private function client(): CjClient
    {
        return self::$client ?? throw new \LogicException('The live client was not initialized.');
    }
}
```

- [ ] **Step 2: Confirmar que fica fora da suíte padrão e pula sem chave**

Run: `vendor/bin/phpunit`
Expected: `OK`, sem executar `LiveApiTest`.

Run: `vendor/bin/phpunit --group live`
Expected: `OK, but some tests were skipped!` (3 pulados) quando `CJ_API_KEY` não está definida.

- [ ] **Step 3: Rodar o teste live com uma chave real**

Peça ao usuário para rodar no terminal do Claude Code (a chave não deve passar pelo chat):
```
! cd C:\laraenv\www\lunar\packages\cjdropshipping-php; $env:CJ_API_KEY='<sua-chave>'; vendor\bin\phpunit --group live
```
(No Git Bash: `! cd /c/laraenv/www/lunar/packages/cjdropshipping-php && CJ_API_KEY='<sua-chave>' vendor/bin/phpunit --group live`)
Expected: `OK (3 tests, ...)`.

Se `test_searches_products_with_features_and_loads_details` falhar com `ValidationException` (1600300) ou sem a chave `description`: altere `Transport::buildQuery()` para enviar arrays como chaves repetidas (`features=enable_description&features=enable_category`). Ajuste também a asserção de URL em `TransportTest::test_builds_get_request_with_query_and_token_header` e rode `vendor/bin/phpunit` e o teste live de novo.

- [ ] **Step 4: Rodar PHPStan**

Run: `composer analyse`
Expected: `[OK] No errors`. Se houver erros, corrija apenas tipos e anotações PHPDoc, sem mudar comportamento, e repita até passar. Depois rode `vendor/bin/phpunit` e confirme `OK`.

- [ ] **Step 5: Rodar Pint e a suíte**

Run: `composer format`, depois `vendor/bin/phpunit`
Expected: Pint lista os arquivos ajustados; a suíte retorna `OK`.

- [ ] **Step 6: Commit do package**

```bash
git add -A
git commit -m "test: add live API smoke tests and static analysis fixes" -m "Co-Authored-By: Claude Opus 5 (1M context) <noreply@anthropic.com>
Claude-Session: https://claude.ai/code/session_01PM2YNtdYm3owoDmHrMKCZw"
```

- [ ] **Step 7: Instalar no lunar**

Run (em `C:\laraenv\www\lunar`): `composer require thayron/cjdropshipping-php:@dev --no-interaction`
Expected: `Installing thayron/cjdropshipping-php (dev-main): Symlinking from packages/cjdropshipping-php`, seguido de `thayron/cjdropshipping-php ... DONE` no `package:discover`.

- [ ] **Step 8: Verificar a integração no lunar**

Run (em `C:\laraenv\www\lunar`): `php artisan config:show cjdropshipping`
Expected: mostra `base_uri` igual a `https://developers.cjdropshipping.com/api2.0/v1/`, `max_retries` igual a `2` e as demais chaves.

Adicione ao final de `C:\laraenv\www\lunar\.env.example`:
```
CJ_API_KEY=
```

- [ ] **Step 9: Não commitar no lunar**

O repositório do lunar tem muitas alterações não commitadas do usuário. Deixe `composer.json`, `composer.lock` e `.env.example` modificados e informe o usuário, sem commitar.
