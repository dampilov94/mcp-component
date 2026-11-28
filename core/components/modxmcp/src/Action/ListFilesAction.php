<?php
namespace ModxMCP\Action;

use ModxMCP\ApiException;
use ModxMCP\Context;
use ModxMCP\Files\FileRoot;
use ModxMCP\Schema;

final class ListFilesAction extends Action {
    public function name() { return 'list_files'; }

    public function group() { return 'files'; }

    public function description() {
        return 'List a directory of a media source, or of an installed component\'s code (read-only). '
            . 'Returns the root id and its display label. Directories first. Visible symbolic links include only the name and type.';
    }

    public function inputSchema() {
        return Schema::obj(FileRoot::inputProperties() + array(
            'path'  => Schema::str('Directory relative to the root; omit for the root.', array('maxLength' => 1000)),
            'limit' => Schema::int('Default 200.', array('minimum' => 1, 'maximum' => 1000)),
        ));
    }

    public function outputSchema() {
        return Schema::obj(array(
            'root' => Schema::str('Root id, e.g. s3.'), 'label' => Schema::str(), 'path' => Schema::str(), 'writable' => Schema::bool(),
            'entries' => Schema::arr(Schema::obj(array(), array(), true)), 'total' => Schema::int(), 'truncated' => Schema::bool(),
        ), array('root', 'label', 'path', 'entries', 'total', 'truncated'), true);
    }

    public function run(array $args, Context $context) {
        $root = FileRoot::fromArgs($context, $args);
        $relative = FileRoot::normalize(isset($args['path']) ? $args['path'] : '');
        $dir = $root->resolve($relative);
        if (!is_dir($dir)) { throw new ApiException('not_found', "No directory '{$relative}' in {$root->label}."); }
        $limit = isset($args['limit']) ? $args['limit'] : 200;
        $entries = array();
        $children = @scandir($dir);
        if ($children === false) { throw new ApiException('validation_failed', 'Cannot read the directory.'); }
        foreach (array_diff($children, array('.', '..')) as $name) {
            if (strpos($name, '\\') !== false || preg_match(FileRoot::SECRET_NAMES, $name)) { continue; }
            $full = $dir . '/' . $name;
            clearstatcache(true, $full);
            try {
                $root->resolve($relative === '' ? $name : $relative . '/' . $name);
            } catch (ApiException $e) { continue; }
            $stat = @lstat($full);
            if ($stat === false) { continue; }
            $mode = $stat['mode'] & 0170000;
            if ($mode === 0120000) {
                $entries[] = array('name' => $name, 'type' => 'link');
                continue;
            }
            $isDir = $mode === 0040000;
            $entry = array('name' => $name, 'type' => $isDir ? 'dir' : 'file');
            if (!$isDir) { $entry['size'] = (int) $stat['size']; }
            $entry['modified'] = date('c', (int) $stat['mtime']);
            $entries[] = $entry;
        }
        usort($entries, function ($a, $b) {
            return ($a['type'] === 'dir' ? 0 : 1) - ($b['type'] === 'dir' ? 0 : 1) ?: strcmp($a['name'], $b['name']);
        });
        $total = count($entries);
        return array(
            'root' => $root->id, 'label' => $root->label, 'path' => $relative, 'writable' => $root->writable,
            'entries' => array_slice($entries, 0, $limit), 'total' => $total, 'truncated' => $total > $limit,
        );
    }
}
