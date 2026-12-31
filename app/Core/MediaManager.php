<?php
declare(strict_types=1);

namespace App\Core;

use SQLite3;
use SQLite3Result;

/**
 * 媒体文件服务
 *
 * 负责 uploads 目录管理，以及 media_files 表的索引维护。
 */
class MediaManager
{
    private const IMAGE_MIME_MAP = [
        'image/jpeg' => 'jpg',
        'image/png' => 'png',
        'image/gif' => 'gif',
        'image/webp' => 'webp',
        'image/x-icon' => 'ico',
        'image/vnd.microsoft.icon' => 'ico',
        'image/bmp' => 'bmp',
    ];

    private const VIDEO_MIME_MAP = [
        'video/mp4' => 'mp4',
        'video/webm' => 'webm',
        'video/ogg' => 'ogv',
        'video/quicktime' => 'mov',
    ];

    private const MAX_IMAGE_SIZE = 10 * 1024 * 1024;
    private const MAX_VIDEO_SIZE = 50 * 1024 * 1024;

    private string $rootDir;
    private SQLite3 $db;
    private bool $indexSynchronized = false;
    /** @var resource|null Reentrant across media services used by upload hooks. */
    private static $indexLock = null;

    public function __construct()
    {
        $this->rootDir = APP_ROOT . '/uploads';
        $this->ensureRootDirectory();
        $this->rootDir = (string)realpath($this->rootDir);
        $this->db = Database::getInstance();
    }

    public static function normalizeUploadedFiles(array $files): array
    {
        if (array_key_exists('name', $files) && array_key_exists('tmp_name', $files)) {
            if (!is_array($files['name'])) {
                return ($files['name'] ?? '') === '' ? [] : [$files];
            }
            $normalized = [];
            foreach (array_keys($files['name']) as $key) {
                $child = [];
                foreach (['name', 'type', 'tmp_name', 'error', 'size'] as $field) {
                    $child[$field] = $files[$field][$key] ?? ($field === 'error' ? UPLOAD_ERR_NO_FILE : '');
                }
                array_push($normalized, ...self::normalizeUploadedFiles($child));
            }
            return $normalized;
        }
        $normalized = [];
        foreach ($files as $file) {
            if (is_array($file)) array_push($normalized, ...self::normalizeUploadedFiles($file));
        }
        return $normalized;
    }

    public function getDefaultUploadDirectory(): string
    {
        return date('Ym');
    }

    public function normalizeDirectory(string $directory): string
    {
        $directory = trim(str_replace('\\', '/', $directory));
        $directory = trim($directory, '/');

        if ($directory === '' || $directory === '.') {
            return '';
        }

        if (str_starts_with($directory, 'uploads/')) {
            $directory = substr($directory, strlen('uploads/'));
        } elseif ($directory === 'uploads') {
            return '';
        }

        $segments = preg_split('#/+#', $directory) ?: [];
        $normalized = [];

        foreach ($segments as $segment) {
            $segment = trim($segment);
            if ($segment === '' || $segment === '.') {
                continue;
            }

            if ($segment === '..' || str_starts_with($segment, '.')) {
                throw new \RuntimeException('无效的目录路径');
            }

            if (!preg_match('/^[\p{L}\p{N}][\p{L}\p{N}\s._-]{0,99}$/u', $segment)) {
                throw new \RuntimeException('目录名称包含非法字符');
            }

            $normalized[] = $segment;
        }

        return implode('/', $normalized);
    }

    public function summarize(): array
    {
        $this->synchronizeIndex();

        $summary = [
            'total_size' => (int)$this->db->querySingle('SELECT COALESCE(SUM(size), 0) FROM media_files'),
            'total_count' => (int)$this->db->querySingle('SELECT COUNT(*) FROM media_files'),
            'image_count' => (int)$this->db->querySingle("SELECT COUNT(*) FROM media_files WHERE media_type = 'image'"),
            'video_count' => (int)$this->db->querySingle("SELECT COUNT(*) FROM media_files WHERE media_type = 'video'"),
            'folder_count' => $this->countFolders(),
        ];

        $summary['total_size_formatted'] = $this->formatBytes($summary['total_size']);

        return $summary;
    }

    public function listDirectory(string $directory = '', string $search = '', string $type = 'all', string $sort = 'date_desc'): array
    {
        $this->synchronizeIndex();

        $directory = $this->normalizeDirectory($directory);
        $absoluteDirectory = $this->absoluteDirectory($directory, false);

        if (!is_dir($absoluteDirectory)) {
            throw new \RuntimeException('目录不存在');
        }

        return [
            'directory' => $directory,
            'directory_public_path' => $this->directoryPublicPath($directory),
            'directory_display' => $directory === '' ? '/uploads' : '/uploads/' . $directory,
            'breadcrumbs' => $this->buildBreadcrumbs($directory),
            'folders' => $folders = $this->listFolders($directory, $search),
            'files' => $files = $this->queryFiles($directory, $search, $type, false, $sort),
            'folder_tree' => $this->buildFolderTree('', $directory),
            'current_stats' => [
                'folder_count' => count($folders),
                'file_count' => count($files),
                'item_count' => count($folders) + count($files),
                'total_size' => array_sum(array_map(static fn(array $file): int => (int)($file['size'] ?? 0), $files)),
                'total_size_formatted' => $this->formatBytes(array_sum(array_map(static fn(array $file): int => (int)($file['size'] ?? 0), $files))),
            ],
        ];
    }

    public function getLibraryPayload(string $directory = '', string $search = '', string $type = 'all', string $sort = 'date_desc'): array
    {
        $listing = $this->listDirectory($directory, $search, $type, $sort);
        if ($directory === '' && trim($search) !== '') {
            $listing['files'] = $this->queryFiles('', $search, $type, true, $sort);
        }

        return [
            'current_directory' => $listing['directory'],
            'current_directory_label' => $listing['directory_display'],
            'breadcrumbs' => $listing['breadcrumbs'],
            'folders' => $listing['folders'],
            'files' => $listing['files'],
            'folder_tree' => $listing['folder_tree'],
            'current_stats' => $listing['current_stats'],
            'filters' => [
                'search' => $search,
                'type' => $this->normalizeMediaTypeFilter($type),
                'sort' => $this->normalizeSortOption($sort),
            ],
            'summary' => $this->summarize(),
        ];
    }

    public function listImageLibraryPaths(): array
    {
        $this->synchronizeIndex();
        $result = $this->db->query("SELECT public_path FROM media_files WHERE media_type = 'image' ORDER BY created_at DESC, id DESC");
        $items = [];
        while ($row = $result->fetchArray(SQLITE3_ASSOC)) {
            $items[] = (string)$row['public_path'];
        }

        return $items;
    }

    public function uploadFiles(array $files, ?string $directory = null, bool $imagesOnly = false): array
    {
        return $this->uploadBatch($files, $directory, $imagesOnly, 'media_manager');
    }

    public function uploadImage(array $file, string $source = 'media_manager'): array
    {
        $result = $this->uploadBatch([$file], null, true, $source);
        return $result['uploaded'][0];
    }

    private function uploadBatch(array $files, ?string $directory, bool $imagesOnly, string $source): array
    {
        return $this->withIndexLock(function () use ($files, $directory, $imagesOnly, $source): array {
            $directory = $directory === null ? $this->getDefaultUploadDirectory() : $this->normalizeDirectory($directory);
            $absoluteDirectory = $this->absoluteDirectory($directory, true);

            $uploaded = [];
            $messages = [];
            $processingMessages = [];

            foreach (self::normalizeUploadedFiles($files) as $file) {
                if (($file['error'] ?? UPLOAD_ERR_NO_FILE) === UPLOAD_ERR_NO_FILE) {
                    continue;
                }

                [$ok, $result] = $this->storeUploadedFile($file, $absoluteDirectory, $directory, $imagesOnly, $source);
                if ($ok) {
                    $uploaded[] = $result;
                    foreach (($result['processing_messages'] ?? []) as $notice) {
                        if (is_string($notice)) $processingMessages[] = ($result['original_name'] ?? $result['storage_name']) . '：' . $notice;
                    }
                } else {
                    $messages[] = $result;
                }
            }

            if ($uploaded === []) {
                throw new \RuntimeException($messages[0] ?? '上传失败');
            }

            return [
                'uploaded' => $uploaded,
                'messages' => $messages,
                'processing_messages' => $processingMessages,
                'directory' => $directory,
            ];
        });
    }

    public function updateFileMetadata(string $path, string $title, string $originalName): array
    {
        return $this->withIndexLock(function () use ($path, $title, $originalName): array {
            $absolutePath = $this->absoluteFilePath($path);
            if (!is_file($absolutePath)) {
                throw new \RuntimeException('文件不存在');
            }

            $originalName = trim($originalName);
            if ($originalName === '') {
                throw new \RuntimeException('原始文件名不能为空');
            }

            $publicPath = $this->absolutePathToPublicPath($absolutePath);
            $existing = $this->findMediaRecordByPublicPath($publicPath);
            $updatedAt = gmdate('c');
            $metadata = [
                'original_name' => $this->sanitizeOriginalFilename($originalName),
                'title' => $this->sanitizeMediaTitle($title),
                'updated_at' => $updatedAt,
            ];

            if ($existing === null) {
                $directory = $this->directoryFromAbsolutePath($absolutePath);
                $record = $this->buildMediaMetadata($absolutePath, $directory, $metadata + [
                    'created_at' => $updatedAt,
                ]);
                $record['updated_at'] = $updatedAt;
                $this->upsertMediaRecord($record);
                $this->indexDirectory($directory);

                return $this->hydrateMediaRecord($record);
            }

            $stmt = $this->db->prepare(
                'UPDATE media_files
                    SET original_name = :original_name,
                        title = :title,
                        updated_at = :updated_at
                  WHERE public_path = :public_path'
            );
            $stmt->bindValue(':original_name', $metadata['original_name'], SQLITE3_TEXT);
            $stmt->bindValue(':title', $metadata['title'], SQLITE3_TEXT);
            $stmt->bindValue(':updated_at', $updatedAt, SQLITE3_TEXT);
            $stmt->bindValue(':public_path', $publicPath, SQLITE3_TEXT);

            if ($stmt->execute() === false) {
                throw new \RuntimeException('文件信息更新失败');
            }

            $existing['original_name'] = $metadata['original_name'];
            $existing['title'] = $metadata['title'];
            $existing['updated_at'] = $updatedAt;

            return $this->hydrateMediaRecord($existing);
        });
    }

    public function createFolder(string $parentDirectory, string $folderName): array
    {
        return $this->withIndexLock(function () use ($parentDirectory, $folderName): array {
            $parentDirectory = $this->normalizeDirectory($parentDirectory);
            $folderName = trim($folderName);

            if ($folderName === '') {
                throw new \RuntimeException('文件夹名称不能为空');
            }

            if (!preg_match('/^[\p{L}\p{N}][\p{L}\p{N}\s._-]{0,99}$/u', $folderName) || str_starts_with($folderName, '.')) {
                throw new \RuntimeException('文件夹名称包含非法字符');
            }

            $targetDirectory = $parentDirectory === '' ? $folderName : $parentDirectory . '/' . $folderName;
            $absoluteTarget = $this->absoluteDirectory($targetDirectory, false);

            if (is_dir($absoluteTarget)) {
                throw new \RuntimeException('文件夹已存在');
            }

            if (!mkdir($absoluteTarget, 0755, true) && !is_dir($absoluteTarget)) {
                throw new \RuntimeException('文件夹创建失败');
            }

            clearstatcache(true, $absoluteTarget);
            $this->indexDirectory($targetDirectory);

            return [
                'directory' => $targetDirectory,
                'public_path' => $this->directoryPublicPath($targetDirectory),
            ];
        });
    }

    public function deleteFile(string $path): void
    {
        $this->withIndexLock(function () use ($path): void {
            $absolutePath = $this->absoluteFilePath($path);
            if (!is_file($absolutePath)) {
                throw new \RuntimeException('文件不存在');
            }

            $publicPath = $this->absolutePathToPublicPath($absolutePath);
            if (!unlink($absolutePath)) {
                throw new \RuntimeException('删除文件失败');
            }

            $stmt = $this->db->prepare('DELETE FROM media_files WHERE public_path = :public_path');
            $stmt->bindValue(':public_path', $publicPath, SQLITE3_TEXT);
            $this->executeIndexWrite($stmt);

            clearstatcache(true, $absolutePath);
            $this->indexDirectory($this->directoryFromAbsolutePath($absolutePath));
        });
    }

    public function deleteFiles(array $paths): array
    {
        $deleted = 0;
        $errors = [];

        foreach ($paths as $path) {
            $path = trim((string)$path);
            if ($path === '') {
                continue;
            }

            try {
                $this->deleteFile($path);
                $deleted++;
            } catch (\RuntimeException $e) {
                $errors[] = $e->getMessage();
            }
        }

        if ($deleted === 0) {
            throw new \RuntimeException($errors[0] ?? '未选择可删除的文件');
        }

        return [
            'deleted_count' => $deleted,
            'errors' => array_values(array_unique(array_filter($errors))),
        ];
    }

    public function deleteFolder(string $directory): void
    {
        $this->withIndexLock(function () use ($directory): void {
            $directory = $this->normalizeDirectory($directory);
            if ($directory === '') {
                throw new \RuntimeException('不能删除根目录');
            }

            $absoluteDirectory = $this->absoluteDirectory($directory, false);
            if (!is_dir($absoluteDirectory)) {
                throw new \RuntimeException('文件夹不存在');
            }

            $items = scandir($absoluteDirectory);
            if ($items === false) {
                throw new \RuntimeException('无法读取文件夹');
            }

            foreach ($items as $item) {
                if ($item !== '.' && $item !== '..' && !$this->shouldIgnoreItem($item)) {
                    throw new \RuntimeException('请先清空文件夹后再删除');
                }
            }

            if (!rmdir($absoluteDirectory)) {
                throw new \RuntimeException('删除文件夹失败');
            }
            $stmt = $this->db->prepare('DELETE FROM media_directories WHERE directory = :directory');
            $stmt->bindValue(':directory', $directory, SQLITE3_TEXT);
            $this->executeIndexWrite($stmt);
            $this->indexDirectory(dirname($directory) === '.' ? '' : dirname($directory));
        });
    }

    public function connectorResponse(string $directory, string $mode = 'files', bool $onlyImages = false): array
    {
        $listing = $this->listDirectory($directory, '', $onlyImages ? 'image' : 'all', 'date_desc');
        $sourcePath = $listing['directory'] === '' ? '/' : '/' . trim($listing['directory'], '/') . '/';

        if ($mode === 'folders') {
            $folders = array_map(
                static fn(array $folder): string => $folder['name'],
                $listing['folders']
            );

            if ($listing['directory'] !== '') {
                array_unshift($folders, '..');
            }

            return $this->successResponse([
                'sources' => [[
                    'name' => 'default',
                    'baseurl' => rtrim(\base_url(), '/') . '/uploads/',
                    'path' => $sourcePath,
                    'folders' => $folders,
                ]],
                'code' => 220,
                'messages' => [],
            ]);
        }

        $items = [];
        foreach ($listing['files'] as $file) {
            $items[] = [
                'name' => $file['storage_name'],
                'file' => $file['storage_name'],
                'thumb' => $file['is_image'] ? $file['storage_name'] : null,
                'thumbIsAbsolute' => false,
                'type' => $file['type'],
                'changed' => date('c', $file['mtime']),
                'size' => $file['size_formatted'],
                'isImage' => $file['is_image'],
                'isVideo' => $file['is_video'],
            ];
        }

        return $this->successResponse([
            'sources' => [[
                'name' => 'default',
                'baseurl' => rtrim(\base_url(), '/') . '/uploads/',
                'path' => $sourcePath,
                'files' => $items,
            ]],
            'code' => 220,
            'messages' => [],
        ]);
    }

    public function permissionsResponse(): array
    {
        return $this->successResponse([
            'permissions' => [
                'allowFiles' => true,
                'allowFolders' => true,
                'allowFolderTree' => true,
                'allowFileUpload' => true,
                'allowFileUploadRemote' => false,
                'allowFileRemove' => true,
                'allowFileMove' => false,
                'allowFileRename' => false,
                'allowFolderCreate' => true,
                'allowFolderRemove' => true,
                'allowFolderMove' => false,
                'allowFolderRename' => false,
                'allowImageResize' => false,
                'allowImageCrop' => false,
            ],
            'messages' => [],
        ]);
    }

    public function uploadConnectorResponse(array $uploadResult): array
    {
        $first = $uploadResult['uploaded'][0];
        $directory = $uploadResult['directory'];

        return $this->successResponse([
            'baseurl' => rtrim(\base_url(), '/') . '/uploads/' . ($directory !== '' ? trim($directory, '/') . '/' : ''),
            'path' => $directory === '' ? '/' : '/' . trim($directory, '/') . '/',
            'files' => array_map(static fn(array $item): string => $item['storage_name'], $uploadResult['uploaded']),
            'newfilename' => $first['storage_name'],
            'messages' => array_merge(empty($uploadResult['messages']) ? ['上传成功'] : $uploadResult['messages'], $uploadResult['processing_messages'] ?? []),
        ]);
    }

    public function getPublicPathFromUrl(string $url): ?array
    {
        $path = parse_url($url, PHP_URL_PATH) ?: '';
        $base = \base_path();
        if ($base !== '' && str_starts_with($path, $base . '/')) {
            $path = substr($path, strlen($base));
        }

        if (!str_starts_with($path, '/uploads/')) {
            return null;
        }

        $absolutePath = $this->absoluteFilePath($path);
        if (!is_file($absolutePath)) {
            return null;
        }

        $relativePath = ltrim(substr($path, strlen('/uploads/')), '/');
        $directory = dirname($relativePath);
        if ($directory === '.') {
            $directory = '';
        }

        return [
            'name' => basename($relativePath),
            'path' => $directory === '' ? '/' : '/' . $directory . '/',
            'source' => 'default',
        ];
    }

    public function successResponse(array $data = [], array $messages = []): array
    {
        if ($messages !== []) {
            $data['messages'] = $messages;
        }

        return [
            'success' => true,
            'time' => date('Y-m-d H:i:s'),
            'data' => $data,
        ];
    }

    public function errorResponse(string $message): array
    {
        return [
            'success' => false,
            'time' => date('Y-m-d H:i:s'),
            'data' => [
                'messages' => [$message],
            ],
        ];
    }

    private function ensureRootDirectory(): void
    {
        if (!is_dir($this->rootDir) && !mkdir($concurrentDirectory = $this->rootDir, 0755, true) && !is_dir($concurrentDirectory)) {
            throw new \RuntimeException('无法创建 uploads 目录');
        }

        $indexFile = $this->rootDir . '/index.html';
        if (!is_file($indexFile)) {
            file_put_contents($indexFile, '');
        }

        $htaccessFile = $this->rootDir . '/.htaccess';
        $htaccessContent = implode("\n", [
            'Options -Indexes',
            '<FilesMatch "\.(php|phtml|phar|cgi|pl|py|sh)$">',
            '    Require all denied',
            '</FilesMatch>',
            'RemoveHandler .php .phtml .phar',
            '',
        ]);

        if (!is_file($htaccessFile) || trim((string)file_get_contents($htaccessFile)) !== trim($htaccessContent)) {
            file_put_contents($htaccessFile, $htaccessContent);
        }
    }

    private function executeIndexWrite(\SQLite3Stmt $stmt): void
    {
        if ($stmt->execute() === false) throw new \RuntimeException('媒体索引更新失败：' . $this->db->lastErrorMsg());
    }

    private function withIndexLock(callable $operation): mixed
    {
        if (self::$indexLock !== null) return $operation();
        $handle = fopen(APP_ROOT . '/storage/media-index.lock', 'c');
        if ($handle === false) throw new \RuntimeException('无法打开媒体索引锁');
        try {
            if (!flock($handle, LOCK_EX)) throw new \RuntimeException('无法锁定媒体索引');
            self::$indexLock = $handle;
            return $operation();
        } finally {
            self::$indexLock = null;
            flock($handle, LOCK_UN);
            fclose($handle);
        }
    }

    private function synchronizeIndex(): void
    {
        if ($this->indexSynchronized) return;
        if (!$this->db->querySingle('SELECT initialized_at FROM media_index_state WHERE id = 1')) {
            $this->withIndexLock(function (): void {
                // Another request may have initialized the index while we waited.
                if (!$this->db->querySingle('SELECT initialized_at FROM media_index_state WHERE id = 1')) {
                    $this->rebuildIndex();
                }
            });
        }
        $this->indexSynchronized = true;
    }

    /** Explicitly reconcile files imported/changed outside the media service. */
    public function rebuildIndex(): array
    {
        return $this->withIndexLock(function (): array {
            $report = Transaction::run($this->db, function (): array {
                $existing = [];
                $result = $this->db->query('SELECT * FROM media_files');
                while ($row = $result->fetchArray(SQLITE3_ASSOC)) $existing[$row['public_path']] = $row;
                $directories = [];
                $result = $this->db->query('SELECT directory FROM media_directories');
                while ($row = $result->fetchArray(SQLITE3_ASSOC)) $directories[$row['directory']] = true;

                $report = ['files' => 0, 'updated' => 0, 'removed' => 0];
                $filter = new \RecursiveCallbackFilterIterator(
                    new \RecursiveDirectoryIterator($this->rootDir, \FilesystemIterator::SKIP_DOTS),
                    fn(\SplFileInfo $item): bool => !$item->isLink() && !$this->shouldIgnoreItem($item->getFilename())
                );
                $iterator = new \RecursiveIteratorIterator($filter, \RecursiveIteratorIterator::SELF_FIRST);
                foreach ($iterator as $item) {
                    $absolutePath = $item->getPathname();
                    if ($item->isDir()) {
                        $directory = substr($this->absolutePathToPublicPath($absolutePath), strlen('/uploads/'));
                        $this->indexDirectory($directory, false);
                        unset($directories[$directory]);
                        continue;
                    }
                    if (!$item->isFile()) continue;
                    $publicPath = $this->absolutePathToPublicPath($absolutePath);
                    $old = $existing[$publicPath] ?? [];
                    if ($old === [] || (int)($old['file_mtime'] ?? 0) !== $item->getMTime() || (int)$old['size'] !== $item->getSize()) {
                        $this->upsertMediaRecord($this->buildMediaMetadata($absolutePath, $this->directoryFromAbsolutePath($absolutePath), $old));
                        $report['updated']++;
                    }
                    unset($existing[$publicPath]);
                    $report['files']++;
                }
                $delete = $this->db->prepare('DELETE FROM media_files WHERE public_path = :path');
                foreach (array_keys($existing) as $path) {
                    $delete->bindValue(':path', $path, SQLITE3_TEXT);
                    $this->executeIndexWrite($delete);
                    $report['removed']++;
                }
                $deleteDirectory = $this->db->prepare('DELETE FROM media_directories WHERE directory = :directory');
                foreach (array_keys($directories) as $directory) {
                    $deleteDirectory->bindValue(':directory', $directory, SQLITE3_TEXT);
                    $this->executeIndexWrite($deleteDirectory);
                }
                $state = $this->db->prepare('INSERT INTO media_index_state (id, initialized_at) VALUES (1, :now)
                    ON CONFLICT(id) DO UPDATE SET initialized_at = excluded.initialized_at');
                $state->bindValue(':now', gmdate('c'), SQLITE3_TEXT);
                $this->executeIndexWrite($state);
                return $report;
            });
            $this->indexSynchronized = true;
            return $report;
        });
    }

    private function indexDirectory(string $directory, bool $includeParents = true): void
    {
        while ($directory !== '' && $directory !== '.') {
            $parent = dirname($directory);
            $parent = $parent === '.' ? '' : $parent;
            $absolute = $this->rootDir . '/' . $directory;
            clearstatcache(true, $absolute);
            $stmt = $this->db->prepare('INSERT INTO media_directories (directory, parent_directory, name, modified_at)
                VALUES (:directory, :parent, :name, :mtime)
                ON CONFLICT(directory) DO UPDATE SET modified_at = excluded.modified_at
                WHERE media_directories.modified_at <> excluded.modified_at');
            $stmt->bindValue(':directory', $directory, SQLITE3_TEXT);
            $stmt->bindValue(':parent', $parent, SQLITE3_TEXT);
            $stmt->bindValue(':name', basename($directory), SQLITE3_TEXT);
            $stmt->bindValue(':mtime', filemtime($absolute) ?: time(), SQLITE3_INTEGER);
            $this->executeIndexWrite($stmt);
            if (!$includeParents) break;
            $directory = $parent;
        }
    }

    private function absoluteDirectory(string $directory, bool $create = false): string
    {
        $absolute = $this->rootDir . ($directory === '' ? '' : '/' . $directory);

        if ($create && !is_dir($absolute) && !mkdir($absolute, 0755, true) && !is_dir($absolute)) {
            throw new \RuntimeException('创建目录失败');
        }

        $realBase = realpath($this->rootDir);
        $realTarget = realpath($absolute);

        if ($realBase === false) {
            throw new \RuntimeException('媒体目录不可用');
        }

        if ($realTarget === false) {
            if (!$create) {
                return $absolute;
            }

            $realTarget = realpath($absolute);
        }

        if ($realTarget === false || ($realTarget !== $realBase && !str_starts_with($realTarget, $realBase . DIRECTORY_SEPARATOR))) {
            throw new \RuntimeException('无效的目录路径');
        }

        return $realTarget;
    }

    private function absoluteFilePath(string $path): string
    {
        $path = trim(str_replace('\\', '/', $path));
        if (str_starts_with($path, '/uploads/')) {
            $path = substr($path, strlen('/uploads/'));
        }

        $directory = dirname($path);
        $filename = basename($path);

        if ($filename === '' || str_starts_with($filename, '.')) {
            throw new \RuntimeException('无效的文件路径');
        }

        $directory = $directory === '.' ? '' : $this->normalizeDirectory($directory);
        $absoluteDirectory = $this->absoluteDirectory($directory, false);
        $absolutePath = $absoluteDirectory . '/' . $filename;

        $realBase = realpath($this->rootDir);
        $realPath = realpath($absolutePath);

        if ($realBase === false || $realPath === false || !str_starts_with($realPath, $realBase . DIRECTORY_SEPARATOR)) {
            throw new \RuntimeException('无效的文件路径');
        }

        return $realPath;
    }

    private function storeUploadedFile(array $file, string $absoluteDirectory, string $directory, bool $imagesOnly, string $source): array
    {
        if (!empty($file['error'])) {
            return [false, '上传失败'];
        }

        $tmpName = (string)($file['tmp_name'] ?? '');
        if ($tmpName === '' || !is_uploaded_file($tmpName)) {
            return [false, '非法上传'];
        }

        $detected = $this->detectUploadType($file);
        if ($detected === null) {
            return [false, '仅支持 JPG、PNG、GIF、WebP、ICO、BMP、MP4、WebM、OGV、MOV 文件'];
        }

        if ($imagesOnly && $detected['type'] !== 'image') {
            return [false, '仅允许上传图片'];
        }

        $maxSize = $detected['type'] === 'video' ? self::MAX_VIDEO_SIZE : self::MAX_IMAGE_SIZE;
        if ((int)($file['size'] ?? 0) > $maxSize) {
            return [false, $detected['type'] === 'video' ? '视频过大，请小于 50MB' : '图片过大，请小于 10MB'];
        }

        $originalName = $this->sanitizeOriginalFilename((string)($file['name'] ?? ''));
        $filename = $this->generateStoredFilename($originalName, $detected['type'], $detected['extension']);
        $targetPath = $absoluteDirectory . '/' . $filename;

        if (!move_uploaded_file($tmpName, $targetPath)) {
            return [false, '保存失败'];
        }

        [$targetPath, $filename, $detected] = $this->maybeConvertToWebp($targetPath, $filename, $detected);

        // Run image processors before indexing so file size/dimensions stay accurate.
        if (function_exists('plugin_event')) {
            \plugin_event('media.uploaded', [
                'path' => '/uploads/' . ($directory !== '' ? $directory . '/' : '') . $filename,
                'type' => $detected['type'],
                'source' => $source,
            ]);
        }

        clearstatcache(true, $targetPath);
        $metadata = $this->buildMediaMetadata($targetPath, $directory, [
            'original_name' => $originalName,
            'storage_name' => $filename,
            'media_type' => $detected['type'],
            'mime_type' => $detected['mime'],
            'extension' => $detected['extension'],
            'created_at' => gmdate('c'),
        ]);
        $this->upsertMediaRecord($metadata);
        $this->indexDirectory($directory);

        $item = $this->hydrateMediaRecord($metadata);
        if (function_exists('plugin_filter')) $item = \plugin_filter('media.upload_result', $item, ['path' => $metadata['public_path']]);
        return [true, $item];
    }

    /**
     * 当后台开启「上传自动转 WebP」且 PHP GD 支持 imagewebp 时，
     * 将上传的 JPG / PNG 原尺寸转换为 WebP；仅当转换后文件更小时替换原图。
     */
    private function maybeConvertToWebp(string $targetPath, string $filename, array $detected): array
    {
        if (($detected['type'] ?? '') !== 'image') {
            return [$targetPath, $filename, $detected];
        }
        $mime = (string)($detected['mime'] ?? '');
        if (!in_array($mime, ['image/jpeg', 'image/png'], true)) {
            return [$targetPath, $filename, $detected];
        }
        if (!function_exists('imagewebp')) {
            return [$targetPath, $filename, $detected];
        }

        try {
            $settingModel = new \App\Models\Setting();
            if ((string)$settingModel->get('media_auto_webp', '0') !== '1') {
                return [$targetPath, $filename, $detected];
            }
            $quality = max(60, min(95, (int)$settingModel->get('media_webp_quality', '85')));
        } catch (\Throwable) {
            return [$targetPath, $filename, $detected];
        }

        $image = null;
        if ($mime === 'image/jpeg' && function_exists('imagecreatefromjpeg')) {
            $image = @imagecreatefromjpeg($targetPath);
        } elseif ($mime === 'image/png' && function_exists('imagecreatefrompng')) {
            $image = @imagecreatefrompng($targetPath);
            if ($image !== false && $image !== null) {
                if (function_exists('imagepalettetotruecolor')) {
                    @imagepalettetotruecolor($image);
                }
                @imagealphablending($image, false);
                @imagesavealpha($image, true);
            }
        }

        if ($image === false || $image === null) {
            return [$targetPath, $filename, $detected];
        }

        $webpFilename = preg_replace('/\.[^.]+$/', '', $filename) . '.webp';
        $webpPath = dirname($targetPath) . '/' . $webpFilename;
        $converted = @imagewebp($image, $webpPath, $quality);
        unset($image);

        if (!$converted || !is_file($webpPath)) {
            @unlink($webpPath);
            return [$targetPath, $filename, $detected];
        }

        clearstatcache(true, $targetPath);
        clearstatcache(true, $webpPath);
        $origSize = (int)(@filesize($targetPath) ?: 0);
        $webpSize = (int)(@filesize($webpPath) ?: 0);

        if ($webpSize <= 0 || ($origSize > 0 && $webpSize >= $origSize)) {
            @unlink($webpPath);
            return [$targetPath, $filename, $detected];
        }

        @unlink($targetPath);
        return [
            $webpPath,
            $webpFilename,
            [
                'type' => 'image',
                'extension' => 'webp',
                'mime' => 'image/webp',
            ],
        ];
    }

    private function detectUploadType(array $file): ?array
    {
        $tmpName = (string)($file['tmp_name'] ?? '');
        if ($tmpName === '' || !is_file($tmpName)) {
            return null;
        }

        $imageInfo = @getimagesize($tmpName);
        if ($imageInfo !== false) {
            $mime = (string)($imageInfo['mime'] ?? '');
            if (isset(self::IMAGE_MIME_MAP[$mime])) {
                return [
                    'type' => 'image',
                    'extension' => self::IMAGE_MIME_MAP[$mime],
                    'mime' => $mime,
                ];
            }
        }

        $finfo = new \finfo(FILEINFO_MIME_TYPE);
        $mime = (string)$finfo->file($tmpName);
        if (isset(self::VIDEO_MIME_MAP[$mime])) {
            return [
                'type' => 'video',
                'extension' => self::VIDEO_MIME_MAP[$mime],
                'mime' => $mime,
            ];
        }

        return null;
    }

    private function buildMediaMetadata(string $absolutePath, string $directory, array $existing = []): array
    {
        $storageName = basename($absolutePath);
        $publicPath = $this->absolutePathToPublicPath($absolutePath);
        $size = filesize($absolutePath) ?: 0;
        $mtime = filemtime($absolutePath) ?: time();
        $type = (string)($existing['media_type'] ?? $this->detectFileTypeByName($storageName));
        $mimeType = (string)($existing['mime_type'] ?? $this->detectMimeType($absolutePath));
        $extension = (string)($existing['extension'] ?? strtolower(pathinfo($storageName, PATHINFO_EXTENSION)));
        $originalName = $this->sanitizeOriginalFilename((string)($existing['original_name'] ?? $storageName));
        $title = trim((string)($existing['title'] ?? pathinfo($originalName, PATHINFO_FILENAME)));
        $createdAt = (string)($existing['created_at'] ?? gmdate('c', $mtime));

        $width = 0;
        $height = 0;
        if ($type === 'image') {
            $info = @getimagesize($absolutePath);
            if ($info !== false) {
                $width = (int)($info[0] ?? 0);
                $height = (int)($info[1] ?? 0);
                if ($mimeType === '') {
                    $mimeType = (string)($info['mime'] ?? '');
                }
            }
        }

        return [
            'original_name' => $originalName,
            'storage_name' => $storageName,
            'title' => $title,
            'alt_text' => (string)($existing['alt_text'] ?? ''),
            'directory' => $directory,
            'public_path' => $publicPath,
            'media_type' => $type,
            'mime_type' => $mimeType,
            'extension' => $extension,
            'size' => $size,
            'width' => $width,
            'height' => $height,
            'created_at' => $createdAt,
            'updated_at' => gmdate('c', $mtime),
            'file_mtime' => $mtime,
        ];
    }

    private function upsertMediaRecord(array $metadata): void
    {
        $stmt = $this->db->prepare(
            'INSERT INTO media_files (
                original_name, storage_name, title, alt_text, directory, public_path,
                media_type, mime_type, extension, size, width, height, created_at, updated_at, file_mtime
            ) VALUES (
                :original_name, :storage_name, :title, :alt_text, :directory, :public_path,
                :media_type, :mime_type, :extension, :size, :width, :height, :created_at, :updated_at, :file_mtime
            )
            ON CONFLICT(public_path) DO UPDATE SET
                original_name = excluded.original_name,
                storage_name = excluded.storage_name,
                title = excluded.title,
                alt_text = excluded.alt_text,
                directory = excluded.directory,
                media_type = excluded.media_type,
                mime_type = excluded.mime_type,
                extension = excluded.extension,
                size = excluded.size,
                width = excluded.width,
                height = excluded.height,
                updated_at = excluded.updated_at,
                file_mtime = excluded.file_mtime'
        );

        $stmt->bindValue(':original_name', $metadata['original_name'], SQLITE3_TEXT);
        $stmt->bindValue(':storage_name', $metadata['storage_name'], SQLITE3_TEXT);
        $stmt->bindValue(':title', $metadata['title'], SQLITE3_TEXT);
        $stmt->bindValue(':alt_text', $metadata['alt_text'], SQLITE3_TEXT);
        $stmt->bindValue(':directory', $metadata['directory'], SQLITE3_TEXT);
        $stmt->bindValue(':public_path', $metadata['public_path'], SQLITE3_TEXT);
        $stmt->bindValue(':media_type', $metadata['media_type'], SQLITE3_TEXT);
        $stmt->bindValue(':mime_type', $metadata['mime_type'], SQLITE3_TEXT);
        $stmt->bindValue(':extension', $metadata['extension'], SQLITE3_TEXT);
        $stmt->bindValue(':size', (int)$metadata['size'], SQLITE3_INTEGER);
        $stmt->bindValue(':width', (int)$metadata['width'], SQLITE3_INTEGER);
        $stmt->bindValue(':height', (int)$metadata['height'], SQLITE3_INTEGER);
        $stmt->bindValue(':created_at', $metadata['created_at'], SQLITE3_TEXT);
        $stmt->bindValue(':updated_at', $metadata['updated_at'], SQLITE3_TEXT);
        $stmt->bindValue(':file_mtime', $metadata['file_mtime'], SQLITE3_INTEGER);
        $this->executeIndexWrite($stmt);
    }

    private function listFolders(string $directory, string $search = ''): array
    {
        $stmt = $this->db->prepare('SELECT d.*,
            (SELECT COUNT(*) FROM media_files f WHERE f.directory = d.directory)
            + (SELECT COUNT(*) FROM media_directories c WHERE c.parent_directory = d.directory) AS item_count
            FROM media_directories d WHERE parent_directory = :parent');
        $stmt->bindValue(':parent', $directory, SQLITE3_TEXT);
        $result = $stmt->execute();
        $search = trim(mb_strtolower($search));
        $folders = [];
        while ($row = $result->fetchArray(SQLITE3_ASSOC)) {
            if ($search !== '' && !str_contains(mb_strtolower($row['name']), $search)) continue;
            $folders[] = [
                'name' => $row['name'], 'directory' => $row['directory'],
                'public_path' => $this->directoryPublicPath($row['directory']),
                'modified_at' => (int)$row['modified_at'], 'item_count' => (int)$row['item_count'],
            ];
        }
        usort($folders, static fn(array $a, array $b): int => strnatcasecmp($a['name'], $b['name']));
        return $folders;
    }

    private function buildFolderTree(string $directory = '', string $currentDirectory = ''): array
    {
        $grouped = [];
        $result = $this->db->query('SELECT directory, parent_directory, name FROM media_directories');
        while ($row = $result->fetchArray(SQLITE3_ASSOC)) $grouped[$row['parent_directory']][] = $row;
        $build = static function (string $parent) use (&$build, $grouped, $currentDirectory): array {
            $nodes = [];
            foreach ($grouped[$parent] ?? [] as $row) {
                $child = $row['directory'];
                $nodes[] = [
                    'name' => $row['name'], 'directory' => $child,
                    'is_current' => $child === $currentDirectory,
                    'is_ancestor' => $currentDirectory !== '' && str_starts_with($currentDirectory . '/', $child . '/'),
                    'children' => $build($child),
                ];
            }
            usort($nodes, static fn(array $a, array $b): int => strnatcasecmp($a['name'], $b['name']));
            return $nodes;
        };
        return $build($directory);
    }

    private function queryFiles(string $directory, string $search, string $type, bool $ignoreDirectoryWhenRootSearch = false, string $sort = 'date_desc'): array
    {
        $type = $this->normalizeMediaTypeFilter($type);
        $sort = $this->normalizeSortOption($sort);
        $search = trim($search);
        $searchAllDirectories = $ignoreDirectoryWhenRootSearch && $directory === '' && $search !== '';

        $sql = 'SELECT * FROM media_files WHERE 1 = 1';
        $bindings = [];

        if (!$searchAllDirectories) {
            $sql .= ' AND directory = :directory';
            $bindings[':directory'] = ['value' => $directory, 'type' => SQLITE3_TEXT];
        }

        if ($type !== 'all') {
            $sql .= ' AND media_type = :media_type';
            $bindings[':media_type'] = ['value' => $type, 'type' => SQLITE3_TEXT];
        }

        if ($search !== '') {
            $sql .= ' AND (
                lower(original_name) LIKE :search
                OR lower(storage_name) LIKE :search
                OR lower(title) LIKE :search
                OR lower(directory) LIKE :search
            )';
            $bindings[':search'] = ['value' => '%' . mb_strtolower($search) . '%', 'type' => SQLITE3_TEXT];
        }

        $sql .= ' ORDER BY ' . $this->sortSql($sort);
        $stmt = $this->db->prepare($sql);
        foreach ($bindings as $key => $binding) {
            $stmt->bindValue($key, $binding['value'], $binding['type']);
        }

        $result = $stmt->execute();
        return $this->hydrateRows($result);
    }

    private function findMediaRecordByPublicPath(string $publicPath): ?array
    {
        $stmt = $this->db->prepare('SELECT * FROM media_files WHERE public_path = :public_path LIMIT 1');
        $stmt->bindValue(':public_path', $publicPath, SQLITE3_TEXT);
        $result = $stmt->execute();
        if (!$result instanceof SQLite3Result) {
            return null;
        }

        $row = $result->fetchArray(SQLITE3_ASSOC);
        return is_array($row) ? $row : null;
    }

    private function hydrateRows(SQLite3Result|false $result): array
    {
        $rows = [];
        if ($result === false) {
            return $rows;
        }

        while ($row = $result->fetchArray(SQLITE3_ASSOC)) {
            $rows[] = $this->hydrateMediaRecord($row);
        }

        return $rows;
    }

    private function hydrateMediaRecord(array $row): array
    {
        $mtime = strtotime((string)($row['updated_at'] ?? '')) ?: time();
        $type = (string)($row['media_type'] ?? 'file');
        $originalName = (string)($row['original_name'] ?? '');
        $storageName = (string)($row['storage_name'] ?? basename((string)($row['public_path'] ?? '')));
        $publicPath = (string)($row['public_path'] ?? '');
        $width = (int)($row['width'] ?? 0);
        $height = (int)($row['height'] ?? 0);
        $size = (int)($row['size'] ?? 0);

        return [
            'id' => isset($row['id']) ? (int)$row['id'] : 0,
            'name' => $originalName !== '' ? $originalName : $storageName,
            'title' => (string)($row['title'] ?? ''),
            'original_name' => $originalName,
            'storage_name' => $storageName,
            'directory' => (string)($row['directory'] ?? ''),
            'relative_path' => ltrim(((string)($row['directory'] ?? '') !== '' ? (string)$row['directory'] . '/' : '') . $storageName, '/'),
            'public_path' => $publicPath,
            'public_url' => \asset_url($publicPath),
            'type' => $type,
            'mime_type' => (string)($row['mime_type'] ?? ''),
            'extension' => (string)($row['extension'] ?? ''),
            'is_image' => $type === 'image',
            'is_video' => $type === 'video',
            'size' => $size,
            'size_formatted' => $this->formatBytes($size),
            'mtime' => $mtime,
            'date' => date('Y-m-d H:i', $mtime),
            'width' => $width,
            'height' => $height,
            'dimensions' => $width > 0 && $height > 0 ? $width . ' x ' . $height : '',
        ];
    }

    private function detectFileTypeByName(string $name): string
    {
        $extension = strtolower(pathinfo($name, PATHINFO_EXTENSION));

        if (in_array($extension, ['jpg', 'jpeg', 'png', 'gif', 'webp', 'ico', 'bmp'], true)) {
            return 'image';
        }

        if (in_array($extension, ['mp4', 'webm', 'ogv', 'mov'], true)) {
            return 'video';
        }

        return 'file';
    }

    private function detectMimeType(string $absolutePath): string
    {
        if (!is_file($absolutePath)) {
            return '';
        }

        $info = @getimagesize($absolutePath);
        if ($info !== false && !empty($info['mime'])) {
            return (string)$info['mime'];
        }

        $finfo = new \finfo(FILEINFO_MIME_TYPE);
        return (string)$finfo->file($absolutePath);
    }

    private function sanitizeOriginalFilename(string $name): string
    {
        $name = trim(str_replace(['\\', '/'], ' ', $name));
        $name = preg_replace('/\s+/', ' ', $name) ?: '';
        $name = trim($name);

        if ($name === '' || str_starts_with($name, '.')) {
            return 'media-file';
        }

        return mb_substr($name, 0, 180);
    }

    private function sanitizeMediaTitle(string $title): string
    {
        $title = preg_replace('/\s+/', ' ', trim($title)) ?: '';
        return mb_substr($title, 0, 180);
    }

    private function generateStoredFilename(string $originalName, string $type, string $extension): string
    {
        $prefix = $type === 'video' ? 'vid_' : 'img_';
        $random = bin2hex(random_bytes(6));

        return $prefix . date('YmdHis') . '_' . $random . '.' . strtolower($extension);
    }

    private function normalizeMediaTypeFilter(string $type): string
    {
        $type = strtolower(trim($type));
        return in_array($type, ['all', 'image', 'video', 'file'], true) ? $type : 'all';
    }

    private function normalizeSortOption(string $sort): string
    {
        $sort = strtolower(trim($sort));
        return in_array($sort, ['date_desc', 'date_asc', 'name_asc', 'name_desc', 'size_asc', 'size_desc', 'type_asc', 'type_desc'], true)
            ? $sort
            : 'date_desc';
    }

    private function sortSql(string $sort): string
    {
        return match ($sort) {
            'date_asc' => 'updated_at ASC, id ASC',
            'name_asc' => 'lower(original_name) ASC, lower(storage_name) ASC, id DESC',
            'name_desc' => 'lower(original_name) DESC, lower(storage_name) DESC, id DESC',
            'size_asc' => 'size ASC, lower(original_name) ASC, id DESC',
            'size_desc' => 'size DESC, lower(original_name) ASC, id DESC',
            'type_asc' => 'media_type ASC, lower(original_name) ASC, id DESC',
            'type_desc' => 'media_type DESC, lower(original_name) ASC, id DESC',
            default => 'updated_at DESC, id DESC',
        };
    }

    private function absolutePathToPublicPath(string $absolutePath): string
    {
        $normalizedAbsolute = str_replace('\\', '/', $absolutePath);
        $normalizedRoot = str_replace('\\', '/', $this->rootDir);

        return '/uploads' . substr($normalizedAbsolute, strlen($normalizedRoot));
    }

    private function directoryFromAbsolutePath(string $absolutePath): string
    {
        $publicPath = $this->absolutePathToPublicPath($absolutePath);
        $relativePath = ltrim(substr($publicPath, strlen('/uploads/')), '/');
        $directory = dirname($relativePath);

        return $directory === '.' ? '' : $directory;
    }

    private function directoryPublicPath(string $directory): string
    {
        return '/uploads' . ($directory === '' ? '' : '/' . trim($directory, '/'));
    }

    private function buildBreadcrumbs(string $directory): array
    {
        $breadcrumbs = [
            [
                'name' => 'uploads',
                'directory' => '',
            ],
        ];

        if ($directory === '') {
            return $breadcrumbs;
        }

        $parts = explode('/', $directory);
        $path = '';
        foreach ($parts as $part) {
            $path = $path === '' ? $part : $path . '/' . $part;
            $breadcrumbs[] = [
                'name' => $part,
                'directory' => $path,
            ];
        }

        return $breadcrumbs;
    }

    private function countFolders(): int
    {
        return (int)$this->db->querySingle('SELECT COUNT(*) FROM media_directories');
    }

    private function shouldIgnoreItem(string $name): bool
    {
        if ($name === '' || str_starts_with($name, '.')) {
            return true;
        }

        return in_array(strtolower($name), ['index.html'], true);
    }

    private function formatBytes(int $bytes, int $precision = 2): string
    {
        $units = ['B', 'KB', 'MB', 'GB', 'TB'];
        $bytes = max($bytes, 0);
        $pow = (int)floor(($bytes ? log($bytes) : 0) / log(1024));
        $pow = min($pow, count($units) - 1);
        $bytes /= pow(1024, $pow);

        return round($bytes, $precision) . ' ' . $units[$pow];
    }
}
