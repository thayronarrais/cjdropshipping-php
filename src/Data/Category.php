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
