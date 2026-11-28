<?php
// Synthetic resource and setting records exercise checks after MCP locks are held.
$preflightDir = $siteDir . '/resource-preflight';
mkdir($preflightDir . '/core', 0700, true);
$preflightSeed = fakeSite($preflightDir, array('modxmcp.auto_static' => false));
$preflightSite = new class($preflightDir . '/objects.json') extends modX {
    public $beforeLockedSettingRead;
    public $nativeCalls = array();

    public function getObject($class, $criteria = null, $cacheFlag = true) {
        if ($class === 'modSystemSetting' && $this->beforeLockedSettingRead && \ModxMCP\Write\Transaction::depth() > 0
            && ($criteria['key'] ?? '') === 'test.preflight') {
            $beforeRead = $this->beforeLockedSettingRead;
            $this->beforeLockedSettingRead = null;
            $beforeRead();
        }
        return parent::getObject($class, $criteria, $cacheFlag);
    }

    public function runProcessor($path, array $data = array(), array $options = array()) {
        $this->nativeCalls[] = $path;
        return parent::runProcessor($path, $data, $options);
    }
};
$preflightSite->pdo = $preflightSeed->pdo;
$preflightSite->options = $preflightSeed->options;
$preflightSite->store('modUser', array('id' => 701, 'username' => 'Fixture editor'));
$preflightSite->store('modTemplate', array('id' => 7, 'templatename' => 'Fixture template', 'content' => 'template'));
$preflightActor = new \ModxMCP\Context($preflightSite, $dev->token, $dev->corePath, function () {});
$preflightCall = function ($tool, array $args) use ($call, $preflightActor) { return $call($preflightActor, $tool, $args); };
$preflightMake = function ($name, $parent = 0) use ($preflightCall) {
    return $preflightCall('create', array('kind' => 'resource', 'fields' => array('pagetitle' => $name, 'parent' => $parent, 'template' => 0)))['id'];
};
$preflightParent = $preflightMake('Parent fixture');
$preflightChild = $preflightMake('Child fixture', $preflightParent);
$preflightSite->store('modResource', array('longtitle' => 'Ordinary external edit') + $preflightSite->row('modResource', $preflightParent));
$preflightJournal = $preflightActor->journal();
$preflightData = function () use ($preflightSite, $preflightJournal) {
    return array($preflightSite->nativeCalls, $preflightSite->events, $preflightJournal->changesets(array(), 100));
};
$preflightBefore = $preflightData();
$e = throws('resource preflight: a later missing resource rejects the entire batch', \ModxMCP\ApiException::class, function () use ($preflightCall, $preflightParent) {
    $preflightCall('bulk_resources', array('operation' => 'set_template', 'ids' => array($preflightParent, 999), 'template' => 7));
});
check('resource preflight: refusal runs no processor, writes no outside journal and leaves the external edit', $e && $e->errorCode === 'not_found'
    && $preflightData() === $preflightBefore && $preflightSite->row('modResource', $preflightParent)['template'] === '0'
    && $preflightSite->row('modResource', $preflightParent)['longtitle'] === 'Ordinary external edit');

$preflightLock = array('id' => $preflightChild, 'user_id' => 701, 'username' => 'Fixture editor');
$preflightSite->lockResource($preflightChild, 701);
$preflightDeletes = array('delete' => array('kind' => 'resource', 'id' => $preflightParent),
    'bulk_resources' => array('operation' => 'delete', 'ids' => array($preflightParent)));
foreach ($preflightDeletes as $preflightTool => $preflightArgs) {
    $plan = $preflightCall($preflightTool, $preflightArgs + array('dry_run' => true));
    check('resource preflight: ' . $preflightTool . ' preview names the locked child', $plan['locked_resources'] === array($preflightLock));
    $e = throws('resource preflight: ' . $preflightTool . ' refuses the locked child', \ModxMCP\ApiException::class, function () use ($preflightCall, $preflightTool, $preflightArgs) {
        $preflightCall($preflightTool, $preflightArgs);
    });
    check('resource preflight: child lock refusal leaves both resources and the journal alone', $e && $e->errorCode === 'locked'
        && $e->details['user_id'] === 701 && $preflightData() === $preflightBefore && $preflightSite->resourceLock($preflightChild) === 701);
}

$preflightSite->unlockResource($preflightChild);
$preflightCall('bulk_resources', $preflightDeletes['bulk_resources']);
$preflightSite->lockResource($preflightChild, 701);
$preflightUndelete = array('operation' => 'undelete', 'ids' => array($preflightParent));
$preflightBefore = $preflightData();
check('resource preflight: undelete preview shows the trashed child lock',
    $preflightCall('bulk_resources', $preflightUndelete + array('dry_run' => true))['locked_resources'] === array($preflightLock));
$e = throws('resource preflight: a locked child blocks undeleting its parent', \ModxMCP\ApiException::class, function () use ($preflightCall, $preflightUndelete) {
    $preflightCall('bulk_resources', $preflightUndelete);
});
check('resource preflight: undelete refusal precedes processors', $e && $e->errorCode === 'locked' && $preflightData() === $preflightBefore
    && $preflightSite->row('modResource', $preflightParent)['deleted'] === '1' && $preflightSite->row('modResource', $preflightChild)['deleted'] === '1');

$preflightSetting = array('key' => 'test.preflight', 'value' => 'fixture value', 'xtype' => 'textfield', 'namespace' => 'core');
$preflightSettingArgs = array('kind' => 'system_setting', 'key' => $preflightSetting['key']);
foreach (array('update' => array('fields' => array('value' => 'new fixture value')), 'delete' => array()) as $preflightTool => $extra) {
    $preflightSite->store('modSystemSetting', $preflightSetting);
    $preflightSite->beforeLockedSettingRead = function () use ($preflightSite, $preflightSetting) {
        $preflightSite->store('modSystemSetting', array('namespace' => 'modxmcp') + $preflightSetting);
    };
    $e = throws('resource preflight: ' . $preflightTool . ' revalidates a locked setting', \ModxMCP\ApiException::class, function () use ($preflightCall, $preflightTool, $preflightSettingArgs, $extra) {
        $preflightCall($preflightTool, $preflightSettingArgs + $extra);
    });
    check('resource preflight: fresh setting policy holds without an expected revision', $e && $e->errorCode === 'validation_failed'
        && $preflightSite->row('modSystemSetting', $preflightSetting['key'])['namespace'] === 'modxmcp' && $preflightData() === $preflightBefore);
}
