<?php
declare(strict_types=1);

namespace App\Services;

use App\Core\Transaction;
use App\Models\Product;
use SQLite3;

final class ProductService {
    public function __construct(private Product $products, private SQLite3 $db) {}

    /** Pricing is normalized before entering the transaction; events run after return. */
    public function save(array $data, array $pricing, ?int $id = null): int {
        return Transaction::run($this->db, function () use ($data, $pricing, $id): int {
            if ($id === null) {
                $id = $this->products->create($data);
            } else {
                $this->products->update($id, $data);
            }

            $mode = $data['price_mode'] ?? 'tier';
            if ($mode === 'sku') {
                $this->products->saveSkus($id, $pricing);
            } elseif ($mode === 'tier') {
                $this->products->savePrices($id, $pricing);
            }
            return $id;
        });
    }

    /**
     * Clone an existing active/draft/inactive product along with its tier prices or SKUs.
     * The duplicate always starts in draft status with a unique slug so it never leaks live.
     */
    public function duplicate(int $sourceId): int {
        $source = $this->products->getById($sourceId);
        if (!$source || !empty($source['deleted_at'])) {
            throw new \InvalidArgumentException('产品不存在或已在回收站中');
        }

        $mode = (string)($source['price_mode'] ?? 'tier');
        $baseTitle = trim((string)($source['title'] ?? ''));
        $copyTitle = $baseTitle !== '' ? ($baseTitle . ' (副本)') : '未命名产品 (副本)';
        $baseSlug = trim((string)($source['slug'] ?? ''));
        $copySlug = ($baseSlug !== '' ? $baseSlug : 'product') . '-copy';

        $data = [
            'title' => $copyTitle,
            'slug' => $copySlug,
            'summary' => (string)($source['summary'] ?? ''),
            'content' => (string)($source['content'] ?? ''),
            'category_id' => (int)($source['category_id'] ?? 0),
            'status' => 'draft',
            'price_mode' => $mode,
            'price_range_min' => $source['price_range_min'] ?? null,
            'price_range_max' => $source['price_range_max'] ?? null,
            'product_type' => (string)($source['product_type'] ?? ''),
            'vendor' => (string)($source['vendor'] ?? ''),
            'tags' => (string)($source['tags'] ?? ''),
            'images_json' => (string)($source['images_json'] ?? '[]'),
            'seo_title' => (string)($source['seo_title'] ?? ''),
            'seo_keywords' => (string)($source['seo_keywords'] ?? ''),
            'seo_description' => (string)($source['seo_description'] ?? ''),
        ];

        $pricing = [];
        if ($mode === 'sku') {
            foreach ($this->products->getSkus($sourceId) as $index => $sku) {
                $pricing[] = [
                    'id' => 0,
                    'sku_name' => (string)($sku['sku_name'] ?? ''),
                    'min_qty' => (int)($sku['min_qty'] ?? 1),
                    'price' => (float)($sku['price'] ?? 0),
                    'sort_order' => (int)($sku['sort_order'] ?? $index),
                ];
            }
        } elseif ($mode === 'tier') {
            foreach ($this->products->getPrices($sourceId) as $tier) {
                $pricing[] = [
                    'min_qty' => (int)($tier['min_qty'] ?? 1),
                    'max_qty' => $tier['max_qty'] ?? null,
                    'price' => (float)($tier['price'] ?? 0),
                ];
            }
        }

        return $this->save($data, $pricing, null);
    }
}
