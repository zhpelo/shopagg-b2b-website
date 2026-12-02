<?php
declare(strict_types=1);

namespace App\Models;

use App\Core\Database;
use SQLite3;

/**
 * 菜单模型
 * 
 * 管理菜单和菜单项的增删改查，支持多级菜单
 */
class Menu {
    private SQLite3 $db;

    public function __construct() {
        $this->db = Database::getInstance();
    }

    public function createWithItems(array $data, ?array $items = null): int {
        return \App\Core\Transaction::run($this->db, function () use ($data, $items): int {
            $id = $this->create($data);
            $processedIds = [];
            if ($items !== null) $this->saveItemTree($id, $items, 0, $processedIds);
            return $id;
        });
    }

    /** A null tree saves only the menu metadata, as on the existing edit endpoint. */
    public function saveWithItems(int $id, array $data, ?array $items): void {
        \App\Core\Transaction::run($this->db, function () use ($id, $data, $items): void {
            $this->update($id, $data);
            if ($items === null) return;

            $existingIds = array_column($this->getItems($id), 'id');
            $processedIds = [];
            $this->saveItemTree($id, $items, 0, $processedIds);
            foreach ($existingIds as $existingId) {
                if (!isset($processedIds[(int)$existingId])) {
                    $this->deleteItem((int)$existingId);
                }
            }
        });
    }

    private function saveItemTree(int $menuId, array $items, int $parentId, array &$processedIds): void {
        foreach ($items as $sortOrder => $item) {
            if (!is_array($item)) throw new \RuntimeException('菜单项格式无效');
            $title = trim((string)($item['title'] ?? ''));
            $url = trim((string)($item['url'] ?? ''));
            if ($title === '' || $url === '') continue;

            $data = [
                'title' => $title, 'url' => $url,
                'target' => $item['target'] ?? '_self',
                'css_class' => $item['css_class'] ?? '',
                'sort_order' => $sortOrder, 'parent_id' => $parentId,
            ];
            $itemId = (int)($item['id'] ?? 0);
            if ($itemId > 0) {
                $existing = $this->getItemById($itemId);
                if (!$existing || (int)$existing['menu_id'] !== $menuId || isset($processedIds[$itemId])) {
                    throw new \RuntimeException('菜单项不存在、重复或不属于当前菜单');
                }
                $this->updateItem($itemId, $data);
            } else {
                $itemId = $this->addItem($menuId, $data);
            }
            $processedIds[$itemId] = true;
            if (!empty($item['children'])) {
                if (!is_array($item['children'])) throw new \RuntimeException('子菜单项格式无效');
                $this->saveItemTree($menuId, $item['children'], $itemId, $processedIds);
            }
        }
    }

    /**
     * 获取所有菜单
     */
    public function getAll(): array {
        $result = $this->db->query("SELECT * FROM menus ORDER BY sort_order ASC, id DESC");
        $menus = [];
        while ($row = $result->fetchArray(SQLITE3_ASSOC)) {
            $menus[] = $row;
        }
        return $menus;
    }

    /** List counts use the same active-item rule as getItems(), in one query. */
    public function getAllWithItemCounts(): array {
        $result = $this->db->query("SELECT menus.*, COALESCE(counts.item_count, 0) AS item_count
            FROM menus
            LEFT JOIN (SELECT menu_id, COUNT(*) AS item_count FROM menu_items
                WHERE status = 'active' GROUP BY menu_id) AS counts ON counts.menu_id = menus.id
            ORDER BY menus.sort_order ASC, menus.id DESC");
        $items = [];
        while ($row = $result->fetchArray(SQLITE3_ASSOC)) $items[] = $row;
        return $items;
    }

    /** 根据 ID 获取菜单。 */
    public function getById(int $id): ?array {
        $stmt = $this->db->prepare("SELECT * FROM menus WHERE id = :id");
        $stmt->bindValue(':id', $id, SQLITE3_INTEGER);
        $result = $stmt->execute();
        $row = $result->fetchArray(SQLITE3_ASSOC);
        return $row ?: null;
    }

    /**
     * 根据slug获取菜单
     */
    public function getBySlug(string $slug): ?array {
        $stmt = $this->db->prepare("SELECT * FROM menus WHERE slug = :slug");
        $stmt->bindValue(':slug', $slug, SQLITE3_TEXT);
        $result = $stmt->execute();
        $row = $result->fetchArray(SQLITE3_ASSOC);
        return $row ?: null;
    }

    /**
     * 获取菜单及其所有菜单项（树形结构）
     */
    public function getWithItems(int $id, bool $tree = true): ?array {
        $menu = $this->getById($id);
        if (!$menu) {
            return null;
        }
        
        $items = $this->getItems($id);
        
        if ($tree) {
            $menu['items'] = $this->buildTree($items);
        } else {
            $menu['items'] = $items;
        }
        
        return $menu;
    }

    /**
     * 根据slug获取菜单及其菜单项
     */
    public function getBySlugWithItems(string $slug, bool $tree = true): ?array {
        $menu = $this->getBySlug($slug);
        if (!$menu) {
            return null;
        }
        
        $items = $this->getItems((int)$menu['id']);
        
        if ($tree) {
            $menu['items'] = $this->buildTree($items);
        } else {
            $menu['items'] = $items;
        }
        
        return $menu;
    }

    /**
     * 获取菜单的所有菜单项（扁平结构）
     */
    public function getItems(int $menuId): array {
        $stmt = $this->db->prepare("SELECT * FROM menu_items WHERE menu_id = :menu_id AND status = 'active' ORDER BY sort_order ASC, id ASC");
        $stmt->bindValue(':menu_id', $menuId, SQLITE3_INTEGER);
        $result = $stmt->execute();
        $items = [];
        while ($row = $result->fetchArray(SQLITE3_ASSOC)) {
            $items[] = $row;
        }
        return $items;
    }

    /**
     * 构建菜单树形结构
     */
    private function buildTree(array $items, int $parentId = 0): array {
        return \App\Core\Tree::build($items, $parentId);
    }

    /**
     * 创建菜单
     */
    public function create(array $data): int {
        \App\Core\RequestCache::forgetDatabase($this->db);
        $data['slug'] = ensure_unique_slug($this->db, 'menus', (string)($data['slug'] ?? ''));
        $stmt = $this->db->prepare("INSERT INTO menus (name, slug, description, status, sort_order) VALUES (:name, :slug, :description, :status, :sort_order)");
        $stmt->bindValue(':name', $data['name'], SQLITE3_TEXT);
        $stmt->bindValue(':slug', $data['slug'], SQLITE3_TEXT);
        $stmt->bindValue(':description', $data['description'] ?? '', SQLITE3_TEXT);
        $stmt->bindValue(':status', $data['status'] ?? 'active', SQLITE3_TEXT);
        $stmt->bindValue(':sort_order', $data['sort_order'] ?? 0, SQLITE3_INTEGER);
        if ($stmt->execute() === false) {
            throw new \RuntimeException('创建菜单失败：' . $this->db->lastErrorMsg());
        }

        $menuId = (int)$this->db->lastInsertRowID();
        if ($menuId <= 0) {
            throw new \RuntimeException('创建菜单失败：未获取到新菜单 ID');
        }
        return $menuId;
    }

    /**
     * 更新菜单
     */
    public function update(int $id, array $data): void {
        \App\Core\RequestCache::forgetDatabase($this->db);
        $data['slug'] = ensure_unique_slug($this->db, 'menus', (string)($data['slug'] ?? ''), $id);
        $stmt = $this->db->prepare("UPDATE menus SET name = :name, slug = :slug, description = :description, status = :status, sort_order = :sort_order, updated_at = CURRENT_TIMESTAMP WHERE id = :id");
        $stmt->bindValue(':id', $id, SQLITE3_INTEGER);
        $stmt->bindValue(':name', $data['name'], SQLITE3_TEXT);
        $stmt->bindValue(':slug', $data['slug'], SQLITE3_TEXT);
        $stmt->bindValue(':description', $data['description'] ?? '', SQLITE3_TEXT);
        $stmt->bindValue(':status', $data['status'] ?? 'active', SQLITE3_TEXT);
        $stmt->bindValue(':sort_order', $data['sort_order'] ?? 0, SQLITE3_INTEGER);
        if ($stmt->execute() === false) {
            throw new \RuntimeException('更新菜单失败：' . $this->db->lastErrorMsg());
        }
    }

    /**
     * 删除菜单（关联的菜单项会自动删除）
     */
    public function delete(int $id): void {
        \App\Core\RequestCache::forgetDatabase($this->db);
        $stmt = $this->db->prepare("DELETE FROM menus WHERE id = :id");
        $stmt->bindValue(':id', $id, SQLITE3_INTEGER);
        if ($stmt->execute() === false) {
            throw new \RuntimeException('保存菜单数据失败：' . $this->db->lastErrorMsg());
        }
    }

    /**
     * 添加菜单项
     */
    public function addItem(int $menuId, array $data): int {
        \App\Core\RequestCache::forgetDatabase($this->db);
        $stmt = $this->db->prepare("INSERT INTO menu_items (menu_id, parent_id, title, url, target, css_class, sort_order, status) VALUES (:menu_id, :parent_id, :title, :url, :target, :css_class, :sort_order, :status)");
        $stmt->bindValue(':menu_id', $menuId, SQLITE3_INTEGER);
        $stmt->bindValue(':parent_id', $data['parent_id'] ?? 0, SQLITE3_INTEGER);
        $stmt->bindValue(':title', $data['title'], SQLITE3_TEXT);
        $stmt->bindValue(':url', $data['url'], SQLITE3_TEXT);
        $stmt->bindValue(':target', $data['target'] ?? '_self', SQLITE3_TEXT);
        $stmt->bindValue(':css_class', $data['css_class'] ?? '', SQLITE3_TEXT);
        $stmt->bindValue(':sort_order', $data['sort_order'] ?? 0, SQLITE3_INTEGER);
        $stmt->bindValue(':status', $data['status'] ?? 'active', SQLITE3_TEXT);
        if ($stmt->execute() === false) {
            throw new \RuntimeException('保存菜单数据失败：' . $this->db->lastErrorMsg());
        }
        return $this->db->lastInsertRowID();
    }

    /**
     * 更新菜单项
     */
    public function updateItem(int $itemId, array $data): void {
        \App\Core\RequestCache::forgetDatabase($this->db);
        $stmt = $this->db->prepare("UPDATE menu_items SET parent_id = :parent_id, title = :title, url = :url, target = :target, css_class = :css_class, sort_order = :sort_order, status = :status, updated_at = CURRENT_TIMESTAMP WHERE id = :id");
        $stmt->bindValue(':id', $itemId, SQLITE3_INTEGER);
        $stmt->bindValue(':parent_id', $data['parent_id'] ?? 0, SQLITE3_INTEGER);
        $stmt->bindValue(':title', $data['title'], SQLITE3_TEXT);
        $stmt->bindValue(':url', $data['url'], SQLITE3_TEXT);
        $stmt->bindValue(':target', $data['target'] ?? '_self', SQLITE3_TEXT);
        $stmt->bindValue(':css_class', $data['css_class'] ?? '', SQLITE3_TEXT);
        $stmt->bindValue(':sort_order', $data['sort_order'] ?? 0, SQLITE3_INTEGER);
        $stmt->bindValue(':status', $data['status'] ?? 'active', SQLITE3_TEXT);
        if ($stmt->execute() === false) {
            throw new \RuntimeException('保存菜单数据失败：' . $this->db->lastErrorMsg());
        }
    }

    /**
     * 删除菜单项
     */
    public function deleteItem(int $itemId): void {
        \App\Core\RequestCache::forgetDatabase($this->db);
        // 先删除子菜单项
        $stmt = $this->db->prepare("DELETE FROM menu_items WHERE parent_id = :id");
        $stmt->bindValue(':id', $itemId, SQLITE3_INTEGER);
        if ($stmt->execute() === false) {
            throw new \RuntimeException('保存菜单数据失败：' . $this->db->lastErrorMsg());
        }
        
        // 删除当前菜单项
        $stmt = $this->db->prepare("DELETE FROM menu_items WHERE id = :id");
        $stmt->bindValue(':id', $itemId, SQLITE3_INTEGER);
        if ($stmt->execute() === false) {
            throw new \RuntimeException('保存菜单数据失败：' . $this->db->lastErrorMsg());
        }
    }

    /**
     * 删除菜单的所有菜单项
     */
    public function deleteAllItems(int $menuId): void {
        \App\Core\RequestCache::forgetDatabase($this->db);
        $stmt = $this->db->prepare("DELETE FROM menu_items WHERE menu_id = :menu_id");
        $stmt->bindValue(':menu_id', $menuId, SQLITE3_INTEGER);
        if ($stmt->execute() === false) {
            throw new \RuntimeException('保存菜单数据失败：' . $this->db->lastErrorMsg());
        }
    }

    /**
     * 根据ID获取单个菜单项
     */
    public function getItemById(int $itemId): ?array {
        $stmt = $this->db->prepare("SELECT * FROM menu_items WHERE id = :id");
        $stmt->bindValue(':id', $itemId, SQLITE3_INTEGER);
        $result = $stmt->execute();
        $row = $result->fetchArray(SQLITE3_ASSOC);
        return $row ?: null;
    }

    /**
     * 获取可作为父级的菜单项（排除自身及其子项）
     */
    public function getPotentialParents(int $menuId, ?int $excludeItemId = null): array {
        $stmt = $this->db->prepare("SELECT * FROM menu_items WHERE menu_id = :menu_id AND status = 'active' ORDER BY sort_order ASC, id ASC");
        $stmt->bindValue(':menu_id', $menuId, SQLITE3_INTEGER);
        $result = $stmt->execute();
        $items = [];
        while ($row = $result->fetchArray(SQLITE3_ASSOC)) {
            if ($excludeItemId && (int)$row['id'] === $excludeItemId) {
                continue;
            }
            $items[] = $row;
        }
        return $items;
    }
}
