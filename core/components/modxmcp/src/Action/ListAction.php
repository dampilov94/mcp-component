<?php
namespace ModxMCP\Action;

use ModxMCP\ApiException;
use ModxMCP\Context;
use ModxMCP\Kind\Objects;
use ModxMCP\Schema;

final class ListAction extends Action {
    public function name() { return 'list'; }

    public function group() { return 'objects'; }

    public function description() {
        return 'List objects of a kind with paging. `query` filters by name; `where` filters by exact field '
            . 'values. Returns the default list fields unless `fields` is given. Code is never listed; use modx_get.';
    }

    public function inputSchema() {
        return Schema::obj(array(
            'kind'   => Schema::str('Object kind; see modx_describe.', array('pattern' => '^[a-z][a-z0-9_]{0,63}$')),
            'query'  => Schema::str('Substring to search for in the name (for resources also alias and long title).', array('maxLength' => 200)),
            'where'  => Schema::obj(array(), array(), true) + array('description' => 'Exact matches, e.g. {"category": 3}.'),
            'fields' => Schema::arr(Schema::str(), 'Fields to return.', array('maxItems' => 40)),
            'limit'  => Schema::int('Page size, default 50.', array('minimum' => 1, 'maximum' => 200)),
            'start'  => Schema::int('Offset, default 0.', array('minimum' => 0)),
        ), array('kind'));
    }

    public function outputSchema() {
        return Schema::obj(array(
            'kind'       => Schema::str(),
            'total'      => Schema::int(),
            'items'      => Schema::arr(Schema::obj(array(), array(), true)),
            'next_start' => array('type' => array('integer', 'null')),
        ), array('kind', 'total', 'items', 'next_start'), true);
    }

    public function run(array $args, Context $context) {
        $kind = Objects::kind($context, $args['kind']);
        $definitions = $kind->fields();
        $modx = $context->modx;

        if (isset($args['fields'])) {
            $names = array_values(array_unique($args['fields']));
            foreach ($names as $name) {
                if (!isset($definitions[$name])) { throw new ApiException('validation_failed', "Unknown field '{$name}' for {$kind->name()}."); }
                if (!empty($definitions[$name]['write_only'])) { throw new ApiException('validation_failed', "Field '{$name}' is write-only and is never returned."); }
                if (!empty($definitions[$name]['code'])) { throw new ApiException('validation_failed', "Field '{$name}' holds code and cannot be listed; use modx_get or modx_view_code."); }
            }
        } else {
            $names = array();
            foreach ($definitions as $name => $definition) {
                if (!empty($definition['list'])) { $names[] = $name; }
            }
        }

        $criteria = array();
        $search = array();
        if (isset($args['query']) && $args['query'] !== '') {
            foreach ($kind->searchColumns() as $index => $column) {
                $search[($index ? 'OR:' : '') . $column . ':LIKE'] = '%' . strtr($args['query'], array('\\' => '\\\\', '%' => '\\%', '_' => '\\_')) . '%';
            }
        }
        foreach (isset($args['where']) ? $args['where'] : array() as $name => $value) {
            if (!isset($definitions[$name]) || !empty($definitions[$name]['code']) || isset($definitions[$name]['format'])
                || !empty($definitions[$name]['computed']) || !empty($definitions[$name]['no_filter'])
                || !empty($definitions[$name]['via']) || !empty($definitions[$name]['write_only']) || $definitions[$name]['type'] === 'object' || $definitions[$name]['type'] === 'json') {
                throw new ApiException('validation_failed', "Cannot filter {$kind->name()} by '{$name}'.");
            }
            if (!is_scalar($value)) { throw new ApiException('validation_failed', "Filter '{$name}' must be a scalar value."); }
            $criteria[$kind->column($name)] = is_bool($value) ? ($value ? 1 : 0) : $value;
        }

        $criteria = $kind->listCriteria($criteria);
        $limit = isset($args['limit']) ? $args['limit'] : 50;
        $start = isset($args['start']) ? $args['start'] : 0;
        $custom = $kind->customList($context, $criteria, isset($args['query']) ? (string) $args['query'] : '', $start, $limit);
        if ($custom !== null) {
            list($total, $objects) = $custom;
        } else {
            $query = $modx->newQuery($kind->modelClass());
            if ($criteria) { $query->where($criteria); }
            if ($search) { $query->where(array($search)); }
            $total = (int) $modx->getCount($kind->modelClass(), $query);
            // xPDO does not quote sort columns, and some are reserved words in MySQL (`key`).
            foreach ($kind->defaultSort() as $sort) { $query->sortby($modx->escape($sort[0]), $sort[1]); }
            $query->limit($limit, $start);
            $projection = $kind->listColumns($names);
            if ($projection !== null) { $query->select(array_map(array($modx, 'escape'), $projection)); }
            $objects = $modx->getCollection($kind->modelClass(), $query, $projection === null);
        }

        $items = array();
        try {
            $kind->prepareList($context, $objects, $names);
            foreach ($objects as $object) {
                $item = array();
                foreach ($names as $name) { $item[$name] = $kind->value($object, $name); }
                // Every item can be addressed: string-key kinds always carry their key.
                if ($kind->keyType() === 'string' && !array_key_exists('key', $item)) { $item = array('key' => $kind->publicKey($kind->keyOf($object))) + $item; }
                $redacted = $kind->redact($context, $object, $item, array());
                $items[] = $redacted[0] + $redacted[2];
            }
        } finally {
            $kind->finishList();
        }
        $next = $start + count($items);
        return array('kind' => $kind->name(), 'total' => $total, 'items' => $items, 'next_start' => $next < $total ? $next : null);
    }
}
