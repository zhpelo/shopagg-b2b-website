<?php
declare(strict_types=1);

namespace App\Models;

class PostModel extends BaseModel {
    public function getList(int $limit = 0, bool $activeOnly = false, string $type = 'post'): array {
        [$from, $params] = $this->listQuery($activeOnly, $type);
        $query = 'SELECT posts.*, product_categories.name AS category_name' . $from . ' ORDER BY posts.id DESC';
        if ($limit > 0) $query .= " LIMIT $limit";
        return $this->fetchAll($query, $params);
    }

    public function getPage(int $page = 1, int $perPage = 20, bool $activeOnly = false, string $type = 'post', ?int $categoryId = null): array {
        [$from, $params] = $this->listQuery($activeOnly, $type, $categoryId);
        return $this->fetchPage('SELECT posts.*, product_categories.name AS category_name' . $from . ' ORDER BY posts.id DESC',
            'SELECT COUNT(*) AS total' . $from, $params, $page, $perPage);
    }

    private function listQuery(bool $activeOnly, string $type, ?int $categoryId = null): array {
        $params = [':post_type' => $this->normalizeType($type)];
        $from = " FROM posts LEFT JOIN product_categories ON product_categories.id = posts.category_id AND product_categories.type = 'post'
            WHERE posts.post_type = :post_type";
        if ($activeOnly) $from .= " AND posts.status = 'active'";
        if ($categoryId !== null) {
            $from .= ' AND posts.category_id = :category_id';
            $params[':category_id'] = $categoryId;
        }
        return [$from, $params];
    }

    public function getById(int $id, ?string $type = 'post'): ?array {
        $params = [':id' => $id];
        $query = "SELECT posts.*, product_categories.name AS category_name
            FROM posts
            LEFT JOIN product_categories ON product_categories.id = posts.category_id AND product_categories.type = 'post'
            WHERE posts.id = :id";
        if ($type !== null) {
            $query .= " AND posts.post_type = :post_type";
            $params[':post_type'] = $this->normalizeType($type);
        }
        return $this->fetchOne($query, $params);
    }

    public function create(array $data): int {
        $this->invalidateReadCache();
        $data['slug'] = ensure_unique_slug($this->db, 'posts', (string)($data['slug'] ?? ''));
        $stmt = $this->db->prepare("
            INSERT INTO posts (
                title, slug, post_type, summary, content, cover, category_id, status,
                seo_title, seo_keywords, seo_description, created_at, updated_at
            ) VALUES (
                :title, :slug, :post_type, :summary, :content, :cover, :category_id, :status,
                :seo_title, :seo_keywords, :seo_description, :created_at, :updated_at
            )
        ");
        $stmt->bindValue(':title', $data['title']);
        $stmt->bindValue(':slug', $data['slug']);
        $stmt->bindValue(':post_type', $this->normalizeType((string)($data['post_type'] ?? 'post')));
        $stmt->bindValue(':summary', $data['summary']);
        $stmt->bindValue(':content', $data['content']);
        $stmt->bindValue(':cover', $data['cover'] ?? '');
        $stmt->bindValue(':category_id', (int)($data['category_id'] ?? 0));
        $stmt->bindValue(':status', $data['status'] ?? 'active');
        $stmt->bindValue(':seo_title', $data['seo_title'] ?? '');
        $stmt->bindValue(':seo_keywords', $data['seo_keywords'] ?? '');
        $stmt->bindValue(':seo_description', $data['seo_description'] ?? '');
        $stmt->bindValue(':created_at', gmdate('c'));
        $stmt->bindValue(':updated_at', gmdate('c'));
        if ($stmt->execute() === false) {
            throw new \RuntimeException('创建内容失败：' . $this->db->lastErrorMsg());
        }

        $contentId = (int)$this->db->lastInsertRowID();
        if ($contentId <= 0) {
            throw new \RuntimeException('创建内容失败：未获取到新内容 ID');
        }
        return $contentId;
    }

    public function update(int $id, array $data, ?string $type = 'post'): void {
        $this->invalidateReadCache();
        $data['slug'] = ensure_unique_slug($this->db, 'posts', (string)($data['slug'] ?? ''), $id);
        $query = "UPDATE posts SET
            title = :title,
            slug = :slug,
            summary = :summary,
            content = :content,
            cover = :cover,
            category_id = :category_id,
            status = :status,
            seo_title = :seo_title,
            seo_keywords = :seo_keywords,
            seo_description = :seo_description,
            updated_at = :updated_at
            WHERE id = :id";
        if ($type !== null) {
            $query .= " AND post_type = :post_type";
        }

        $stmt = $this->db->prepare($query);
        $stmt->bindValue(':title', $data['title']);
        $stmt->bindValue(':slug', $data['slug']);
        $stmt->bindValue(':summary', $data['summary']);
        $stmt->bindValue(':content', $data['content']);
        $stmt->bindValue(':cover', $data['cover'] ?? '');
        $stmt->bindValue(':category_id', (int)($data['category_id'] ?? 0));
        $stmt->bindValue(':status', $data['status'] ?? 'active');
        $stmt->bindValue(':seo_title', $data['seo_title'] ?? '');
        $stmt->bindValue(':seo_keywords', $data['seo_keywords'] ?? '');
        $stmt->bindValue(':seo_description', $data['seo_description'] ?? '');
        $stmt->bindValue(':updated_at', gmdate('c'));
        $stmt->bindValue(':id', $id);
        if ($type !== null) {
            $stmt->bindValue(':post_type', $this->normalizeType($type));
        }
        if ($stmt->execute() === false) {
            throw new \RuntimeException('更新内容失败：' . $this->db->lastErrorMsg());
        }
    }

    public function getBySlug(string $slug, string $type = 'post'): ?array {
        return $this->fetchOne("SELECT posts.*, product_categories.name AS category_name
            FROM posts
            LEFT JOIN product_categories ON product_categories.id = posts.category_id AND product_categories.type = 'post'
            WHERE posts.slug = :slug AND posts.post_type = :post_type", [
            ':slug' => $slug,
            ':post_type' => $this->normalizeType($type),
        ]);
    }

    public function getPreviousActive(array $item, string $type = 'post'): ?array {
        return $this->fetchOne("SELECT posts.*, product_categories.name AS category_name
            FROM posts
            LEFT JOIN product_categories ON product_categories.id = posts.category_id AND product_categories.type = 'post'
            WHERE posts.post_type = :post_type
              AND posts.status = 'active'
              AND (posts.created_at < :created_at OR (posts.created_at = :created_at AND posts.id < :id))
            ORDER BY posts.created_at DESC, posts.id DESC
            LIMIT 1", [
            ':post_type' => $this->normalizeType($type),
            ':created_at' => (string)($item['created_at'] ?? ''),
            ':id' => (int)($item['id'] ?? 0),
        ]);
    }

    public function getNextActive(array $item, string $type = 'post'): ?array {
        return $this->fetchOne("SELECT posts.*, product_categories.name AS category_name
            FROM posts
            LEFT JOIN product_categories ON product_categories.id = posts.category_id AND product_categories.type = 'post'
            WHERE posts.post_type = :post_type
              AND posts.status = 'active'
              AND (posts.created_at > :created_at OR (posts.created_at = :created_at AND posts.id > :id))
            ORDER BY posts.created_at ASC, posts.id ASC
            LIMIT 1", [
            ':post_type' => $this->normalizeType($type),
            ':created_at' => (string)($item['created_at'] ?? ''),
            ':id' => (int)($item['id'] ?? 0),
        ]);
    }

    public function getRecommended(array $item, int $limit = 3, string $type = 'post'): array {
        $limit = max(1, min($limit, 12));
        $postType = $this->normalizeType($type);
        $currentId = (int)($item['id'] ?? 0);
        $categoryId = (int)($item['category_id'] ?? 0);
        $recommended = [];

        if ($categoryId > 0) {
            $recommended = $this->fetchAll("SELECT posts.*, product_categories.name AS category_name
                FROM posts
                LEFT JOIN product_categories ON product_categories.id = posts.category_id AND product_categories.type = 'post'
                WHERE posts.post_type = :post_type
                  AND posts.status = 'active'
                  AND posts.id != :id
                  AND posts.category_id = :category_id
                ORDER BY posts.created_at DESC, posts.id DESC
                LIMIT {$limit}", [
                ':post_type' => $postType,
                ':id' => $currentId,
                ':category_id' => $categoryId,
            ]);
        }

        if (count($recommended) < $limit) {
            $excludeIds = array_merge([$currentId], array_map(static fn($post) => (int)$post['id'], $recommended));
            $placeholders = [];
            $params = [':post_type' => $postType];
            foreach ($excludeIds as $index => $id) {
                $placeholder = ':exclude_' . $index;
                $placeholders[] = $placeholder;
                $params[$placeholder] = $id;
            }

            $remaining = $limit - count($recommended);
            $fallback = $this->fetchAll("SELECT posts.*, product_categories.name AS category_name
                FROM posts
                LEFT JOIN product_categories ON product_categories.id = posts.category_id AND product_categories.type = 'post'
                WHERE posts.post_type = :post_type
                  AND posts.status = 'active'
                  AND posts.id NOT IN (" . implode(', ', $placeholders) . ")
                ORDER BY posts.created_at DESC, posts.id DESC
                LIMIT {$remaining}", $params);
            $recommended = array_merge($recommended, $fallback);
        }

        return $recommended;
    }

    public function delete(int $id, ?string $type = 'post'): void {
        $this->invalidateReadCache();
        $query = "DELETE FROM posts WHERE id = :id";
        if ($type !== null) {
            $query .= " AND post_type = :post_type";
        }
        $stmt = $this->db->prepare($query);
        $stmt->bindValue(':id', $id);
        if ($type !== null) {
            $stmt->bindValue(':post_type', $this->normalizeType($type));
        }
        $stmt->execute();
    }

    public function getByCategory(int $categoryId, int $limit = 0, string $type = 'post'): array {
        [$from, $params] = $this->listQuery(true, $type, $categoryId);
        $query = 'SELECT posts.*, product_categories.name AS category_name' . $from . ' ORDER BY posts.id DESC';
        if ($limit > 0) $query .= " LIMIT $limit";
        return $this->fetchAll($query, $params);
    }

    private function normalizeType(string $type): string {
        $allowed = ['post', 'case', 'page'];
        return in_array($type, $allowed, true) ? $type : 'post';
    }
}
