<?php
namespace ModxMCP\Action;

use ModxMCP\ApiException;
use ModxMCP\Context;
use ModxMCP\Files\FileRoot;
use ModxMCP\Files\FileSubject;
use ModxMCP\Schema;
use ModxMCP\Write\Writer;

final class DeletePathAction extends FileWriteAction {
    public function name() { return 'delete_path'; }

    public function destructive() { return true; }

    public function description() {
        return 'Delete a file, or a directory with everything in it, from a media source. Run with dry_run first '
            . 'to see the files. The journal lets modx_undo restore files and their parent paths. Empty directories '
            . 'and files over the journal size limit cannot be restored.';
    }

    public function inputSchema() {
        return Schema::obj(array(
            'source'  => Schema::int('Media source id.', array('minimum' => 1)),
            'path'    => Schema::str('File or directory relative to the source root.', array('minLength' => 1, 'maxLength' => 1000)),
            'dry_run' => Schema::bool('List what would be deleted without deleting anything.'),
        ), array('source', 'path'));
    }

    public function run(array $args, Context $context) {
        $root = FileRoot::fromArgs($context, array('source' => $args['source']));
        $relative = FileRoot::normalize($args['path']);
        $path = $root->assertWritable($context, $relative);
        if (is_link($root->path . '/' . $relative)) { throw new ApiException('validation_failed', "'{$relative}' is a symbolic link and cannot be deleted through the API."); }
        if (!file_exists($path)) { throw new ApiException('not_found', "No '{$relative}' in {$root->label}."); }
        $isDir = is_dir($path);
        $hasEmpty = false;
        $files = $isDir ? $root->filesBelow($context, $relative, null, 500, $hasEmpty) : array($relative);
        $emptyOnly = !$files;
        if ($hasEmpty) { $context->warnings[] = self::EMPTY_DIRECTORY_WARNING; }
        $dry = $this->isDryRun($args, $context);

        list($result, $info) = Writer::run($context, $this->name(), function ($tx) use ($root, $files, $path, $relative, $isDir, $dry, $emptyOnly) {
            $bytes = 0;
            foreach ($files as $file) {
                $state = $tx->touchSubject(new FileSubject($root, $file));
                $bytes += $state === null ? 0 : $state['size'];
            }
            if ($dry) {
                return array('result' => array(
                    'files' => array_map(function ($file) { return array('path' => $file, 'op' => 'delete'); }, array_slice($files, 0, 100)),
                    'count' => count($files), 'bytes' => $bytes, 'directory' => $isDir, 'reversible' => !$emptyOnly,
                ));
            }
            foreach ($files as $file) {
                $full = $root->resolveForWrite($file);
                if (!@unlink($full)) { throw new \RuntimeException("Cannot delete '{$file}'."); }
            }
            if ($isDir) { self::removeEmptyTree($path); }
            FileSubject::pruneEmptyDirectories(dirname($path), $root->path);
            $note = $emptyOnly ? ' (empty directory)' : ($isDir ? ' (' . count($files) . ' files)' : '');
            return array('result' => array(), 'summary' => "delete {$relative}" . $note, 'informational' => $emptyOnly);
        }, $dry);
        if ($dry) { return $this->plan($context, $result); }
        return $this->filesWritten($info, !$emptyOnly);
    }

    /** Remove a directory tree that no longer holds files. */
    private static function removeEmptyTree($dir) {
        foreach (array_diff((array) scandir($dir), array('.', '..')) as $name) {
            if (is_dir($dir . '/' . $name) && !is_link($dir . '/' . $name)) { self::removeEmptyTree($dir . '/' . $name); }
        }
        if (!@rmdir($dir)) { throw new \RuntimeException('Cannot remove the directory.'); }
    }
}
