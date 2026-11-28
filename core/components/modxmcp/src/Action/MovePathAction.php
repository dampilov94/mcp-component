<?php
namespace ModxMCP\Action;

use ModxMCP\ApiException;
use ModxMCP\Context;
use ModxMCP\Files\FileRoot;
use ModxMCP\Files\FileSubject;
use ModxMCP\Schema;
use ModxMCP\Write\Writer;

final class MovePathAction extends FileWriteAction {
    public function name() { return 'move_path'; }

    public function destructive() { return true; }

    public function description() {
        return 'Rename or move a file or a whole directory within one media source. The target must not exist. '
            . 'The journal lets modx_undo move files back and recreate their parent paths. A move of an empty directory cannot be undone.';
    }

    public function inputSchema() {
        return Schema::obj(array(
            'source'  => Schema::int('Media source id.', array('minimum' => 1)),
            'path'    => Schema::str('Existing file or directory, relative to the source root.', array('minLength' => 1, 'maxLength' => 1000)),
            'to'      => Schema::str('New relative path.', array('minLength' => 1, 'maxLength' => 1000)),
            'dry_run' => Schema::bool('Report what would move without moving anything.'),
        ), array('source', 'path', 'to'));
    }

    public function run(array $args, Context $context) {
        $root = FileRoot::fromArgs($context, array('source' => $args['source']));
        $from = FileRoot::normalize($args['path']);
        $to = FileRoot::normalize($args['to']);
        $fromPath = $root->assertWritable($context, $from);
        $toPath = $root->assertWritable($context, $to);
        if (!file_exists($fromPath)) { throw new ApiException('not_found', "No '{$from}' in {$root->label}."); }
        if (file_exists($toPath)) { throw new ApiException('validation_failed', "'{$to}' already exists."); }
        if (strpos($to . '/', $from . '/') === 0) { throw new ApiException('validation_failed', 'A directory cannot be moved into itself.'); }

        $pairs = array();
        $hasEmpty = false;
        if (is_dir($fromPath)) {
            foreach ($root->filesBelow($context, $from, $to, 500, $hasEmpty) as $file) { $pairs[$file] = $to . substr($file, strlen($from)); }
        } else {
            $pairs[$from] = $to;
        }
        $emptyOnly = !$pairs;
        if ($hasEmpty) { $context->warnings[] = self::EMPTY_DIRECTORY_WARNING; }
        $dry = $this->isDryRun($args, $context);

        list($result, $info) = Writer::run($context, $this->name(), function ($tx) use ($root, $pairs, $fromPath, $toPath, $from, $to, $dry, $emptyOnly) {
            foreach ($pairs as $old => $new) {
                $tx->touchSubject(new FileSubject($root, $old));
                $tx->touchSubject(new FileSubject($root, $new));
            }
            if ($dry) {
                $files = array();
                foreach ($pairs as $old => $new) { $files[] = array('path' => $old, 'to' => $new); }
                return array('result' => array('files' => $files, 'reversible' => !$emptyOnly));
            }
            $parent = dirname($toPath);
            if (!is_dir($parent) && !@mkdir($parent, 0755, true) && !is_dir($parent)) { throw new \RuntimeException('Cannot create the target directory.'); }
            if (!@rename($fromPath, $toPath)) { throw new \RuntimeException("Cannot move '{$from}'."); }
            FileSubject::pruneEmptyDirectories(dirname($fromPath), $root->path);
            return array('result' => array(), 'summary' => "move {$from} to {$to}" . ($emptyOnly ? ' (empty directory)' : ''), 'informational' => $emptyOnly);
        }, $dry);
        if ($dry) { return $this->plan($context, $result); }
        return $this->filesWritten($info, !$emptyOnly);
    }
}
