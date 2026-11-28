<?php
namespace ModxMCP\Action;

use ModxMCP\ApiException;
use ModxMCP\Context;
use ModxMCP\Kind\Objects;
use ModxMCP\Kind\ResourceKind;
use ModxMCP\Schema;
use ModxMCP\Write\Transaction;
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
            'locked_resources' => Schema::arr(Schema::obj(array(), array(), true)),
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
        $prepare = function ($tx) use ($context, $modx, $kind, $operation, $ids, $args, $dry) {
            $states = array();
            foreach ($ids as $id) {
                $states[$id] = $tx->touch($kind, $id);
                if ($states[$id] === null) { throw new ApiException('not_found', "No resource with id {$id}. Nothing was changed."); }
            }
            $this->assertDestination($modx, $tx, $kind, $ids, $operation, $args);
            $plan = array();
            $writes = array();
            $lockIds = array_fill_keys($ids, true);
            foreach ($ids as $position => $id) {
                $fields = $states[$id]['fields'];
                $columns = array();
                switch ($operation) {
                    case 'publish':      $columns = array('published' => 1); break;
                    case 'unpublish':    $columns = array('published' => 0); break;
                    case 'set_template': $columns = array('template' => $args['template']); break;
                    case 'move':         $columns = array('parent' => $args['parent']); break;
                    case 'reorder':      $columns = array('menuindex' => $position); break;
                }
                $would = array();
                foreach ($columns as $column => $value) {
                    if ((string) $fields[$column] !== (string) $value) { $would[] = $column; }
                }
                $affected = array();
                if ($columns && ($dry || $would || $operation === 'publish')) {
                    $kind->assertUpdatable($modx, Objects::resolveKey($context, $kind, $id), $columns);
                }
                if ($operation === 'delete') {
                    if ($fields['deleted'] !== '1') {
                        $affected = $kind->guardDeleteCascade($modx, $tx, $id);
                        $would[] = 'deleted';
                    } else {
                        $kind->assertObjectWritable($modx, Objects::resolveKey($context, $kind, $id), 'delete');
                    }
                }
                if ($operation === 'undelete' && $fields['deleted'] === '1') { $would[] = 'deleted'; }
                $plan[$id] = array('id' => $id, 'pagetitle' => $fields['pagetitle'], 'would_change' => $would);
                if (!$would) { continue; }
                $writes[$id] = $columns;
                if ($operation !== 'delete') {
                    $affected = $kind->alsoAffected($modx, $id, $columns, $columns ? 'update' : $operation);
                    foreach ($affected as $other) { $tx->touch($kind, $other); }
                }
                $lockIds += array_fill_keys($affected, true);
            }
            $open = array();
            foreach ($lockIds as $id => $unused) {
                $who = $kind->openInManager($modx, $id);
                if (!$who) { continue; }
                $open[$id] = array('id' => $id) + $who;
                if ($dry && isset($plan[$id])) { $plan[$id]['open_in_manager'] = $who; }
            }
            if (!$dry && $open && empty($args['force'])) {
                $first = reset($open);
                throw new ApiException('locked', 'Resource ' . implode(', ', array_keys($open)) . ' is open in the manager by ' . $first['username']
                    . '. Their next save would overwrite this change. Nothing was changed. Ask them to close it, or repeat with force:true.',
                    array('reason' => 'open_in_manager', 'user_id' => $first['user_id'], 'username' => $first['username'], 'items' => array_values($open)));
            }
            return array(array_values($plan), $writes, array_values($open));
        };
        list($result, $info) = Writer::run($context, $this->name(), function ($tx) use ($context, $kind, $operation, $ids, $dry, $prepare) {
            list($plan, $writes, $open) = $dry ? $prepare($tx) : $tx->preflight($prepare);
            if ($dry) { return array('result' => array($plan, $open)); }
            foreach ($open as $lock) {
                $context->warnings[] = "resource {$lock['id']} is open in the manager by {$lock['username']}; proceeding because force is set.";
            }
            $tx->deferCacheRefresh();
            foreach ($writes as $id => $columns) {
                if ($columns) {
                    Objects::save($context, $tx, $kind, $id, $columns, array());
                    continue;
                }
                $object = Objects::resolveKey($context, $kind, $id);
                // A selected ancestor can already have performed the transition on this resource.
                if ((bool) $object->get('deleted') === ($operation === 'delete')) { continue; }
                $cache = $tx->processorCacheOptions($kind, $object, $operation);
                Objects::process($context->modx, 'resource/' . $operation, array('id' => $id) + $cache);
            }
            return array('result' => array(), 'summary' => "{$operation} " . count($ids) . ' resources');
        }, $dry);

        if ($dry) {
            list($plan, $open) = $result;
            return $this->plan($context, array('operation' => $operation, 'count' => count($plan), 'objects' => $plan, 'reversible' => true)
                + ($open ? array('locked_resources' => $open) : array()));
        }
        $objects = array();
        foreach ($info['changes'] as $change) {
            $objects[] = array('id' => $change['id'], 'changed' => $change['changed'], 'revision' => $change['revision']);
        }
        return array('operation' => $operation, 'count' => count($objects), 'objects' => $objects, 'changeset_id' => $info['changeset_id']);
    }

    private function assertDestination(\modX $modx, Transaction $tx, ResourceKind $kind, array $ids, $operation, array $args) {
        if ($operation === 'set_template' && $args['template'] > 0 && !$modx->getCount('modTemplate', array('id' => $args['template']))) {
            throw new ApiException('validation_failed', "No template with id {$args['template']}. Nothing was changed.");
        }
        if ($operation !== 'move' || !$args['parent']) { return; }
        $seen = array_fill_keys($ids, true);
        $parent = $args['parent'];
        while ($parent > 0) {
            if (isset($seen[$parent])) { throw new ApiException('validation_failed', 'The move would create a cycle in the resource tree. Nothing was changed.'); }
            $seen[$parent] = true;
            $tx->lock('resource:' . $parent);
            $resource = $kind->findByKey($modx, $parent);
            if (!$resource) { throw new ApiException('validation_failed', "No parent resource with id {$parent}. Nothing was changed."); }
            $parent = (int) $resource->get('parent');
        }
        $kind->assertColumns(array('parent' => $args['parent']), false);
    }
}
