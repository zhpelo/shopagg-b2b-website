<?php
declare(strict_types=1);

namespace App\Core;

use SQLite3;

final class Transaction {
    /** Savepoints also compose with callers that already own a transaction. */
    public static function run(SQLite3 $db, callable $operation): mixed {
        $savepoint = 'shopagg_' . bin2hex(random_bytes(8));
        if (!$db->exec('SAVEPOINT ' . $savepoint)) {
            throw new \RuntimeException('无法开始数据库事务：' . $db->lastErrorMsg());
        }

        try {
            $result = $operation();
            if (!$db->exec('RELEASE SAVEPOINT ' . $savepoint)) {
                throw new \RuntimeException('无法提交数据库事务：' . $db->lastErrorMsg());
            }
            return $result;
        } catch (\Throwable $error) {
            try {
                if (!$db->exec('ROLLBACK TO SAVEPOINT ' . $savepoint)
                    || !$db->exec('RELEASE SAVEPOINT ' . $savepoint)) {
                    throw new \RuntimeException($db->lastErrorMsg());
                }
            } catch (\Throwable $rollbackError) {
                throw new \RuntimeException('数据库事务回滚失败：' . $rollbackError->getMessage(), 0, $error);
            }
            throw $error;
        } finally {
            // Reads performed inside a savepoint must not survive commit or rollback.
            RequestCache::forgetDatabase($db);
        }
    }
}
