<?php
namespace ModxMCP\Action;

use ModxMCP\ApiException;
use ModxMCP\Context;
use ModxMCP\Kind\Objects;
use ModxMCP\Kind\PluginKind;
use ModxMCP\Kind\PropertySetKind;
use ModxMCP\Schema;
use ModxMCP\Write\Writer;

final class DuplicateAction extends WriteAction {
    public function name() { return 'duplicate'; }

    public function description() {
        return 'Copy one object including its writable relations; the copy is named new_name or "<name> copy". '
            . 'A resource copy is unpublished, unscheduled and has no children; a static element copy is not static. '
            . 'Reversible with modx_undo.';
    }

    public function inputSchema() {
        return Schema::obj(array(
            'kind'    => Schema::str('Object kind; see modx_describe.', array('pattern' => '^[a-z][a-z0-9_]{0,63}$')),
            'id'      => Schema::int(null, array('minimum' => 1)),
            'name'    => Schema::str('Name of the source, when its id is not known.', array('maxLength' => 255)),
            'key'     => self::keyArgument(),
            'new_name' => Schema::str('Name of the copy; default "<source name> copy".', array('minLength' => 1, 'maxLength' => 255)),
            'fields'  => Schema::obj(array(), array(), true) + array('description' => 'Overrides for the copied fields.'),
            'dry_run' => Schema::bool('Validate and report without creating anything.'),
        ), array('kind'));
    }

    public function run(array $args, Context $context) {
        $kind = Objects::kind($context, $args['kind'], true);
        Objects::assertGenericWrites($kind);
        $source = Objects::resolve($context, $kind, $args);
        $sourceId = $kind->keyOf($source);
        $kind->assertObjectWritable($context->modx, $source, 'duplicate');
        $overrides = isset($args['fields']) ? $args['fields'] : array();
        $kind->assertKeepsSecret($context, $source, Objects::normalize($kind, $overrides, false), 'duplicate');
        $values = array();
        foreach ($kind->fields() as $field => $definition) {
            // A write-only field (a password) is never copied: the copy must be given its own.
            if (empty($definition['read_only']) && empty($definition['derived']) && empty($definition['write_only'])) {
                $values[$field] = $kind->value($source, $field);
            }
        }
        $nameField = $kind->nameField();
        $explicitName = isset($args['new_name']);
        if (!$kind->hasNames()) {
            // Objects without a name (access rules) are copied as they are; `fields` changes what must differ.
            if ($explicitName) { throw new ApiException('validation_failed', "Kind '{$kind->name()}' has no names: leave new_name out and give the fields that must differ."); }
            $newName = '';
            $values = array_replace($values, $kind->duplicateOverrides($source), $overrides);
        } else {
            $baseName = $values[$nameField] . ' copy';
            $newName = $explicitName ? $args['new_name'] : $baseName;
            if ($kind->uniqueNames() && !$explicitName) {
                for ($number = 2; $number <= 20 && $kind->find($context->modx, array('name' => $newName)); $number++) {
                    $newName = $baseName . ' ' . $number;
                }
            }
            $values[$nameField] = $newName;
            $values = array_replace($values, $kind->duplicateOverrides($source), $overrides);
            $newName = $values[$nameField];
        }
        $columns = Objects::normalize($kind, $values, true);
        Objects::assertStaticWrite($context, $kind, null, $columns);
        if ($kind->uniqueNames() && $kind->find($context->modx, array('name' => $newName))) {
            throw new ApiException('validation_failed', "A {$kind->name()} named '{$newName}' already exists.");
        }

        $relations = array();
        $notCopied = array();
        foreach ($kind->relationSpecs() as $name => $spec) {
            if (!$kind->hasRelation($context->modx, $source, $name) || (!empty($spec['writable']) && $kind->relationBlockReason($context, $name) !== null)) { continue; }
            if (!empty($spec['writable'])) {
                $relations[$name] = !empty($spec['map'])
                    ? (array) $kind->storedRelation($context->modx, $source, $name)
                    : $kind->presentRelation($context->modx, $source, $name);
            } elseif (empty($spec['delete_only']) && empty($spec['hidden'])) {
                $criteria = array($spec['fk'] => $sourceId) + (isset($spec['where']) ? $spec['where'] : array());
                if ($context->modx->getCount($spec['class'], $criteria)) { $notCopied[] = $name; }
            }
        }
        if ($notCopied) { $context->warnings[] = 'Not copied: ' . implode(', ', $notCopied); }
        Objects::assertWritableRelations($kind, $relations, $context);
        if ($kind instanceof PropertySetKind) { $kind->assertRecorderLinks($context, null, $relations); }
        $code = $kind->codeField();
        Objects::lint($context, $kind, $columns, false, $code !== null && array_key_exists($code, $overrides));
        if ($this->isDryRun($args, $context)) {
            return $this->plan($context, array(
                'kind' => $kind->name(), 'source_' . $kind->keyField() => $sourceId, 'would_create' => $kind->hasNames() ? array('name' => $newName) : new \stdClass(),
                'relations' => array_keys($relations), 'reversible' => true,
            ));
        }
        $id = null;
        list(, $info) = Writer::run($context, $this->name(), function ($tx) use ($context, $kind, $columns, $relations, $sourceId, &$id) {
            if ($kind instanceof PluginKind) {
                $tx->lock('plugin:' . $sourceId);
                $kind->assertObjectWritable($context->modx, Objects::resolveKey($context, $kind, $sourceId), 'duplicate');
            }
            $id = Objects::save($context, $tx, $kind, null, $columns, $relations);
            return array('result' => array(), 'summary' => "duplicate {$kind->name()} {$sourceId} as {$id}");
        });
        return $this->written($kind, $id, $info, array('source_' . $kind->keyField() => $sourceId) + ($kind->hasNames() ? array('name' => $newName) : array()));
    }
}
