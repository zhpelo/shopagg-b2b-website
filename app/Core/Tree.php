<?php
declare(strict_types=1);

namespace App\Core;

final class Tree {
    /** Group once, retain input ordering and each caller's leaf/level shape. */
    public static function build(array $items, int $parentId = 0, bool $withLevel = false, bool $emptyChildren = false, int $level = 0): array {
        $grouped = [];
        foreach ($items as $item) $grouped[(int)($item['parent_id'] ?? 0)][] = $item;
        $ancestors = [];
        $visit = static function (int $parent, int $depth) use (&$visit, &$ancestors, $grouped, $withLevel, $emptyChildren): array {
            $tree = [];
            foreach ($grouped[$parent] ?? [] as $item) {
                $id = (int)$item['id'];
                if (isset($ancestors[$id])) continue;
                $ancestors[$id] = true;
                $children = $visit($id, $depth + 1);
                unset($ancestors[$id]);
                if ($withLevel) $item['level'] = $depth;
                if ($children || $emptyChildren) $item['children'] = $children;
                $tree[] = $item;
            }
            return $tree;
        };
        return $visit($parentId, $level);
    }
}
