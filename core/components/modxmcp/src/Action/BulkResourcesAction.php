<?php
namespace ModxMCP\Action;

use ModxMCP\ApiException;
use ModxMCP\Context;
use ModxMCP\Draft\DraftStore;
use ModxMCP\Kind\Objects;
use ModxMCP\Schema;
use ModxMCP\Write\Writer;

/** One operation on many resources, as a single changeset: all of it happens, or none. */
final class BulkResourcesAction extends WriteAction {
    const OPERATIONS = array('publish', 'unpublish', 'set_template', 'move', 'reorder', 'delete', 'undelete');

    public function name() { return 'bulk_resources'; }

    public function group() { return 'resources'; }

    public function destructive() { return true; }

    public function description() {
        return 'Apply one operation to several resources in a single changeset (one modx_undo reverts all): '
            . 'publish, unpublish, set_template (needs `template`), move (needs `parent`), reorder (menu order = the '
            . 'order of `ids`), delete (to trash, with children), undelete. If any resource fails, nothing is changed. '
            . 'Find the ids with modx_list or modx_resource_tree first.';
    }

    public function inputSchema() {
        return Schema::obj(array(
            'operation' => array('type' => 'string', 'enum' => self::OPERATIONS),
            'ids'       => Schema::arr(Schema::int(null, array('minimum' => 1)), 'Resource ids.', array('maxItems' => 200)),
            'template'  => Schema::int('For set_template: template id, 0 for none.', array('minimum' => 0)),
            'parent'    => Schema::int('For move: new parent id, 0 for the top level.', array('minimum' => 0)),
            'dry_run'   => Schema::bool('Report what would change without changing anything.'),
            'force'     => Schema::bool('Write even though a resource is open in the manager.'),
        ), array('operation', 'ids'));
    }

    public function outputSchema() {
        return Schema::obj(array(
            'operation'    => Schema::str(),
            'count'        => Schema::int(),
            'objects'      => Schema::arr(Schema::obj(array(), array(), true)),
            'changeset_id' => array('type' => array('integer', 'null')),
            'dry_run'      => Schema::bool(),
        ), array('operation', 'count', 'objects'), true);
    }

    public function run(array $args, Context $context) {
        $kind = Objects::kind($context, 'resource', true);
        $operation = $args['operation'];
        $ids = array_values(array_unique($args['ids']));
        if (!$ids) { throw new ApiException('validation_failed', 'ids must not be empty.'); }
        if ($operation === 'set_template' && !isset($args['template'])) { throw new ApiException('validation_failed', 'set_template needs `template`.'); }
        if ($operation === 'move' && !isset($args['parent'])) { throw new ApiException('validation_failed', 'move needs `parent`.'); }
        $dry = $this->isDryRun($args, $context);
        $modx = $context->modx;
        // A draft never has children.
        if ($operation === 'move' && $args['parent'] > 0 && (new DraftStore($modx))->isDraft($args['parent'])) {
            throw new ApiException('validation_failed', "Resource {$args['parent']} is a draft and cannot be the parent of a page.");
        }

        list($result, $info) = Writer::run($context, $this->name(), function ($tx) use ($context, $modx, $kind, $operation, $ids, $args, $dry) {
            $tx->deferCacheRefresh();
            $plan = array();
            $publish = array();
            $delete = array();
            // All of it or none: one resource that a person has open stops the whole operation, naming every such resource.
            $open = array();
            if (!$dry) {
                foreach ($ids as $id) {
                    $who = $kind->openInManager($modx, $id);
                    if ($who) { $open[$id] = $who; }
                }
                if ($open && empty($args['force'])) {
                    $first = reset($open);
                    $items = array();
                    foreach ($open as $id => $who) { $items[] = array('id' => $id, 'user_id' => $who['user_id'], 'username' => $who['username']); }
                    throw new ApiException('locked', 'Resource ' . implode(', ', array_keys($open)) . ' is open in the manager by ' . $first['username']
                        . '. Their next save would overwrite this change. Nothing was changed. Ask them to close it, or repeat with force:true.',
                        array('reason' => 'open_in_manager', 'user_id' => $first['user_id'], 'username' => $first['username'], 'items' => $items));
                }
                foreach ($open as $id => $who) {
                    $context->warnings[] = "resource {$id} is open in the manager by {$who['username']}; written anyway because force is set.";
                }
            }
            foreach ($ids as $position => $id) {
                $before = $tx->touch($kind, $id);
                if ($before === null) { throw new ApiException('not_found', "No resource with id {$id}. Nothing was changed."); }
                $fields = $before['fields'];
                $columns = array();
                switch ($operation) {
                    case 'publish':      $columns = array('published' => 1); break;
                    case 'unpublish':    $columns = array('published' => 0); break;
                    case 'set_template': $columns = array('template' => $args['template']); break;
                    case 'move':         $columns = array('parent' => $args['parent']); break;
                    case 'reorder':      $columns = array('menuindex' => $position); break;
                }
                if ($columns && ($dry || $operation === 'publish')) {
                    $kind->assertUpdatable($modx, Objects::resolveKey($context, $kind, $id), $columns);
                }
                $would = array();
                foreach ($columns as $column => $value) {
                    if ((string) $fields[$column] !== (string) $value) { $would[] = $column; }
                }
                if ($operation === 'delete') {
                    if ($fields['deleted'] !== '1') {
                        $kind->guardDeleteCascade($modx, $tx, $id);
                        $would[] = 'deleted';
                    } else {
                        $kind->assertObjectWritable($modx, Objects::resolveKey($context, $kind, $id), 'delete');
                    }
                }
                if ($operation === 'undelete' && $fields['deleted'] === '1') { $would[] = 'deleted'; }
                $plan[] = array('id' => $id, 'pagetitle' => $fields['pagetitle'], 'would_change' => $would) + ($dry ? Objects::openPlan($context, $kind, $id) : array());
                if ($dry || !$would) { continue; }
                if ($operation === 'delete') {
                    $delete[] = $id;
                } elseif ($operation === 'undelete') {
                    foreach ($kind->alsoAffected($modx, $id, array(), $operation) as $other) { $tx->touch($kind, $other); }
                    $cache = $tx->processorCacheOptions($kind, Objects::resolveKey($context, $kind, $id), $operation);
                    Objects::process($modx, 'resource/' . $operation, array('id' => $id) + $cache);
                } elseif ($operation === 'publish') {
                    $publish[] = $id;
                } else {
                    Objects::save($context, $tx, $kind, $id, $columns, array());
                }
            }
            // Check every candidate before any update processor publishes a page.
            foreach ($publish as $id) {
                Objects::save($context, $tx, $kind, $id, array('published' => 1), array());
            }
            // All selected subtrees were checked before entering a processor.
            foreach ($delete as $id) {
                $object = Objects::resolveKey($context, $kind, $id);
                if ($object->get('deleted')) { continue; } // Already trashed by an earlier selected ancestor.
                $cache = $tx->processorCacheOptions($kind, $object, 'delete');
                Objects::process($modx, 'resource/delete', array('id' => $id) + $cache);
            }
            return array('result' => $plan, 'summary' => "{$operation} " . count($ids) . ' resources');
        }, $dry);

        if ($dry) {
            return $this->plan($context, array('operation' => $operation, 'count' => count($result), 'objects' => $result, 'reversible' => true));
        }
        $objects = array();
        foreach ($info['changes'] as $change) {
            $objects[] = array('id' => $change['id'], 'changed' => $change['changed'], 'revision' => $change['revision']);
        }
        return array('operation' => $operation, 'count' => count($objects), 'objects' => $objects, 'changeset_id' => $info['changeset_id']);
    }
}
