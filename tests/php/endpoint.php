<?php
// Test harness: runs the real Kernel behind PHP's built-in server on the fake site
// (tests/php/FakeModx.php). Used by tests/endpoint.test.js; never deployed.
//
//   php tests/php/endpoint.php setup <dir>     prepare the site and print test tokens
//   php tests/php/endpoint.php lock <dir> <resource id> <user id> <username>   mark a resource as open in the manager
//   MODXMCP_TEST_DIR=<dir> php -S 127.0.0.1:<port> tests/php/endpoint.php

require_once __DIR__ . '/FakeModx.php';
require_once dirname(dirname(__DIR__)) . '/core/components/modxmcp/src/autoload.php';

/** A site with miniShop2 "installed": its namespace, and the files the integration probe and the processor lookup need. */
function installMiniShop2($modx, $dir) {
    $core = $dir . '/core/components/minishop2/';
    if (!is_dir($core . 'model/minishop2')) { mkdir($core . 'model/minishop2', 0700, true); }
    touch($core . 'model/minishop2/minishop2.class.php');
    foreach (array('mgr/settings/option/create', 'mgr/settings/option/update', 'mgr/settings/option/remove', 'mgr/settings/option/assign', 'mgr/category/option/delete',
        'mgr/settings/link/create', 'mgr/settings/link/update', 'mgr/settings/link/remove', 'mgr/product/productlink/create', 'mgr/product/productlink/remove') as $processor) {
        if (!is_dir(dirname($core . 'processors/' . $processor))) { mkdir(dirname($core . 'processors/' . $processor), 0700, true); }
        touch($core . 'processors/' . $processor . '.class.php');
    }
    $modx->store('modNamespace', array('name' => 'minishop2', 'path' => '{core_path}components/minishop2/', 'assets_path' => ''));
}

/** A site with MIGX "installed": its namespace and the file the integration probe looks for. */
function installMigx($modx, $dir) {
    $core = $dir . '/core/components/migx/';
    if (!is_dir($core . 'model/migx')) { mkdir($core . 'model/migx', 0700, true); }
    touch($core . 'model/migx/migxconfig.class.php');
    $modx->store('modNamespace', array('name' => 'migx', 'path' => '{core_path}components/migx/', 'assets_path' => ''));
}

/** A site with VirtualPage "installed": its namespace and the file the integration probe looks for. */
function installVirtualPage($modx, $dir) {
    $core = $dir . '/core/components/virtualpage/';
    if (!is_dir($core . 'model/virtualpage')) { mkdir($core . 'model/virtualpage', 0700, true); }
    touch($core . 'model/virtualpage/virtualpage.class.php');
    touch($core . 'model/virtualpage/vproute.class.php');
    $modx->store('modNamespace', array('name' => 'virtualpage', 'path' => '{core_path}components/virtualpage/', 'assets_path' => ''));
}

function testSite($dir) {
    $modx = testSiteOptions($dir);
    // A real site always has its contexts; modx_run starts in web.
    if (getenv('MODXMCP_TEST_ALLOW_RUN')) {
        foreach (array('mgr' => 'Manager', 'web' => 'Web') as $key => $name) { $modx->store('modContext', array('key' => $key, 'name' => $name)); }
    }
    if (getenv('MODXMCP_TEST_MS2')) { installMiniShop2($modx, $dir); }
    if (getenv('MODXMCP_TEST_MIGX')) { installMigx($modx, $dir); }
    if (getenv('MODXMCP_TEST_VIRTUALPAGE')) { installVirtualPage($modx, $dir); }
    if (getenv('MODXMCP_TEST_ESCAPED_RESULTS')) {
        $root = $dir . '/core/model/modx/processors/';
        if (!is_dir($root . 'resource')) { mkdir($root . 'resource', 0700, true); }
        if (!is_file($root . 'resource/getlist.class.php')) { touch($root . 'resource/getlist.class.php'); }
        $modx->options['processors_path'] = $root;
        $modx->stubProcessors['resource/getlist'] = static function () {
            return new FakeResponse(null, array_fill(0, 8, array('value' => str_repeat("\"\\\t\n", 28))));
        };
    }
    return $modx;
}

function testSiteOptions($dir) {
    return fakeSite($dir, array(
        'modxmcp.disabled_groups' => getenv('MODXMCP_TEST_DISABLED_GROUPS') ?: '',
        'modxmcp.allowed_ips' => getenv('MODXMCP_TEST_ALLOWED_IPS') ?: '',
        'modxmcp.allowed_origins' => getenv('MODXMCP_TEST_ALLOWED_ORIGINS') ?: '',
        'modxmcp.max_payload_bytes' => 4096,
        'modxmcp.max_response_bytes' => (int) (getenv('MODXMCP_TEST_MAX_RESPONSE_BYTES') ?: 4194304),
        'modxmcp.allow_run_processor' => (bool) getenv('MODXMCP_TEST_ALLOW_ESCAPE'),
        'modxmcp.allow_query_db' => (bool) getenv('MODXMCP_TEST_ALLOW_ESCAPE'),
        'modxmcp.allow_run' => (bool) getenv('MODXMCP_TEST_ALLOW_RUN'),
    ));
}

if (PHP_SAPI === 'cli' && isset($argv[1]) && $argv[1] === 'lock') {
    // lock <dir> <resource id> <user id> <username>: a person opens the resource in the manager (the fake's lock registry).
    $modx = testSite($argv[2]);
    $modx->store('modUser', array('id' => (int) $argv[4], 'username' => $argv[5], 'primary_group' => 0));
    $modx->lockResource((int) $argv[3], (int) $argv[4]);
    exit(0);
}

if (PHP_SAPI === 'cli') {
    if (!isset($argv[1], $argv[2]) || $argv[1] !== 'setup') { fwrite(STDERR, "usage: endpoint.php setup <dir>\n"); exit(2); }
    @mkdir($argv[2] . '/core', 0700, true);
    $modx = testSite($argv[2]);
    if (getenv('MODXMCP_TEST_FILES')) {
        // A local media source with one stylesheet, for the file tools.
        mkdir($argv[2] . '/media/css', 0755, true);
        file_put_contents($argv[2] . '/media/css/site.css', "body {\n  color: red;\n}\n");
        $modx->store('sources.modMediaSource', array('id' => 1, 'name' => 'Media', 'description' => '', 'class_key' => 'sources.modFileMediaSource', 'basePath' => $argv[2] . '/media/'));
    }
    $store = new \ModxMCP\Auth\TokenStore($modx);
    $tokens = array(
        'admin'   => $store->create('admin', 'admin'),
        'develop' => $store->create('developer', 'develop'),
        'read'    => $store->create('reader', 'read'),
        'draft'   => $store->create('draft editor', 'draft_only'),
        'revoked' => $store->create('revoked', 'admin'),
        'expired' => $store->create('expired', 'admin', false, array(), time() + 3600),
    );
    $store->revoke($tokens['revoked']['id']);
    $modx->pdo->exec('UPDATE modx_modxmcp_tokens SET expires_at = 1 WHERE id = ' . (int) $tokens['expired']['id']);
    $listed = $store->all();
    echo json_encode(array(
        'tokens' => array_map(function ($record) { return $record['token']; }, $tokens),
        'listed' => count($listed),
        'leaks'  => (bool) array_filter($listed, function ($record) { return isset($record['hash']) || isset($record['token']); }),
        'stored_plain' => (int) $modx->pdo->query("SELECT COUNT(*) FROM modx_modxmcp_tokens WHERE hash LIKE 'mcp_%'")->fetchColumn(),
    ));
    exit(0);
}

$bufferLevel = ob_get_level();
ob_start();
echo 'stray output that must never reach the client';
(new \ModxMCP\Kernel(testSite(getenv('MODXMCP_TEST_DIR')), $bufferLevel))->handle($_SERVER);
