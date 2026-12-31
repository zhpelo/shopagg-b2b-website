<?php
declare(strict_types=1);

namespace App\Models;

class Inquiry extends BaseModel {
    public function getList(array $params = []): array {
        [$from, $bindings] = $this->listQuery($params);
        return $this->fetchAll('SELECT inquiries.*, products.title AS product_title' . $from . ' ORDER BY inquiries.id DESC', $bindings);
    }

    public function getPage(array $params = [], int $page = 1, int $perPage = 20): array {
        [$from, $bindings] = $this->listQuery($params);
        return $this->fetchPage('SELECT inquiries.*, products.title AS product_title' . $from . ' ORDER BY inquiries.id DESC',
            'SELECT COUNT(*) AS total' . $from, $bindings, $page, $perPage);
    }

    private function listQuery(array $params): array {
        $from = ' FROM inquiries LEFT JOIN products ON products.id = inquiries.product_id';
        $where = [];
        $bindings = [];
        if (!empty($params['status'])) {
            $where[] = 'inquiries.status = :status';
            $bindings[':status'] = (string)$params['status'];
        }
        $q = trim((string)($params['q'] ?? ''));
        if ($q !== '') {
            $where[] = '(inquiries.name LIKE :q OR inquiries.email LIKE :q OR inquiries.company LIKE :q OR inquiries.phone LIKE :q OR inquiries.message LIKE :q OR COALESCE(products.title, \'\') LIKE :q)';
            $bindings[':q'] = '%' . $q . '%';
        }
        if ($where !== []) {
            $from .= ' WHERE ' . implode(' AND ', $where);
        }
        return [$from, $bindings];
    }

    public function getById(int $id): ?array {
        return $this->fetchOne("SELECT inquiries.*, products.title AS product_title 
            FROM inquiries LEFT JOIN products ON products.id = inquiries.product_id 
            WHERE inquiries.id = :id", [':id' => $id]);
    }

    public function updateStatus(int $id, string $status): void {
        $stmt = $this->db->prepare("UPDATE inquiries SET status = :s WHERE id = :id");
        $stmt->bindValue(':s', $status);
        $stmt->bindValue(':id', $id);
        $stmt->execute();
    }

    public function create(array $data): int {
        $stmt = $this->db->prepare("INSERT INTO inquiries (product_id, name, email, company, phone, message, quantity, ip, user_agent, source_url, created_at, status) 
            VALUES (:pid, :n, :e, :c, :p, :m, :q, :ip, :ua, :url, :t, 'pending')");
        $stmt->bindValue(':pid', (int)($data['product_id'] ?? 0));
        $stmt->bindValue(':n', $data['name']);
        $stmt->bindValue(':e', $data['email']);
        $stmt->bindValue(':c', $data['company'] ?? '');
        $stmt->bindValue(':p', $data['phone'] ?? '');
        $stmt->bindValue(':m', $data['message'] ?? '');
        $stmt->bindValue(':q', $data['quantity'] ?? '');
        $stmt->bindValue(':ip', $data['ip'] ?? '');
        $stmt->bindValue(':ua', $data['user_agent'] ?? '');
        $stmt->bindValue(':url', $data['source_url'] ?? '');
        $stmt->bindValue(':t', gmdate('c'));
        $stmt->execute();
        return $this->db->lastInsertRowID();
    }

    public function delete(int $id): void {
        $stmt = $this->db->prepare("DELETE FROM inquiries WHERE id = :id");
        $stmt->bindValue(':id', $id);
        $stmt->execute();
    }

    public function bulkUpdateStatus(array $ids, string $status): int {
        if (!in_array($status, ['pending', 'contacted', 'quoted', 'closed'], true)) {
            return 0;
        }
        $count = 0;
        foreach ($this->normalizeIds($ids) as $id) {
            $this->updateStatus($id, $status);
            $count++;
        }
        return $count;
    }

    public function bulkDelete(array $ids): int {
        $count = 0;
        foreach ($this->normalizeIds($ids) as $id) {
            $this->delete($id);
            $count++;
        }
        return $count;
    }

    private function normalizeIds(array $ids): array {
        $normalized = [];
        foreach ($ids as $raw) {
            $id = (int)$raw;
            if ($id > 0) $normalized[$id] = $id;
        }
        return array_values($normalized);
    }
}
