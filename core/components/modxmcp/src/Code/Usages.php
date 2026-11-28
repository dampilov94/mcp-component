<?php
namespace ModxMCP\Code;

use ModxMCP\ApiException;
use ModxMCP\Context;
use ModxMCP\Graph\IntegrationReferences;
use ModxMCP\Kind\Kind;
use ModxMCP\Kind\Objects;
use ModxMCP\Kind\Properties;
use ModxMCP\Kind\PropertySets;
use ModxMCP\Kind\Secrets;

/** Shared, read-only textual and structural usage lookup. */
final class Usages {
    public static function supports(Kind $kind): bool {
        return in_array($kind->name(), array('chunk', 'snippet', 'tv', 'resource', 'template', 'category'), true);
    }
    private static function patterns($kind, $name, $id, $unicode) {
        $n = preg_quote($name, '/');
        $boundary = $unicode ? ReferenceRewriter::B : '[A-Za-z0-9_.\/-]';
        $end = '(?!' . $boundary . ')';
        $quoted = '(?:\'' . $n . '\'|"' . $n . '")';
        if ($kind === 'resource') {
            return array('tag' => '\[\[!?~' . $id . '(?![0-9])', 'api' => '\bmakeUrl\s*\(\s*' . $id . '(?![0-9])',
                'fenom' => '(?<![0-9])' . $id . '\s*\|\s*url\b');
        }
        if ($kind === 'tv') {
            return array('tag' => '\[\[!?\*' . $n . $end, 'api' => '\bgetTVValue\s*\(\s*' . $quoted,
                'fenom' => '\bresource\.' . $n . $end,
                'property' => '&(?i:includeTVs|processTVs|tvFilters)\s*=\s*`[^`]*?(?<!' . $boundary . ')' . $n . $end . '[^`]*`');
        }
        if ($kind === 'chunk' || $kind === 'snippet') {
            // Fenom (pdoTools): {include 'x'}, {insert 'x'}, {extends 'x'}, {'chunk:x'}-style provider prefixes, 'x' | chunk, a 'tpl' => 'x' array value;
            // a snippet is also called as runSnippet('!x'), and parseChunk() takes a chunk like getChunk().
            $chunkQuoted = '(?:\'(?:chunk:)?' . $n . '\'|"(?:chunk:)?' . $n . '")';
            $snippetQuoted = '(?:\'!?' . $n . '\'|"!?' . $n . '")';
            return array('tag' => '\[\[!?' . ($kind === 'chunk' ? '\$' : '') . $n . $end,
                'api' => $kind === 'chunk' ? '\b(?:getChunk|parseChunk)\s*\(\s*' . $quoted : '\brunSnippet\s*\(\s*' . $snippetQuoted,
                'property' => '`' . $n . '`',
                'fenom' => $kind === 'chunk'
                    ? '\{(?:include|insert|extends)\s+' . $chunkQuoted . '|' . $quoted . '\s*\|\s*chunk\b|[\'"][A-Za-z0-9_]*(?i:tpl|chunk|wrapper)[A-Za-z0-9_]*[\'"]\s*=>\s*' . $quoted
                    : $snippetQuoted . '\s*\|\s*snippet\b');
        }
        if ($kind === 'template') {
            return array('fenom' => '\{(?:include|extends)\s+(?:\'template:' . $n . '\'|"template:' . $n . '")');
        }
        return array();
    }
    /** Replace ignored text with inert bytes of the same length, preserving offsets in the original. */
    private static function scannable($code) {
        $spans = ReferenceRewriter::ignoredSpans($code);
        usort($spans, function ($a, $b) { return $a[0] <=> $b[0]; });
        $out = '';
        $offset = 0;
        foreach ($spans as list($start, $end)) {
            if ($end <= $offset) { continue; }
            $start = max($start, $offset);
            $out .= substr($code, $offset, $start - $offset) . str_repeat("\0", $end - $start);
            $offset = $end;
        }
        return $out . substr($code, $offset);
    }

    private static function matches($code, array $unicode, array $ascii) {
        $code = str_replace(array("\r\n", "\r"), "\n", $code);
        $flags = $unicode && preg_match('//u', $code) === 1 ? 'u' : '';
        $scan = self::scannable($code);
        $hits = array();
        foreach (($flags === '' ? $ascii : $unicode) as $via => $pattern) {
            preg_match_all('/' . $pattern . '/' . $flags, $scan, $found, PREG_OFFSET_CAPTURE);
            foreach ($found[0] as $match) { $hits[] = array('offset' => $match[1], 'via' => $via); }
        }
        usort($hits, function ($a, $b) { return $a['offset'] <=> $b['offset']; });
        $matches = array();
        foreach (array_slice($hits, 0, 5) as $hit) {
            $before = substr($code, 0, $hit['offset']);
            $last = strrpos($before, "\n");
            $start = $last === false ? 0 : $last + 1;
            $end = strpos($code, "\n", $hit['offset']);
            $line = $end === false ? substr($code, $start) : substr($code, $start, $end - $start);
            $matches[] = array('line' => substr_count($before, "\n") + 1,
                'text' => CodeSearch::excerpt($line, $hit['offset'] - $start), 'via' => $hit['via']);
        }
        return array(count($hits), $matches);
    }
    private static function ids($modx, $class, array $where, $column) {
        $ids = array();
        foreach ($modx->getCollection($class, $where) as $row) { $ids[] = (int) $row->get($column); }
        sort($ids, SORT_NUMERIC);
        return $ids;
    }
    private static function extra(Context $context, $kind, $id) {
        $modx = $context->modx;
        if ($kind === 'template') {
            $query = $modx->newQuery('modResource', array('template' => $id, 'deleted' => 0));
            $count = (int) $modx->getCount('modResource', $query);
            $query->sortby('id', 'ASC');
            $query->limit(20);
            $ids = array();
            foreach ($modx->getCollection('modResource', $query) as $row) { $ids[] = (int) $row->get('id'); }
            return array('resources' => $count, 'resource_ids' => $ids,
                'tvs' => self::ids($modx, 'modTemplateVarTemplate', array('templateid' => $id), 'tmplvarid'));
        }
        if ($kind === 'tv') {
            return array('templates' => self::ids($modx, 'modTemplateVarTemplate', array('tmplvarid' => $id), 'templateid'),
                'resources_with_value' => (int) $modx->getCount('modTemplateVarResource', array('tmplvarid' => $id)));
        }
        if ($kind === 'category') {
            $out = array();
            foreach (array('chunks' => 'modChunk', 'snippets' => 'modSnippet', 'templates' => 'modTemplate', 'plugins' => 'modPlugin', 'tvs' => 'modTemplateVar') as $key => $class) {
                $out[$key] = (int) $modx->getCount($class, array('category' => $id));
            }
            $out['subcategories'] = (int) $modx->getCount('modCategory', array('parent' => $id));
            return $out;
        }
        return $kind === 'resource' ? array('children' => (int) $modx->getCount('modResource', array('parent' => $id))) : new \stdClass();
    }

    private static function readable(Context $context, $name) {
        try { return Objects::kind($context, $name); } catch (ApiException $e) { return null; }
    }

    private static function propertyMatches($object, $name): iterable {
        foreach (Properties::redactCredentials(Properties::stored($object)) as $key => $entry) {
            $value = $entry['value'] ?? null;
            if (preg_match(ReferenceRewriter::TEMPLATE_KEY, $key) && is_scalar($value)
                && $value !== Secrets::HIDDEN && trim((string) $value) === $name) {
                yield array('text' => 'properties.' . $key, 'via' => 'property');
            }
        }
    }

    private static function structuredMatches(Context $context, Kind $kind, $object, $targetKind, $name, $id): iterable {
        switch ($kind->name()) {
            case 'tv':
                if ($targetKind === 'chunk') {
                    yield from self::propertyMatches($object, $name);
                    $boundary = ReferenceRewriter::B;
                    foreach (array('elements', 'default_text') as $field) {
                        $text = (string) $kind->value($object, $field);
                        if (preg_match('/^\s*(?i:@CHUNK)\s+' . preg_quote($name, '/') . '(?!' . $boundary . ')/u', $text)) {
                            yield array('text' => $field, 'via' => 'binding');
                        }
                    }
                }
                foreach (IntegrationReferences::migxReferences($kind->value($object, 'input_properties')) as $ref) {
                    if ($ref['kind'] === $targetKind && $ref['name'] === $name) {
                        yield array('text' => 'input_properties', 'via' => 'migx');
                    }
                }
                break;
            case 'property_set':
                yield from self::propertyMatches($object, $name);
                break;
            case 'system_setting':
                if (preg_match('/tpl|chunk|template/i', $kind->keyOf($object))) {
                    list($fields) = $kind->redact($context, $object, array('value' => $kind->value($object, 'value')), array());
                    if ($fields['value'] !== Secrets::HIDDEN && trim($fields['value']) === $name) {
                        yield array('text' => 'value', 'via' => 'setting');
                    }
                }
                break;
            case 'ms2_order_status':
                foreach (array('body_user', 'body_manager') as $field) {
                    if ((int) $object->get($field) === $id) { yield array('text' => $field, 'via' => 'ms2_order_status'); }
                }
                break;
        }
    }

    private static function appendMatches(array &$matches, &$count, iterable $more) {
        foreach ($more as $match) {
            ++$count;
            if (count($matches) < 5) { $matches[] = $match; }
        }
    }

    private static function source(Kind $kind, $object, $static, $count, array $matches) {
        return array('kind' => $kind->name(), $kind->keyField() => $kind->keyOf($object),
            'name' => (string) $kind->value($object, $kind->nameField()), 'static' => $static,
            'match_count' => $count, 'matches' => $matches);
    }

    public static function find(Context $context, Kind $targetKind, $target, $limit): array {
        $id = (int) $target->get('id');
        $name = (string) $targetKind->value($target, $targetKind->nameField());
        $targetType = $targetKind->name();
        $patterns = self::patterns($targetType, $name, $id, false);
        $unicode = preg_match('//u', $name) === 1 ? self::patterns($targetType, $name, $id, true) : array();
        $usages = array();
        $truncated = false;
        $structural = array();
        if (in_array($targetType, array('resource', 'snippet', 'chunk', 'template', 'tv'), true)) {
            foreach (IntegrationReferences::scan($context->modx) as $ref) {
                if ($ref['kind'] !== $targetType || (isset($ref['id']) ? $ref['id'] !== $id : $ref['name'] !== $name)) { continue; }
                $label = $ref['source'] . ' #' . $ref['source_id'];
                if (!isset($structural[$label])) {
                    if (count($structural) === $limit) { $truncated = true; break; }
                    $structural[$label] = array('kind' => $ref['source'], 'id' => $ref['source_id'], 'name' => $label,
                        'static' => false, 'match_count' => 0, 'matches' => array());
                }
                ++$structural[$label]['match_count'];
                if (count($structural[$label]['matches']) < 5) {
                    $structural[$label]['matches'][] = array('text' => $ref['field'], 'via' => $ref['source']);
                }
            }
            if ($patterns && !$truncated && self::readable($context, 'vp_handler')) {
                foreach (IntegrationReferences::dynamicHandlers($context->modx) as $handler) {
                    list($count, $matches) = self::matches((string) $handler->get('content'), $unicode, $patterns);
                    if (!$count) { continue; }
                    $handlerId = (int) $handler->get('id');
                    $label = 'vp_handler #' . $handlerId;
                    if (!isset($structural[$label]) && count($structural) === $limit) { $truncated = true; break; }
                    $entry = $structural[$label] ?? array('kind' => 'vp_handler', 'id' => $handlerId, 'name' => (string) $handler->get('name'),
                        'static' => false, 'match_count' => 0, 'matches' => array());
                    $entry['match_count'] += $count;
                    $entry['matches'] = array_slice(array_merge($entry['matches'], $matches), 0, 5);
                    $structural[$label] = $entry;
                }
            }
            $usages = array_values($structural);
        }
        if ($patterns && !$truncated) {
            $kinds = CodeSearch::kinds($context, array('chunk', 'snippet', 'template', 'plugin', 'resource'));
            foreach ($kinds as $kind) {
                $hits = array();
                foreach (CodeSearch::objects($context, $kind, $targetType === 'resource' ? (string) $id : $name) as $entry) {
                    list($object, $content) = $entry;
                    if ($kind->name() === $targetType && (int) $object->get('id') === $id) { continue; }
                    list($count, $matches) = $content[3] ? array(0, array()) : self::matches($content[0], $unicode, $patterns);
                    if ($targetType === 'chunk' && isset(PropertySets::ELEMENTS[$kind->name()])) {
                        self::appendMatches($matches, $count, self::propertyMatches($object, $name));
                    }
                    if (!$count) { continue; }
                    if (count($usages) + count($hits) === $limit) { $truncated = true; break; }
                    $hits[] = self::source($kind, $object, $content[1], $count, $matches);
                }
                usort($hits, function ($a, $b) { return strcmp($a['name'], $b['name']) ?: $a['id'] <=> $b['id']; });
                $usages = array_merge($usages, $hits);
                if ($truncated) { break; }
            }
        }
        $sources = $targetType === 'chunk' ? array('tv', 'property_set', 'system_setting', 'ms2_order_status') : ($targetType === 'tv' ? array('tv') : array());
        foreach ($sources as $source) {
            if ($truncated) { break; }
            $kind = self::readable($context, $source);
            if (!$kind) { continue; }
            $query = $context->modx->newQuery($kind->modelClass());
            $query->sortby($context->modx->escape($kind->keyColumn()), 'ASC');
            if ($source === 'ms2_order_status') { $query->where(array(array('body_user' => $id, 'OR:body_manager' => $id))); }
            foreach ($context->modx->getIterator($kind->modelClass(), $query) as $object) {
                if ($source === $targetType && $kind->keyOf($object) === $id) { continue; }
                $count = 0;
                $matches = array();
                self::appendMatches($matches, $count, self::structuredMatches($context, $kind, $object, $targetType, $name, $id));
                if (!$count) { continue; }
                if (count($usages) === $limit) { $truncated = true; break; }
                $usages[] = self::source($kind, $object, false, $count, $matches);
            }
        }
        return array('objects' => count($usages),
            'truncated' => $truncated, 'usages' => $usages, 'extra' => self::extra($context, $targetKind->name(), $id));
    }
}
