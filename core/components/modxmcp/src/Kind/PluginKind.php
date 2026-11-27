<?php
namespace ModxMCP\Kind;

use ModxMCP\ApiException;
use ModxMCP\Context;
use ModxMCP\Manager\Recorder;

final class PluginKind extends Kind {
    const RECORDER_ERROR = 'The modxMCP recorder plugin is managed by the component and cannot be changed through the API.';

    public function name() { return 'plugin'; }

    public function label() { return 'Plugin'; }

    public function modelClass() { return 'modPlugin'; }

    public function processorPath() { return 'element/plugin/'; }

    public function lint() { return 'php'; }

    public function eventNames() {
        return array(
            'before_save' => 'OnBeforePluginFormSave', 'save' => 'OnPluginFormSave',
            'before_delete' => 'OnBeforePluginFormDelete', 'delete' => 'OnPluginFormDelete', 'param' => 'plugin',
        );
    }

    public function fields() {
        $fields = $this->elementFields('plugincode');
        $fields['content']['description'] = 'PHP source without an opening <?php tag (MODX removes it). For static elements this is the file content.';
        return $fields + array(
            'disabled'            => array('type' => 'boolean', 'list' => true, 'description' => 'A disabled plugin does not run.'),
            'property_preprocess' => array('type' => 'boolean', 'description' => 'Parse tags in property values before use.'),
        );
    }

    public static function isRecorder($name): bool {
        return strcasecmp(trim((string) $name), Recorder::PLUGIN_NAME) === 0;
    }

    public static function assertNameWritable($name) {
        if (self::isRecorder($name)) { throw new ApiException('validation_failed', self::RECORDER_ERROR); }
    }

    public function assertColumns(array $columns, $creating) {
        self::assertNameWritable($columns['name'] ?? '');
    }

    public function assertObjectWritable(\modX $modx, $object, $op) {
        self::assertNameWritable($object->get('name'));
    }

    public static function assertExplicitUndo($current, $target) {
        foreach (array($current, $target) as $state) {
            if (self::isRecorder($state['fields']['name'] ?? '')) {
                throw new ApiException('not_reversible', self::RECORDER_ERROR);
            }
        }
    }

    public function operations() {
        $operations = $this->staticOperations();
        $operations['make_static']['preflight'] = 'preflightMakeStatic';
        return $operations;
    }

    public function preflightMakeStatic(Context $context, $object, array $args): array {
        $this->assertObjectWritable($context->modx, $object, 'make_static');
        return array();
    }

    public function relationSpecs() {
        return array(
            'events' => array(
                'class' => 'modPluginEvent', 'fk' => 'pluginid', 'present' => array('event', 'priority'), 'writable' => true,
                'description' => 'System events the plugin listens to. Write as a list of event names or {event, priority} objects; the list replaces the current one.',
            ),
            'property_sets' => $this->propertySetRelation(),
        );
    }

    public function writeRelation(\modX $modx, $object, $name, $value) {
        if ($name !== 'events') { return parent::writeRelation($modx, $object, $name, $value); }
        $rows = array();
        foreach ($value as $item) {
            $event = is_array($item) ? (isset($item['event']) ? $item['event'] : null) : $item;
            if (!is_string($event) || $event === '') { throw new ApiException('validation_failed', 'Each plugin event needs an event name.'); }
            if (!$modx->getCount('modEvent', array('name' => $event))) {
                throw new ApiException('validation_failed', "Unknown system event '{$event}'.");
            }
            $rows[$event] = is_array($item) && isset($item['priority']) ? (int) $item['priority'] : 0;
        }
        $id = (int) $object->get('id');
        $modx->removeCollection('modPluginEvent', array('pluginid' => $id));
        foreach ($rows as $event => $priority) {
            $row = $modx->newObject('modPluginEvent');
            $row->fromArray(array('pluginid' => $id, 'event' => $event, 'priority' => $priority, 'propertyset' => 0), '', true, true);
            if (!$row->save()) { throw new \RuntimeException('Cannot save a plugin event.'); }
        }
    }
}
