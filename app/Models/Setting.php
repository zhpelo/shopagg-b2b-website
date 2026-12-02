<?php
declare(strict_types=1);

namespace App\Models;

class Setting extends BaseModel {
    public function setMany(array $values): void {
        \App\Core\Transaction::run($this->db, function () use ($values): void {
            foreach ($values as $key => $value) {
                $this->set((string)$key, $value);
            }
        });
    }

    public function get(string $key, string $default = ''): string {
        return $this->getAll()[$key] ?? $default;
    }

    public function set(string $key, string $value): void {
        $this->invalidateReadCache();
        $stmt = $this->db->prepare("INSERT INTO settings (key, value) VALUES (:k, :v)
            ON CONFLICT(key) DO UPDATE SET value = excluded.value");
        $stmt->bindValue(':k', $key);
        $stmt->bindValue(':v', $value);
        if ($stmt->execute() === false) {
            throw new \RuntimeException('保存设置失败：' . $this->db->lastErrorMsg());
        }
    }

    public function getAll(): array {
        return \App\Core\RequestCache::database($this->db, 'settings', function (): array {
            $list = [];
            foreach ($this->fetchAll('SELECT * FROM settings') as $row) $list[$row['key']] = $row['value'];
            return $list;
        });
    }
}

