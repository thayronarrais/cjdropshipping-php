# thayron/cjdropshipping-php — Design

- **Data:** 2026-09-13
- **Status:** aprovado em brainstorming, aguardando revisão da spec
- **Referência da API:** https://developers.cjdropshipping.com/en/api/introduction.html (API 2.0)

## 1. Objetivo e contexto

SDK PHP para a API da CJdropshipping, reutilizável em qualquer projeto PHP e com bridge opcional para Laravel.

O objetivo de negócio principal é **importar produtos da CJ para lojas próprias** (inicialmente o storefront Lunar). O trabalho é dividido em dois sub-projetos independentes:

1. **`thayron/cjdropshipping-php`** (esta spec): SDK agnóstico de framework.
2. **`thayron/lunar-cjdropshipping`** (spec futura): importador que mapeia categorias, produtos, variantes, estoque e imagens para os modelos do Lunar e sincroniza via webhooks e jobs. Depende do SDK, nunca o contrário.

### Fora de escopo nesta spec

- Qualquer código que dependa do Lunar.
- Módulos Dispute, Storage, Shop, Ticket e Setting (acessíveis via `request()` genérico).
- Throttling interno por QPS (quem faz sync em lote controla o ritmo).
- DTOs de request/response para todos os endpoints (só para as entidades principais).

## 2. Fases

- **Fase A (prioridade, foco em produtos):** Transport, Auth (TokenManager + stores), `products()`, `webhooks()`, verificação de assinatura de webhook, `request()` genérico, bridge Laravel.
- **Fase B:** `orders()` (createOrderV2/V3, list, detail, confirm, delete, cart), `payments()` (saldo), `sandbox()` (simulatePay, updateStatus, updateTrackNumber), `logistics()` (freightCalculate, trackInfo). Segue os mesmos padrões da Fase A.

## 3. Pacote

- **Local:** `packages/cjdropshipping-php`, com repositório git próprio (a pasta `packages/*` é ignorada pelo repo do lunar) e instalado no lunar via path repository com symlink.
- **Nome Composer:** `thayron/cjdropshipping-php`
- **Namespace:** `Thayron\CjDropshipping\`
- **PHP:** `^8.2`
- **require:** `psr/http-client`, `psr/http-factory`, `psr/simple-cache`, `psr/clock`, `php-http/discovery`
- **require-dev:** `phpunit/phpunit`, `guzzlehttp/guzzle`, `orchestra/testbench`, `phpstan/phpstan`, `laravel/pint`
- **suggest:** `illuminate/support` (bridge Laravel), `guzzlehttp/guzzle`
- **Scripts:** `composer test`, `composer analyse` (PHPStan nível 8), `composer format` (Pint)
- **Descoberta Laravel:** `extra.laravel.providers` e `aliases`

## 4. Arquitetura

```
src/
  CjClient.php                 entrada: products(), webhooks(), request(), openId()
  Config.php                   apiKey, baseUri, timeout, maxRetries, retryBaseDelayMs
  Http/
    Transport.php              PSR-18/17: URL, header CJ-Access-Token, JSON, envelope, retries
    Sleeper.php                interface (usleep em produção, fake em testes)
    NativeSleeper.php
    ErrorMapper.php            código CJ / status HTTP -> exceção
  Auth/
    TokenManager.php           obtém, renova proativamente, invalida
    TokenStore.php             interface get/put/forget
    InMemoryTokenStore.php
    Psr16TokenStore.php
    AccessToken.php            DTO
  Resources/
    ProductResource.php
    WebhookResource.php
  Data/
    Category.php, ProductSummary.php, Product.php, Variant.php, Inventory.php,
    Warehouse.php, MyProduct.php, SubscribedProduct.php, ProductSubscriptionResult.php,
    Paginated.php
  Criteria/
    ProductSearch.php, MyProductSearch.php, WebhookSettings.php
  Enums/
    ProductSort.php, SortDirection.php, ProductFeature.php, WebhookTopic.php
  Webhooks/
    SignatureVerifier.php
    WebhookEvent.php
    WebhookType.php            enum
  Exceptions/
    CjException.php (base), InvalidTokenException, AuthenticationException,
    RateLimitException, QuotaExceededException, ValidationException,
    ServerException, NotFoundException, ApiException, TransportException,
    InvalidSignatureException
  Laravel/
    CjDropshippingServiceProvider.php
    Facades/CjDropshipping.php
    Middleware/VerifyCjWebhookSignature.php
config/cjdropshipping.php
tests/
```

### Unidades e responsabilidades

- **`CjClient`**: compõe Transport, TokenManager e Resources. Tem a factory `CjClient::create(Config $config, ?TokenStore $tokenStore = null, ?ClientInterface $httpClient = null, ?RequestFactoryInterface $requestFactory = null, ?StreamFactoryInterface $streamFactory = null, ?Sleeper $sleeper = null)`. Dependências HTTP omitidas são resolvidas via `php-http/discovery`, e o store padrão é `InMemoryTokenStore`.
- **`Transport`**: único ponto que fala HTTP. Monta a URL (`baseUri` + path relativo), serializa query (GET) e corpo JSON (POST/PATCH/DELETE), injeta `CJ-Access-Token` (exceto nas chamadas de autenticação), decodifica o envelope, delega erros ao `ErrorMapper` e aplica a política de retry. Retorna o `data` decodificado (`mixed`).
- **`TokenManager`**: fornece um token válido ao Transport, renova, invalida e expõe `openId`.
- **Resources**: traduzem os métodos públicos em chamadas ao Transport e hidratam os DTOs. Não contêm lógica HTTP.
- **DTOs**: `final readonly`, com `static fromArray(array $data): static` e `raw(): array`. São tolerantes a campos ausentes ou novos (campos opcionais são nullable).

## 5. Transport

- **Base URI padrão:** `https://developers.cjdropshipping.com/api2.0/v1/`
- **Headers:** `Accept: application/json`; `Content-Type: application/json` quando há corpo; `CJ-Access-Token: <token>`.
- **Sucesso:** HTTP 200 **e** (`code` ausente ou `code == 200`). A decisão nunca usa `message`.
- **Assinatura:** `request(string $method, string $path, array $query = [], ?array $body = null, bool $authenticated = true): mixed`

### Política de retry

| Situação | Retry |
|---|---|
| `InvalidTokenException` | `TokenManager::invalidate()` seguido de 1 nova tentativa com token novo. Se repetir, lança. Não conta como retry de backoff. |
| `RateLimitException`, `ServerException`, `TransportException` | Até `maxRetries` (padrão 2) com backoff exponencial e jitter: `retryBaseDelayMs * 2^tentativa + rand(0, retryBaseDelayMs)`, padrão base 1000ms. |
| Demais | Sem retry. |

## 6. Mapeamento de erros

Todas as exceções estendem `CjException` e carregam `errorCode: ?int`, `requestId: ?string` e `response: ?array` (envelope bruto).

| Exceção | Condição |
|---|---|
| `InvalidTokenException` | code 1600001, 1600002, 1600031 em chamada autenticada |
| `AuthenticationException` | code 1600003–1600013 e 1600001 em chamada de autenticação |
| `RateLimitException` | code 1600200 ou HTTP 429 |
| `QuotaExceededException` | code 1600201, 16900500 |
| `ValidationException` | code 1600300, 16900202, 16900203, 16900204, 16900205, 16900403 |
| `ServerException` | code 1600000, 1600301 ou HTTP 5xx |
| `NotFoundException` | code 1600101 e códigos de "não encontrado" da faixa de produto (1602xxx), mapeados ao implementar conforme a documentação |
| `ApiException` | qualquer outro code ≠ 200 ou HTTP ≠ 200 |
| `TransportException` | `Psr\Http\Client\ClientExceptionInterface` ou JSON inválido |
| `InvalidSignatureException` | falha na verificação de webhook (fora do Transport) |

## 7. Autenticação

Endpoints (sem header de token, `authenticated: false`):

- `POST authentication/getAccessToken` `{apiKey}` → `openId`, `accessToken`, `accessTokenExpiryDate`, `refreshToken`, `refreshTokenExpiryDate`, `createDate`
- `POST authentication/refreshAccessToken` `{refreshToken}` → mesmos campos, exceto `openId`
- `POST authentication/logout` (com header), exposto como `CjClient::logout()`, que também limpa o store

**`AccessToken`** (DTO): `accessToken`, `accessTokenExpiresAt`, `refreshToken`, `refreshTokenExpiresAt`, `openId` (`DateTimeImmutable` nas datas). Métodos: `isAccessTokenExpiringSoon(DateTimeImmutable $now, int $thresholdSeconds = 86400)` e `isRefreshTokenExpired(DateTimeImmutable $now)`.

**`TokenManager::accessToken(): string`**

1. Lê do store.
2. Se não existe, chama `getAccessToken`.
3. Se o access token expira em menos de 24h e o refresh token é válido, chama `refreshAccessToken`, preservando o `openId` anterior.
4. Se o refresh falhar com `AuthenticationException` ou o refresh token estiver expirado, chama `getAccessToken`.
5. Persiste e retorna.

**Detalhes:**

- **Relógio:** `Psr\Clock\ClockInterface` opcional (padrão: relógio do sistema) para testes determinísticos. Adiciona `psr/clock` ao require.
- **Chave do store:** `cjdropshipping.token.` + `sha1(apiKey)`.
- **TTL no store:** até `refreshTokenExpiresAt`.
- **Dados:** o store serializa o `AccessToken` como array.
- **`openId()`:** retorna o `openId` do token armazenado, obtendo um token se ainda não houver.

## 8. API pública — Fase A

### 8.1 `ProductResource` (`$cj->products()`)

| Método | HTTP | Retorno |
|---|---|---|
| `categories(): list<Category>` | GET `product/getCategory` | árvore de 3 níveis achatada: `Category{id, name, level, parentName}`. Somente o nível 3 tem `id` real; níveis 1 e 2 recebem `id` null. |
| `search(ProductSearch $criteria): Paginated<ProductSummary>` | GET `product/listV2` | itens de `data.content[*].productList[*]` |
| `searchAll(ProductSearch $criteria): Generator<ProductSummary>` | pagina `search()` até `totalPages` ou página 1000 | — |
| `find(string $pid): Product` | GET `product/query?pid=` | — |
| `findBySku(string $productSku): Product` | GET `product/query?productSku=` | — |
| `findByVariantSku(string $variantSku): Product` | GET `product/query?variantSku=` | — |
| `variants(string $pid, ?string $countryCode = null): list<Variant>` | GET `product/variant/query` | — |
| `variant(string $vid): Variant` | GET `product/variant/vid` | — |
| `inventoryByProduct(string $pid): list<Inventory>` | GET `product/inventory/pid` | — |
| `inventoryBySku(string $sku): list<Inventory>` | GET `product/inventory/sku` | — |
| `inventoryByVariant(string $vid): list<Inventory>` | GET `product/inventory/vid` | — |
| `warehouses(): list<Warehouse>` | GET `product/globalWarehouseList` | — |
| `myProducts(MyProductSearch $criteria): Paginated<MyProduct>` | GET `product/myProduct/query` | — |
| `addToMyProducts(string $pid): bool` | POST `product/addToMyProduct` `{productId}` | — |

**Verificação obrigatória na implementação:** os nomes exatos dos parâmetros e as estruturas de resposta de `variant/vid` e `inventory/*` não foram capturados no brainstorming e devem ser confirmados na documentação antes de implementar esses métodos. As assinaturas públicas acima se mantêm.

**`ProductSearch`** (imutável, métodos `with*` retornam clone), aplicado sobre `listV2`:

- `make()`, `keyword(string)`, `category(string $categoryId)`, `country(string $countryCode)`
- `priceBetween(?string $min, ?string $max)`
- `orderBy(ProductSort $sort, SortDirection $direction = SortDirection::Desc)`
  - `ProductSort`: `BestMatch=0`, `ListingCount=1`, `Price=2`, `CreatedAt=3`, `Inventory=4`
- `withFeatures(ProductFeature ...$features)`
  - `ProductFeature`: `Description`, `Category`, `Video`, mapeados para `enable_*`
- `page(int)` (1–1000, senão `InvalidArgumentException`), `perPage(int)` (1–100, padrão 20)
- `toQuery(): array`

**`MyProductSearch`**: `keyword`, `category`, `between(DateTimeInterface $start, DateTimeInterface $end)`, `page`, `perPage`.

**`Paginated<T>`** (readonly): `items: list<T>`, `page`, `perPage`, `total`, `totalPages`, `hasMorePages(): bool`, `raw(): array`.

### 8.2 DTOs de produto

Todos os preços, pesos e dimensões são `?string` decimais, nunca `float`.

- **`ProductSummary`:** `id`, `name`, `sku`, `image`, `sellPrice`, `categoryId`, `listedCount`, `warehouseInventory`, `verifiedWarehouse`
- **`Product`:** `id`, `name`, `sku`, `description` (HTML), `mainImage`, `images: list<string>`, `categoryId`, `sellPrice`, `status`, `variants: list<Variant>`
  - `productImageSet` pode vir como array ou string JSON; o DTO normaliza para lista.
- **`Variant`:** `id`, `productId`, `name`, `sku`, `barcode`, `key`, `weight`, `length`, `width`, `height`, `sellPrice`, `inventories: list<Inventory>`
- **`Inventory`:** `countryCode`, `total: int`, `verifiedWarehouse: ?int`
- **`Warehouse`:** `id`, `name`, `countryCode`, `areaId`, `areaName`, `disabled: bool`
- **`Category`:** `id: ?string`, `name`, `level: int`, `parentName: ?string`
- **`MyProduct`:** `productId`, `name`, `sku`, `image`, `sellPrice`, `listedShopCount`, `createdAt`, `weight`, `packWeight`

### 8.3 `WebhookResource` (`$cj->webhooks()`)

| Método | HTTP |
|---|---|
| `configure(WebhookSettings $settings): bool` | POST `webhook/set`. Tópicos obrigatórios não configurados (`product`, `stock`, `order`, `logistics`) são enviados como `{type: "CANCEL", callbackUrls: []}`. |
| `subscribeProducts(array $pids): ProductSubscriptionResult` | POST `webhook/product/subscribe`, em lotes de 100 com resultados agregados |
| `subscribeAll(bool $enabled = true): ProductSubscriptionResult` | POST `webhook/product/subscribe` `{subscribeAll}` |
| `unsubscribeProducts(array $pids): bool` | POST `webhook/product/unsubscribe`, em lotes de 100 |
| `subscribedProducts(string $shopId, int $page = 1, int $perPage = 20): Paginated<SubscribedProduct>` | GET `webhook/product/subscribe/list` (perPage ≤ 200) |

- **`WebhookSettings`:** `make()`, `product(string $url)`, `stock(string $url)`, `order(string $url)`, `logistics(string $url)`, `cancel(WebhookTopic $topic)`. Valida que a URL é HTTPS e não é localhost/127.0.0.1.
- **`ProductSubscriptionResult`:** `successProductIds`, `failedProductIds`, `subscribeAll`.

### 8.4 Recebimento de webhooks

- **`SignatureVerifier::verify(string $rawBody, string $signature, string $openId): bool`** calcula `base64_encode(hash_hmac('sha256', $rawBody, $openId, true))` e compara com `hash_equals`.
- **`WebhookEvent::fromRequest(string $rawBody, ?string $signature, string $openId): WebhookEvent`** lança `InvalidSignatureException` se a assinatura faltar ou for inválida, e `ValidationException` se o JSON for inválido.
  - Campos: `messageId`, `type: WebhookType`, `messageType: string`, `params: array`, `raw(): array`.
- **`WebhookType`** (enum string): `Product`, `Variant`, `Stock`, `Order`, `OrderSplit`, `SourcingCreate`, `Logistic`, `Makeup`, `PrivateOrder`. Tipos desconhecidos lançam `ValidationException` (valor mantido em `raw()`).

### 8.5 Genéricos no `CjClient`

- `request(string $method, string $path, array $query = [], ?array $body = null): mixed`, autenticado e com a mesma política de erro e retry.
- `openId(): string`
- `logout(): bool`

## 9. Bridge Laravel

- **`config/cjdropshipping.php`** (publicável com a tag `cjdropshipping-config`):
  - `api_key` ← `CJ_API_KEY`
  - `base_uri` ← `CJ_BASE_URI`
  - `timeout` ← 30
  - `max_retries` ← 2
  - `retry_base_delay_ms` ← 1000
  - `cache_store` ← `CJ_CACHE_STORE`, null usa o padrão
- **`CjDropshippingServiceProvider`:** registra `CjClient` como singleton, com `Psr16TokenStore` sobre o cache store configurado e HTTP via `ClientInterface` do container ou discovery (Guzzle). Mescla a config e publica o arquivo.
- **Facade `CjDropshipping`:** aponta para `CjClient`.
- **Middleware `VerifyCjWebhookSignature`:** lê o corpo bruto (`$request->getContent()`) e o header `sign`, valida com `$cj->openId()`, responde 401 se inválido e injeta o `WebhookEvent` no atributo `cjWebhookEvent` do request. O package não registra rotas; o app decide a rota.

## 10. Testes

PHPUnit, sem rede por padrão.

- **Suporte:** `tests/Support/MockHttpClient` (PSR-18) com fila de respostas e registro das requisições; `FakeSleeper`; `FrozenClock`; fixtures JSON em `tests/Fixtures/` baseadas nos exemplos da documentação.
- **`TransportTest`:**
  - envelope de sucesso com e sem `code`;
  - cada linha da tabela de mapeamento de erros;
  - retry em rate limit, 5xx e rede, com os delays registrados no `FakeSleeper`;
  - desistência após `maxRetries`;
  - retry único em token inválido;
  - ausência de retry em quota e validação;
  - header `CJ-Access-Token` ausente em chamadas de autenticação.
- **`TokenManagerTest`:** primeira obtenção, reuso do store, refresh proativo (<24h), fallback para `getAccessToken` quando o refresh falha ou está expirado, preservação do `openId` no refresh, invalidação.
- **`ProductResourceTest`:** para cada método, path, método HTTP, query/body e hidratação do DTO; `searchAll()` percorrendo 3 páginas; normalização de `productImageSet`; limites de `page`/`perPage`.
- **`WebhookResourceTest`:** tópicos obrigatórios enviados como CANCEL, lotes de 100 com resultado agregado, validação de URL.
- **`SignatureVerifierTest` / `WebhookEventTest`:** assinatura válida, inválida, ausente; corpo re-serializado falha; tipo desconhecido.
- **`Laravel/ServiceProviderTest`** (Testbench): singleton, config, store no cache do Laravel, middleware aceitando e rejeitando.
- **`Integration/LiveApiTest`:** marcado com o grupo `live` e pulado sem `CJ_API_KEY`; cobre `categories()` e `search()`.

## 11. Revisões após verificar a documentação real

Estas revisões prevalecem sobre as seções anteriores:

1. **Endpoints de variante e estoque:**
   - `variant(string $vid, bool $withInventory = true)` → GET `product/variant/queryByVid` (`vid`, `features=enable_inventory`)
   - `inventoryByVariant()` → GET `product/stock/queryByVid` (`vid`)
   - `inventoryBySku()` → GET `product/stock/queryBySku` (`sku`)
   - `inventoryByProduct()` → GET `product/stock/getInventoryByPid` (`pid`), retornando `ProductInventory{warehouses: list<Inventory>, variants: array<vid, list<Inventory>>}`
2. **`Inventory`** normaliza os dois formatos da CJ: `totalInventoryNum/cjInventoryNum/factoryInventoryNum/areaId/areaEn` e `totalInventory/cjInventory/factoryInventory/verifiedWarehouse`. Campos finais: `countryCode`, `total`, `cjInventory`, `factoryInventory`, `verifiedWarehouse`, `warehouseId`, `warehouseName`.
3. **Mapeamento de códigos:**
   - `NotFoundException`: 1600101, 1602000, 1602001, 1602002, 1602003, 1603100
   - `AuthenticationException`: inclui também 1600030 e 1601000
4. **Tipos:** `openId` chega como número e é sempre convertido para `string`.
5. **Laravel:** `Illuminate\Contracts\Cache\Repository` já implementa PSR-16, então o bridge usa `Psr16TokenStore` e `LaravelCacheTokenStore` não existe. O provider usa `Psr\Http\Client\ClientInterface` do container quando estiver bound.
6. **Classes novas:**
   - `Http/Connector` (requisição autenticada + retry único em token inválido), que evita a dependência circular Transport ↔ TokenManager
   - `Support/Arr` (leitura tipada de payloads)
   - `Support/SystemClock`
   - `Exceptions/UnexpectedResponseException`
   - O `Transport::send()` recebe `?string $accessToken` em vez de `bool $authenticated`.
7. **Arrays em query GET** (ex.: `features`) são enviados separados por vírgula. Isso é validado pelo teste live.
8. **Enums:** ficam em `src/Enums/`, exceto `WebhookType`, que fica em `src/Webhooks/`.

## 12. Critérios de aceite (Fase A)

- `composer test` passa sem rede; `composer analyse` passa em PHPStan nível 8.
- No lunar, com o package instalado via path repo, `CjDropshipping::products()->search(ProductSearch::make()->keyword('...'))` retorna produtos reais com uma `CJ_API_KEY` válida.
- `CjDropshipping::products()->find($pid)` retorna `Product` com variantes, imagens e estoque suficientes para o importador Lunar.
- Um webhook com assinatura válida é aceito pelo middleware e um com assinatura inválida recebe 401.
