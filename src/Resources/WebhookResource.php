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
