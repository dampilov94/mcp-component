<?php
namespace ModxMCP\Action;

use ModxMCP\Context;
use ModxMCP\Draft\DraftStore;
use ModxMCP\Kind\Objects;
use ModxMCP\Schema;

/** The resource tree below a parent, bounded in depth and in total nodes. */
final class ResourceTreeAction extends Action {
    const NODE_LIMIT = 300;

    public function name() { return 'resource_tree'; }

    public function group() { return 'resources'; }

    public function description() {
        return 'Resource tree below a parent (default: the top level), up to `depth` levels and ' . self::NODE_LIMIT
            . ' nodes. Each node has id, title, alias, template, published/deleted flags, its child count and draft_of / draft_id for a draft or a page that has one, so a '
            . 'branch that was cut off can be expanded with another call. Use modx_list to search or filter resources.';
    }

    public function inputSchema() {
        return Schema::obj(array(
            'parent'  => Schema::int('Resource id to start below; 0 or omitted for the top level.', array('minimum' => 0)),
            'context' => Schema::str('Context key; default "web".', array('pattern' => '^[A-Za-z0-9_-]{1,100}$')),
            'depth'   => Schema::int('Levels to return, default 2.', array('minimum' => 1, 'maximum' => 5)),
        ));
    }

    public function outputSchema() {
        return Schema::obj(array(
            'parent'    => Schema::int(),
            'context'   => Schema::str(),
            'nodes'     => Schema::arr(Schema::obj(array(), array(), true)),
            'returned'  => Schema::int(),
            'truncated' => Schema::bool(),
        ), array('parent', 'context', 'nodes', 'returned', 'truncated'), true);
    }

    public function run(array $args, Context $context) {
        Objects::kind($context, 'resource');
        $parent = isset($args['parent']) ? $args['parent'] : 0;
        $contextKey = isset($args['context']) ? $args['context'] : 'web';
        $depth = isset($args['depth']) ? $args['depth'] : 2;
        $count = 0;
        $truncated = false;
        try {
            $marks = (new DraftStore($context->modx))->marks();
        } catch (\Throwable $e) {
            $marks = array();   // the markers are a convenience; the tree never fails because of them
        }
        $nodes = $this->level($context->modx, $parent, $contextKey, $depth, $count, $truncated, $marks);
        return array('parent' => $parent, 'context' => $contextKey, 'nodes' => $nodes, 'returned' => $count, 'truncated' => $truncated);
    }

    private function level(\modX $modx, $parent, $contextKey, $depth, &$count, &$truncated, array $marks) {
        $query = $modx->newQuery('modResource');
        $query->where(array('parent' => $parent, 'context_key' => $contextKey));
        $query->select(array('id', 'pagetitle', 'alias', 'template', 'published', 'deleted', 'hidemenu', 'class_key'));
        $query->sortby('menuindex', 'ASC');
        $query->sortby('id', 'ASC');
        $query->limit(self::NODE_LIMIT - $count + 1);
        $resources = $modx->getCollection('modResource', $query, false);
        $ids = array_map(function ($resource) { return (int) $resource->get('id'); }, $resources);
        $childCounts = $this->childCounts($modx, $ids);
        $nodes = array();
        foreach ($resources as $resource) {
            if ($count >= self::NODE_LIMIT) { $truncated = true; break; }
            $count++;
            $id = (int) $resource->get('id');
            $children = $childCounts[$id] ?? 0;
            $node = array(
                'id' => $id, 'pagetitle' => (string) $resource->get('pagetitle'), 'alias' => (string) $resource->get('alias'),
                'template' => (int) $resource->get('template'), 'published' => (bool) $resource->get('published'),
                'children' => $children,
            );
            if (isset($marks[$id])) { $node += $marks[$id]; }
            if ($resource->get('deleted')) { $node['deleted'] = true; }
            if ($resource->get('hidemenu')) { $node['hidemenu'] = true; }
            if ((string) $resource->get('class_key') !== 'modDocument') { $node['class_key'] = (string) $resource->get('class_key'); }
            if ($children > 0 && $depth > 1) {
                $node['nodes'] = $this->level($modx, $id, $contextKey, $depth - 1, $count, $truncated, $marks);
            }
            $nodes[] = $node;
        }
        return $nodes;
    }

    private function childCounts(\modX $modx, array $ids): array {
        if (!$ids) { return array(); }
        $out = array();
        $query = $modx->newQuery('modResource', array('parent:IN' => $ids));
        $query->select(array('parent', 'COUNT(*) AS child_count'));
        $query->groupby('parent');
        if ($query->prepare() && $query->stmt->execute()) {
            while ($row = $query->stmt->fetch(\PDO::FETCH_ASSOC)) { $out[(int) $row['parent']] = (int) $row['child_count']; }
            return $out;
        }
        foreach ($ids as $id) { $out[$id] = (int) $modx->getCount('modResource', array('parent' => $id)); }
        return $out;
    }
}
