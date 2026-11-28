<?php
/**
 * modxMCP — manager connector. Routes manager-only AJAX (CMP buttons) to the
 * component's mgr processors. Requires a valid manager session (HTTP_MODAUTH),
 * which is separate from the public api.php token endpoint.
 */
require_once dirname(dirname(dirname(dirname(__FILE__)))) . '/config.core.php';
require_once MODX_CORE_PATH . 'config/' . MODX_CONFIG_KEY . '.inc.php';
require_once MODX_CONNECTORS_PATH . 'index.php';

// MODX dispatches the lowercased action from $_REQUEST. Its reads can still use GET.
$action = $_REQUEST['action'] ?? '';
$readOnly = array('mgr/getstatus', 'mgr/graph', 'mgr/drafts/getlist', 'mgr/tokens/getlist',
    'mgr/history/getlist', 'mgr/history/get', 'mgr/history/checkpoints');
if (($_SERVER['REQUEST_METHOD'] ?? '') !== 'POST' && is_string($action) && $action !== ''
    && !in_array(strtolower($action), $readOnly, true)) {
    http_response_code(405);
    header('Allow: POST');
    header('Content-Type: application/json; charset=utf-8');
    echo '{"success":false,"message":"POST required."}';
    exit;
}

$corePath = $modx->getOption('modxmcp.core_path', null, $modx->getOption('core_path') . 'components/modxmcp/');

$modx->request->handleRequest(array(
    'processors_path' => $corePath . 'processors/',
    'location'        => '',
));
