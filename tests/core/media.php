<?php
declare(strict_types=1);
require __DIR__ . '/bootstrap.php';

use App\Core\{Database, MediaManager};

$db = Database::getInstance();
$db->enableExceptions(true);
mkdir(APP_ROOT . '/uploads/nested/empty', 0755, true);
$png = base64_decode('iVBORw0KGgoAAAANSUhEUgAAAAEAAAABCAQAAAC1HAwCAAAAC0lEQVR42mP8/x8AAwMCAO+aJ1sAAAAASUVORK5CYII=');
file_put_contents(APP_ROOT . '/uploads/alpha.png', $png);
file_put_contents(APP_ROOT . '/uploads/nested/beta.png', $png);
file_put_contents(APP_ROOT . '/uploads/nested/info.txt', 'fixture');
// Simulate an existing index row after the additive migration (file_mtime defaults to 0).
$db->exec("INSERT INTO media_files (id,original_name,storage_name,title,directory,public_path,size,created_at,updated_at)
    VALUES (42,'legacy.png','alpha.png','Legacy title','','/uploads/alpha.png',0,'2020-01-01','2020-01-01')");
$media = new MediaManager();
$summary = $media->summarize();
check($summary['total_count'] === 3 && $summary['folder_count'] === 2 && $summary['image_count'] === 2, 'Initial scan must import existing files and empty folders');
check($db->querySingle("SELECT id FROM media_files WHERE public_path='/uploads/alpha.png'") === 42, 'Upgrade initialization must preserve existing media IDs');
check($db->querySingle("SELECT title FROM media_files WHERE id=42") === 'Legacy title', 'Upgrade initialization must preserve existing metadata');
$root = $media->getLibraryPayload();
check($root['folders'][0]['directory'] === 'nested' && $root['folders'][0]['item_count'] === 3, 'Folder counts must include files and child directories');
check($root['folder_tree'][0]['children'][0]['directory'] === 'nested/empty', 'Directory tree must preserve empty folders');
$before = $db->querySingle('SELECT total_changes()');
for ($i = 0; $i < 3; $i++) {
    $reader = new MediaManager();
    check($reader->summarize() === $summary, 'Repeated summary must be stable');
    check(count($reader->listDirectory('nested')['files']) === 2, 'Indexed nested listing must remain compatible');
    check(count($reader->listImageLibraryPaths()) === 2, 'Legacy image path list must remain compatible');
    check($reader->connectorResponse('nested')['success'] === true, 'Jodit connector must retain its response contract');
}
check($db->querySingle('SELECT total_changes()') === $before, 'Normal reads across instances must perform zero database writes');

$metadata = $media->updateFileMetadata('/uploads/alpha.png', 'Edited title', 'original.png');
$edited = $db->querySingle("SELECT * FROM media_files WHERE public_path='/uploads/alpha.png'", true);
$report = $media->rebuildIndex();
check($report === ['files' => 3, 'updated' => 0, 'removed' => 0], 'Explicit scan must skip unchanged media metadata');
check($db->querySingle("SELECT * FROM media_files WHERE public_path='/uploads/alpha.png'", true) === $edited, 'Rebuild must preserve titles, filenames, IDs and edit timestamps');

$media->createFolder('', 'created');
check((new MediaManager())->summarize()['folder_count'] === 3, 'Created folder must be indexed immediately');
$media->deleteFolder('created');
check((new MediaManager())->summarize()['folder_count'] === 2, 'Deleted folder must leave the index immediately');
expectFailure(fn() => $media->deleteFolder('nested'), 'Nonempty folder deletion must still be rejected');
$media->deleteFile('/uploads/nested/info.txt');
check(!is_file(APP_ROOT . '/uploads/nested/info.txt') && (new MediaManager())->summarize()['total_count'] === 2, 'File deletion must update both disk and index');

// External changes are intentionally reconciled only by explicit synchronization.
file_put_contents(APP_ROOT . '/uploads/external.png', $png);
file_put_contents(APP_ROOT . '/uploads/alpha.png', $png . 'changed');
unlink(APP_ROOT . '/uploads/nested/beta.png');
rmdir(APP_ROOT . '/uploads/nested/empty');
$before = $db->querySingle('SELECT total_changes()');
check((new MediaManager())->summarize()['total_count'] === 2, 'Ordinary reads must not run an implicit full scan');
check($db->querySingle('SELECT total_changes()') === $before, 'External changes must not cause writes during ordinary reads');
$report = $media->rebuildIndex();
check($report === ['files' => 2, 'updated' => 2, 'removed' => 1], 'Explicit rebuild must reconcile added, changed and removed files');
check($media->summarize()['folder_count'] === 1, 'Explicit rebuild must remove vanished folders');
check($db->querySingle("SELECT title FROM media_files WHERE public_path='/uploads/alpha.png'") === 'Edited title', 'Changed file must retain user metadata');

// A failed rebuild must not leave half of the old index deleted or changed.
$beforeRows = $db->querySingle('SELECT COUNT(*) FROM media_files');
file_put_contents(APP_ROOT . '/uploads/fail.png', $png);
$db->exec("CREATE TRIGGER fail_media BEFORE INSERT ON media_files WHEN NEW.public_path='/uploads/fail.png' BEGIN SELECT RAISE(ABORT, 'injected index failure'); END");
expectFailure(fn() => $media->rebuildIndex(), 'Failed rebuild must throw');
check($db->querySingle('SELECT COUNT(*) FROM media_files') === $beforeRows, 'Failed rebuild must restore prior index');
$db->exec('DROP TRIGGER fail_media');
check($media->rebuildIndex()['updated'] === 1, 'Rebuild must be retryable after failure');

$file = ['name' => 'one.png', 'type' => 'image/png', 'tmp_name' => '/tmp/fixture', 'error' => UPLOAD_ERR_OK, 'size' => 1];
check(MediaManager::normalizeUploadedFiles($file) === [$file], 'Single file shape must normalize');
check(MediaManager::normalizeUploadedFiles([$file]) === [$file], 'Normalized file arrays must remain accepted');
$nested = [];
foreach ($file as $key => $value) $nested[$key] = ['group' => [$value]];
check(normalize_files_array($nested) === [$file], 'Legacy normalizer must use the shared nested-file implementation');
check(MediaManager::normalizeUploadedFiles(['images' => $nested]) === [$file], 'Entire FILES payload must normalize');
check(save_uploaded_image(array_replace($file, ['error' => UPLOAD_ERR_INI_SIZE]))[0] === false, 'Legacy upload failure must remain a tuple');
expectFailure(fn() => $media->uploadFiles([$file]), 'Non-uploaded local files must still be rejected');

// Real CLI entry point, copied into the disposable site so production data is untouched.
copy($sourceRoot . '/shopagg', APP_ROOT . '/shopagg');
copy($sourceRoot . '/index.php', APP_ROOT . '/index.php');
file_put_contents(APP_ROOT . '/uploads/cli.png', $png);
$process = proc_open([PHP_BINARY, APP_ROOT . '/shopagg', 'media:reindex'], [1 => ['pipe', 'w'], 2 => ['pipe', 'w']], $pipes);
$output = stream_get_contents($pipes[1]);
$error = stream_get_contents($pipes[2]);
fclose($pipes[1]); fclose($pipes[2]);
check(proc_close($process) === 0, 'CLI reindex failed: ' . $error);
check((json_decode($output, true)['updated'] ?? null) === 1, 'CLI reindex must report imported external file');
echo "PASS media: {$checks} checks; normal reads wrote 0 rows\n";
