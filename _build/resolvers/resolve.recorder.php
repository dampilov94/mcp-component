<?php
/** Synchronize event bindings once the plugin vehicle has installed or updated the plugin. */
$action = $options[xPDOTransport::PACKAGE_ACTION] ?? '';
if ($action !== xPDOTransport::ACTION_INSTALL && $action !== xPDOTransport::ACTION_UPGRADE) { return true; }
if (!isset($object) || !$object instanceof modPlugin || !$object->xpdo instanceof modX || !(int) $object->get('id')) { return false; }

$modx = $object->xpdo;
$autoload = $modx->getOption('core_path') . 'components/modxmcp/src/autoload.php';
if (!is_file($autoload)) { return false; }
require_once $autoload;

try {
    \ModxMCP\Manager\Recorder::syncPluginEvents($modx, (int) $object->get('id'));
} catch (\Throwable $e) {
    $modx->log(modX::LOG_LEVEL_ERROR, '[modxMCP] Could not synchronize recorder events: ' . $e->getMessage());
    return false;
}
return true;
