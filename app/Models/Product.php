<?php
declare(strict_types=1);

namespace App\Models;

class Product extends BaseModel {
    private const ADMIN_SORTS = [
        'latest' => 'products.id DESC',
        'oldest' => 'products.id ASC',
        'title_asc' => 'products.title COLLATE NOCASE ASC, products.id DESC',
        'title_desc' => 'products.title COLLATE NOCASE DESC, products.id DESC',
        'updated_desc' => 'products.updated_at DESC, products.id DESC',
        'updated_asc' => 'products.updated_at ASC, products.id ASC',
        'status_asc' => 'products.status ASC, products.id DESC',
        'category_asc' => 'product_categories.name COLLATE NOCASE ASC, products.id DESC',
        'deleted_desc' => 'products.deleted_at DESC, products.id DESC',
    ];

    public function getList(int $limit = 0, bool $activeOnly = false): array {
        [$from, $params] = $this->listQuery($activeOnly);
        $query = $this->listSelect() . $from . ' ORDER BY products.id DESC';
        if ($limit > 0) $query .= " LIMIT $limit";
        return $this->withCovers($this->fetchAll($query, $params));
    }

    public function getPage(int $page = 1, int $perPage = 12, bool $activeOnly = false, ?int $categoryId = null, bool $includeDescendants = false): array {
        [$from, $params] = $this->listQuery($activeOnly, $categoryId, $includeDescendants);
        return $this->productPage($from, $params, 'products.id DESC', $page, $perPage);
    }

    public function getAdminList(array $filters = []): array {
        [$from, $params, $order] = $this->adminQuery($filters);
        return $this->withCovers($this->fetchAll($this->listSelect() . $from . ' ORDER BY ' . $order, $params));
    }

    public function getAdminPage(array $filters = [], int $page = 1, int $perPage = 20): array {
        [$from, $params, $order] = $this->adminQuery($filters);
        return $this->productPage($from, $params, $order, $page, $perPage);
    }

    private function listSelect(): string {
        return 'SELECT products.*, product_categories.name AS category_name, product_categories.slug AS category_slug';
    }

    private function listFrom(): string {
        return ' FROM products LEFT JOIN product_categories ON product_categories.id = products.category_id WHERE ';
    }

    private function listQuery(bool $activeOnly, ?int $categoryId = null, bool $includeDescendants = false): array {
        $where = ['products.deleted_at IS NULL'];
        $params = [];
        if ($activeOnly) $where[] = "products.status = 'active'";
        if ($categoryId !== null) {
            $where[] = $includeDescendants ? "products.category_id IN (
                WITH RECURSIVE category_tree(id) AS (
                    SELECT id FROM product_categories WHERE id = :cid AND type = 'product'
                    UNION
                    SELECT child.id FROM product_categories AS child
                    INNER JOIN category_tree ON child.parent_id = category_tree.id
                    WHERE child.type = 'product'
                ) SELECT id FROM category_tree
            )" : 'products.category_id = :cid';
            $params[':cid'] = $categoryId;
        }
        return [$this->listFrom() . implode(' AND ', $where), $params];
    }

    private function adminQuery(array $filters): array {
        [$where, $params] = $this->buildAdminWhere($filters);
        $sort = (string)($filters['sort'] ?? '');
        if (!isset(self::ADMIN_SORTS[$sort])) {
            $sort = !empty($filters['trash']) ? 'deleted_desc' : 'latest';
        }
        return [$this->listFrom() . implode(' AND ', $where), $params, self::ADMIN_SORTS[$sort]];
    }

    private function productPage(string $from, array $params, string $order, int $page, int $perPage, int $maxPerPage = 100): array {
        $result = $this->fetchPage($this->listSelect() . $from . ' ORDER BY ' . $order,
            'SELECT COUNT(*) AS total' . $from, $params, $page, $perPage, $maxPerPage);
        $result['items'] = $this->withCovers($result['items']);
        return $result;
    }

    public function getAdminCounts(): array {
        $row = $this->db->querySingle(
            "SELECT
                COUNT(CASE WHEN deleted_at IS NULL THEN 1 END) AS all_products,
                COUNT(CASE WHEN deleted_at IS NULL AND status = 'active' THEN 1 END) AS active_products,
                COUNT(CASE WHEN deleted_at IS NULL AND status IN ('inactive', 'archived') THEN 1 END) AS inactive_products,
                COUNT(CASE WHEN deleted_at IS NULL AND status = 'draft' THEN 1 END) AS draft_products,
                COUNT(CASE WHEN deleted_at IS NOT NULL THEN 1 END) AS trash_products
            FROM products",
            true
        );

        return [
            'all' => (int)($row['all_products'] ?? 0),
            'active' => (int)($row['active_products'] ?? 0),
            'inactive' => (int)($row['inactive_products'] ?? 0),
            'draft' => (int)($row['draft_products'] ?? 0),
            'trash' => (int)($row['trash_products'] ?? 0),
        ];
    }

    public function getById(int $id): ?array {
        $item = $this->fetchOne("SELECT * FROM products WHERE id = :id", [':id' => $id]);
        if ($item) {
            $item['images'] = json_decode((string)($item['images_json'] ?? '[]'), true);
            $item['cover'] = $item['images'][0] ?? '';
        }
        return $item;
    }

    public function getByIds(array $ids, bool $activeOnly = true): array {
        $ids = $this->normalizeIds($ids);
        if (empty($ids)) {
            return [];
        }

        $placeholders = [];
        $params = [];
        foreach ($ids as $index => $id) {
            $key = ':id' . $index;
            $placeholders[] = $key;
            $params[$key] = $id;
        }

        $where = [
            'products.deleted_at IS NULL',
            'products.id IN (' . implode(',', $placeholders) . ')',
        ];
        if ($activeOnly) {
            $where[] = "products.status = 'active'";
        }

        $items = $this->fetchAll(
            "SELECT products.*, product_categories.name AS category_name, product_categories.slug AS category_slug
            FROM products
            LEFT JOIN product_categories ON product_categories.id = products.category_id
            WHERE " . implode(' AND ', $where),
            $params
        );

        $items = $this->withCovers($items);
        $byId = [];
        foreach ($items as $item) {
            $byId[(int)$item['id']] = $item;
        }

        $ordered = [];
        foreach ($ids as $id) {
            if (isset($byId[$id])) {
                $ordered[] = $byId[$id];
            }
        }

        return $ordered;
    }

    public function getBySlug(string $slug): ?array {
        $item = $this->fetchOne("SELECT products.*, product_categories.name AS category_name, product_categories.slug AS category_slug
            FROM products LEFT JOIN product_categories ON product_categories.id = products.category_id
            WHERE products.slug = :s AND products.deleted_at IS NULL", [':s' => $slug]);
        if ($item) {
            $item['images'] = json_decode((string)($item['images_json'] ?? '[]'), true);
            $item['cover'] = $item['images'][0] ?? '';
        }
        return $item;
    }

    /**
     * 生成不会与任何已有产品（包括回收站产品）冲突的 slug。
     * 编辑产品时可排除当前产品 ID，保留它原有的 slug。
     */
    public function makeUniqueSlug(string $slug, ?int $excludeId = null): string {
        return ensure_unique_slug($this->db, 'products', $slug, $excludeId);
    }

    public function create(array $data): int {
        $this->invalidateReadCache();
        $data['slug'] = $this->makeUniqueSlug((string)($data['slug'] ?? ''));
        $stmt = $this->db->prepare("INSERT INTO products (title, slug, summary, content, category_id, status, price_mode, price_range_min, price_range_max, product_type, vendor, tags, images_json, seo_title, seo_keywords, seo_description, created_at, updated_at)
            VALUES (:t, :s, :sum, :c, :cid, :st, :pm, :prmin, :prmax, :pt, :v, :tags, :imgs, :seot, :seok, :seod, :ca, :ua)");
        $stmt->bindValue(':t', $data['title']);
        $stmt->bindValue(':s', $data['slug']);
        $stmt->bindValue(':sum', $data['summary']);
        $stmt->bindValue(':c', $data['content']);
        $stmt->bindValue(':cid', (int)$data['category_id']);
        $stmt->bindValue(':st', $data['status'] ?? 'active');
        $stmt->bindValue(':pm', $data['price_mode'] ?? 'tier');
        $this->bindNullableFloat($stmt, ':prmin', $data['price_range_min'] ?? null);
        $this->bindNullableFloat($stmt, ':prmax', $data['price_range_max'] ?? null);
        $stmt->bindValue(':pt', $data['product_type'] ?? '');
        $stmt->bindValue(':v', $data['vendor'] ?? '');
        $stmt->bindValue(':tags', $data['tags'] ?? '');
        $stmt->bindValue(':imgs', $data['images_json'] ?? '[]');
        $stmt->bindValue(':seot', $data['seo_title'] ?? '');
        $stmt->bindValue(':seok', $data['seo_keywords'] ?? '');
        $stmt->bindValue(':seod', $data['seo_description'] ?? '');
        $stmt->bindValue(':ca', gmdate('c'));
        $stmt->bindValue(':ua', gmdate('c'));
        if ($stmt->execute() === false) {
            throw new \RuntimeException('创建产品失败：' . $this->db->lastErrorMsg());
        }

        $productId = (int)$this->db->lastInsertRowID();
        if ($productId <= 0) {
            throw new \RuntimeException('创建产品失败：未获取到新产品 ID');
        }

        return $productId;
    }

    public function update(int $id, array $data): void {
        $this->invalidateReadCache();
        $data['slug'] = $this->makeUniqueSlug((string)($data['slug'] ?? ''), $id);
        $stmt = $this->db->prepare("UPDATE products SET title=:t, slug=:s, summary=:sum, content=:c, category_id=:cid, status=:st, price_mode=:pm, price_range_min=:prmin, price_range_max=:prmax, product_type=:pt, vendor=:v, tags=:tags, images_json=:imgs, seo_title=:seot, seo_keywords=:seok, seo_description=:seod, updated_at=:ua WHERE id=:id");
        $stmt->bindValue(':t', $data['title']);
        $stmt->bindValue(':s', $data['slug']);
        $stmt->bindValue(':sum', $data['summary']);
        $stmt->bindValue(':c', $data['content']);
        $stmt->bindValue(':cid', (int)$data['category_id']);
        $stmt->bindValue(':st', $data['status'] ?? 'active');
        $stmt->bindValue(':pm', $data['price_mode'] ?? 'tier');
        $this->bindNullableFloat($stmt, ':prmin', $data['price_range_min'] ?? null);
        $this->bindNullableFloat($stmt, ':prmax', $data['price_range_max'] ?? null);
        $stmt->bindValue(':pt', $data['product_type'] ?? '');
        $stmt->bindValue(':v', $data['vendor'] ?? '');
        $stmt->bindValue(':tags', $data['tags'] ?? '');
        $stmt->bindValue(':imgs', $data['images_json'] ?? '[]');
        $stmt->bindValue(':seot', $data['seo_title'] ?? '');
        $stmt->bindValue(':seok', $data['seo_keywords'] ?? '');
        $stmt->bindValue(':seod', $data['seo_description'] ?? '');
        $stmt->bindValue(':ua', gmdate('c'));
        $stmt->bindValue(':id', $id);
        if ($stmt->execute() === false) {
            throw new \RuntimeException('更新产品失败：' . $this->db->lastErrorMsg());
        }
    }

    public function delete(int $id): void {
        $this->invalidateReadCache();
        $this->softDelete($id);
    }

    public function softDelete(int $id): void {
        $this->invalidateReadCache();
        $stmt = $this->db->prepare("UPDATE products SET deleted_at = :deleted_at, updated_at = :updated_at WHERE id = :id AND deleted_at IS NULL");
        $now = gmdate('c');
        $stmt->bindValue(':deleted_at', $now);
        $stmt->bindValue(':updated_at', $now);
        $stmt->bindValue(':id', $id);
        $stmt->execute();
    }

    public function restore(int $id): void {
        $this->invalidateReadCache();
        $stmt = $this->db->prepare("UPDATE products SET deleted_at = NULL, updated_at = :updated_at WHERE id = :id");
        $stmt->bindValue(':updated_at', gmdate('c'));
        $stmt->bindValue(':id', $id);
        $stmt->execute();
    }

    public function permanentDelete(int $id): void {
        $this->invalidateReadCache();
        $trashed = $this->fetchOne("SELECT id FROM products WHERE id = :id AND deleted_at IS NOT NULL", [':id' => $id]);
        if (!$trashed) {
            return;
        }

        $priceStmt = $this->db->prepare("DELETE FROM product_prices WHERE product_id = :id");
        $priceStmt->bindValue(':id', $id);
        $priceStmt->execute();

        $skuStmt = $this->db->prepare("DELETE FROM product_skus WHERE product_id = :id");
        $skuStmt->bindValue(':id', $id);
        $skuStmt->execute();

        $stmt = $this->db->prepare("DELETE FROM products WHERE id = :id");
        $stmt->bindValue(':id', $id);
        $stmt->execute();
    }

    public function updateStatus(int $id, string $status): void {
        $this->invalidateReadCache();
        if (!in_array($status, ['active', 'inactive', 'draft'], true)) {
            return;
        }

        $stmt = $this->db->prepare("UPDATE products SET status = :status, updated_at = :updated_at WHERE id = :id AND deleted_at IS NULL");
        $stmt->bindValue(':status', $status);
        $stmt->bindValue(':updated_at', gmdate('c'));
        $stmt->bindValue(':id', $id);
        $stmt->execute();
    }

    public function bulkUpdateStatus(array $ids, string $status): void {
        $this->invalidateReadCache();
        foreach ($this->normalizeIds($ids) as $id) {
            $this->updateStatus($id, $status);
        }
    }

    public function bulkUpdateCategory(array $ids, int $categoryId): void {
        $this->invalidateReadCache();
        $categoryId = max(0, $categoryId);
        $now = gmdate('c');
        foreach ($this->normalizeIds($ids) as $id) {
            $stmt = $this->db->prepare("UPDATE products SET category_id = :cid, updated_at = :updated_at WHERE id = :id AND deleted_at IS NULL");
            $stmt->bindValue(':cid', $categoryId, SQLITE3_INTEGER);
            $stmt->bindValue(':updated_at', $now, SQLITE3_TEXT);
            $stmt->bindValue(':id', $id, SQLITE3_INTEGER);
            $stmt->execute();
        }
    }

    public function bulkSoftDelete(array $ids): void {
        $this->invalidateReadCache();
        foreach ($this->normalizeIds($ids) as $id) {
            $this->softDelete($id);
        }
    }

    public function bulkRestore(array $ids): void {
        $this->invalidateReadCache();
        foreach ($this->normalizeIds($ids) as $id) {
            $this->restore($id);
        }
    }

    public function bulkPermanentDelete(array $ids): void {
        $this->invalidateReadCache();
        foreach ($this->normalizeIds($ids) as $id) {
            $this->permanentDelete($id);
        }
    }

    public function getPrices(int $productId): array {
        return $this->fetchAll("SELECT * FROM product_prices WHERE product_id = :pid ORDER BY min_qty ASC, id ASC", [':pid' => $productId]);
    }

    public function savePrices(int $productId, array $tiers): void {
        $this->invalidateReadCache();
        \App\Core\Transaction::run($this->db, function () use ($productId, $tiers): void {
            $delete = $this->db->prepare("DELETE FROM product_prices WHERE product_id = :pid");
            $delete->bindValue(':pid', $productId);
            if ($delete->execute() === false) {
                throw new \RuntimeException('无法清除阶梯价格：' . $this->db->lastErrorMsg());
            }

            foreach ($tiers as $tier) {
                $stmt = $this->db->prepare("INSERT INTO product_prices (product_id, min_qty, max_qty, price, currency, created_at)
                    VALUES (:pid, :min, :max, :p, :c, :t)");
                $stmt->bindValue(':pid', $productId);
                $stmt->bindValue(':min', (int)$tier['min_qty']);
                $stmt->bindValue(':max', $tier['max_qty'] ? (int)$tier['max_qty'] : null);
                $stmt->bindValue(':p', (float)$tier['price']);
                $stmt->bindValue(':c', 'USD');
                $stmt->bindValue(':t', gmdate('c'));
                if ($stmt->execute() === false) {
                    throw new \RuntimeException('无法保存阶梯价格：' . $this->db->lastErrorMsg());
                }
            }
        });
    }

    public function getSkus(int $productId, bool $includeDeleted = false): array {
        $query = "SELECT * FROM product_skus WHERE product_id = :pid";
        if (!$includeDeleted) {
            $query .= " AND deleted_at IS NULL";
        }
        return $this->fetchAll($query . " ORDER BY sort_order ASC, id ASC", [':pid' => $productId]);
    }

    /**
     * Resolve a stable SKU reference for cart and inventory plugins.
     * Archived rows are hidden by default but remain addressable for audits.
     */
    public function getSkuById(int $skuId, bool $includeDeleted = false): ?array {
        $query = "SELECT * FROM product_skus WHERE id = :id";
        if (!$includeDeleted) {
            $query .= " AND deleted_at IS NULL";
        }
        return $this->fetchOne($query, [':id' => $skuId]);
    }

    public function saveSkus(int $productId, array $skus): void {
        $this->invalidateReadCache();
        // A savepoint also works inside an enclosing product/price transaction.
        $savepoint = 'product_skus_' . bin2hex(random_bytes(6));
        if (!$this->db->exec('SAVEPOINT ' . $savepoint)) {
            throw new \RuntimeException('无法开始保存 SKU：' . $this->db->lastErrorMsg());
        }

        try {
            $now = gmdate('c');
            $submittedIds = [];

            // Mark the previous active set first, then reactivate submitted rows.
            // The transaction keeps this invisible to other requests until commit.
            $archive = $this->db->prepare("UPDATE product_skus
                SET deleted_at = :deleted, updated_at = :updated
                WHERE product_id = :pid AND deleted_at IS NULL");
            $archive->bindValue(':pid', $productId, SQLITE3_INTEGER);
            $archive->bindValue(':deleted', $now, SQLITE3_TEXT);
            $archive->bindValue(':updated', $now, SQLITE3_TEXT);
            if ($archive->execute() === false) {
                throw new \RuntimeException('无法归档 SKU：' . $this->db->lastErrorMsg());
            }

            foreach ($skus as $index => $sku) {
                $skuId = max(0, (int)($sku['id'] ?? 0));
                if ($skuId > 0) {
                    if (isset($submittedIds[$skuId])) {
                        throw new \InvalidArgumentException('不能重复提交同一个 SKU');
                    }

                    $stmt = $this->db->prepare("UPDATE product_skus
                        SET sku_name = :name, min_qty = :min, price = :price, sort_order = :sort,
                            deleted_at = NULL, updated_at = :updated
                        WHERE id = :id AND product_id = :pid");
                    $stmt->bindValue(':id', $skuId, SQLITE3_INTEGER);
                    $stmt->bindValue(':pid', $productId, SQLITE3_INTEGER);
                    $stmt->bindValue(':name', (string)$sku['sku_name'], SQLITE3_TEXT);
                    $stmt->bindValue(':min', (int)$sku['min_qty'], SQLITE3_INTEGER);
                    $stmt->bindValue(':price', (float)$sku['price'], SQLITE3_FLOAT);
                    $stmt->bindValue(':sort', (int)($sku['sort_order'] ?? $index), SQLITE3_INTEGER);
                    $stmt->bindValue(':updated', $now, SQLITE3_TEXT);
                    if ($stmt->execute() === false || $this->db->changes() !== 1) {
                        throw new \InvalidArgumentException('SKU 不存在或不属于当前产品');
                    }
                    $submittedIds[$skuId] = true;
                    continue;
                }

                $stmt = $this->db->prepare("INSERT INTO product_skus (product_id, sku_name, min_qty, price, sort_order, created_at, updated_at, deleted_at)
                    VALUES (:pid, :name, :min, :price, :sort, :created, :updated, NULL)");
                $stmt->bindValue(':pid', $productId, SQLITE3_INTEGER);
                $stmt->bindValue(':name', (string)$sku['sku_name'], SQLITE3_TEXT);
                $stmt->bindValue(':min', (int)$sku['min_qty'], SQLITE3_INTEGER);
                $stmt->bindValue(':price', (float)$sku['price'], SQLITE3_FLOAT);
                $stmt->bindValue(':sort', (int)($sku['sort_order'] ?? $index), SQLITE3_INTEGER);
                $stmt->bindValue(':created', $now, SQLITE3_TEXT);
                $stmt->bindValue(':updated', $now, SQLITE3_TEXT);
                if ($stmt->execute() === false) {
                    throw new \RuntimeException('无法创建 SKU：' . $this->db->lastErrorMsg());
                }
            }

            if (!$this->db->exec('RELEASE SAVEPOINT ' . $savepoint)) {
                throw new \RuntimeException('无法完成 SKU 保存：' . $this->db->lastErrorMsg());
            }
        } catch (\Throwable $e) {
            $this->db->exec('ROLLBACK TO SAVEPOINT ' . $savepoint);
            $this->db->exec('RELEASE SAVEPOINT ' . $savepoint);
            throw $e;
        }
    }

    private function bindNullableFloat(\SQLite3Stmt $stmt, string $name, mixed $value): void {
        if ($value === null || $value === '') {
            $stmt->bindValue($name, null, SQLITE3_NULL);
            return;
        }

        $stmt->bindValue($name, (float)$value, SQLITE3_FLOAT);
    }

    public function getByCategory(int $categoryId, int $limit = 0, bool $includeDescendants = false): array {
        [$from, $params] = $this->listQuery(true, $categoryId, $includeDescendants);
        $query = $this->listSelect() . $from . ' ORDER BY products.id DESC';
        if ($limit > 0) $query .= " LIMIT $limit";
        return $this->withCovers($this->fetchAll($query, $params));
    }

    public function getLatest(int $limit = 6): array {
        $query = "SELECT products.*, product_categories.name AS category_name, product_categories.slug AS category_slug
            FROM products LEFT JOIN product_categories ON product_categories.id = products.category_id
            WHERE products.status = 'active' AND products.deleted_at IS NULL
            ORDER BY products.id DESC
            LIMIT :limit";
        $items = $this->fetchAll($query, [':limit' => $limit]);
        return $this->withCovers($items);
    }

    public function getFeatured(int $limit = 6): array {
        $query = "SELECT products.*, product_categories.name AS category_name, product_categories.slug AS category_slug
            FROM products LEFT JOIN product_categories ON product_categories.id = products.category_id
            WHERE products.status = 'active' AND products.deleted_at IS NULL AND products.images_json IS NOT NULL AND products.images_json != '' AND products.images_json != '[]'
            ORDER BY products.id DESC
            LIMIT :limit";
        $items = $this->fetchAll($query, [':limit' => $limit]);
        return $this->withCovers($items);
    }

    public function searchForSelector(array $filters = []): array {
        // Selector never includes trash and defaults to active, matching its existing API.
        $filters['trash'] = false;
        $filters['status'] = $filters['status'] ?? 'active';
        $filters['sort'] = 'latest';
        [$from, $params, $order] = $this->adminQuery($filters);
        return $this->productPage($from, $params, $order, (int)($filters['page'] ?? 1), (int)($filters['per_page'] ?? 12), 60);
    }

    private function buildAdminWhere(array $filters): array {
        $where = [];
        $params = [];

        if (!empty($filters['trash'])) {
            $where[] = 'products.deleted_at IS NOT NULL';
        } else {
            $where[] = 'products.deleted_at IS NULL';
        }

        $search = trim((string)($filters['q'] ?? ''));
        if ($search !== '') {
            $where[] = "(products.title LIKE :q OR products.slug LIKE :q OR products.summary LIKE :q OR products.product_type LIKE :q OR products.vendor LIKE :q OR products.tags LIKE :q)";
            $params[':q'] = '%' . $search . '%';
        }

        $status = (string)($filters['status'] ?? '');
        if (!empty($filters['trash'])) {
            $status = '';
        }
        if ($status === 'inactive') {
            $where[] = "products.status IN ('inactive', 'archived')";
        } elseif (in_array($status, ['active', 'draft', 'archived'], true)) {
            $where[] = 'products.status = :status';
            $params[':status'] = $status;
        }

        $categoryId = (int)($filters['category_id'] ?? 0);
        if ($categoryId > 0) {
            $where[] = 'products.category_id = :category_id';
            $params[':category_id'] = $categoryId;
        }

        return [$where, $params];
    }

    private function withCovers(array $items): array {
        foreach ($items as &$item) {
            $images = json_decode((string)($item['images_json'] ?? '[]'), true);
            $item['cover'] = is_array($images) ? (string)($images[0] ?? '') : '';
        }
        unset($item);
        return $items;
    }

    private function normalizeIds(array $ids): array {
        $normalized = [];
        foreach ($ids as $id) {
            $id = (int)$id;
            if ($id > 0) {
                $normalized[] = $id;
            }
        }
        return array_values(array_unique($normalized));
    }
}
