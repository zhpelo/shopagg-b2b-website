<?php
declare(strict_types=1);

return new class {
    public function up(SQLite3 $db): void {
        $columns = $db->query('PRAGMA table_info(media_files)');
        $hasMtime = false;
        while ($column = $columns->fetchArray(SQLITE3_ASSOC)) {
            if ($column['name'] === 'file_mtime') $hasMtime = true;
        }
        if (!$hasMtime && !$db->exec('ALTER TABLE media_files ADD COLUMN file_mtime INTEGER NOT NULL DEFAULT 0')) {
            throw new RuntimeException('无法升级媒体索引');
        }
        if (!$db->exec("CREATE TABLE IF NOT EXISTS media_directories (
            directory TEXT PRIMARY KEY,
            parent_directory TEXT NOT NULL,
            name TEXT NOT NULL,
            modified_at INTEGER NOT NULL
        );
        CREATE INDEX IF NOT EXISTS idx_media_directories_parent ON media_directories(parent_directory);
        CREATE TABLE IF NOT EXISTS media_index_state (
            id INTEGER PRIMARY KEY CHECK (id = 1),
            initialized_at TEXT NOT NULL
        );")) {
            throw new RuntimeException('无法创建媒体索引状态表');
        }
    }

    public function down(SQLite3 $db): void {
        $db->exec('DROP TABLE IF EXISTS media_index_state; DROP TABLE IF EXISTS media_directories;');
        // Keep the additive file_mtime column so older media readers remain compatible.
    }
};
