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
}
