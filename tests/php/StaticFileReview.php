<?php
// Static write boundaries and file journal behavior (task 85).
$fileReviewDir = $siteDir . '/file-review';
mkdir($fileReviewDir . '/core/model', 0700, true);
mkdir($fileReviewDir . '/media', 0700, true);
$fileReview = fakeSite($fileReviewDir, array('modxmcp.static_roots' => 'media/', 'modxmcp.max_read_bytes' => 16));
$fileReview->store('sources.modMediaSource', array('id' => 3, 'name' => 'Fixture media', 'class_key' => 'sources.modFileMediaSource', 'basePath' => $fileReviewDir . '/media/'));
$fileReviewContext = new \ModxMCP\Context($fileReview, $dev->token, $dev->corePath, function () {});
$fileReviewCall = function ($tool, array $args) use ($call, $fileReviewContext) { return $call($fileReviewContext, $tool, $args); };
$fileReviewRefuse = function ($tool, array $args) use ($fileReviewCall) {
    $e = throws('file review: ' . $tool . ' refuses a protected static write', \ModxMCP\ApiException::class, function () use ($fileReviewCall, $tool, $args) {
        $fileReviewCall($tool, $args);
    });
    check('file review: refusal names the static roots', $e && $e->errorCode === 'validation_failed' && strpos($e->getMessage(), 'modxmcp.static_roots') !== false);
};

$dbChunk = $fileReviewCall('create', array('kind' => 'chunk', 'fields' => array('name' => 'Fixture chunk', 'content' => 'database code')));
$dbArgs = array('kind' => 'chunk', 'id' => $dbChunk['id']);
$dbRead = $fileReviewCall('get', $dbArgs);
check('file review: automatic conversion falls back without making a directory', !$dbRead['fields']['static'] && $dbRead['fields']['content'] === 'database code'
    && !is_dir($fileReviewDir . '/core/elements') && strpos(implode(' ', $fileReviewContext->warnings), 'saved in the database') !== false);
foreach (array(true, false) as $staticDry) {
    $fileReviewRefuse('invoke', $dbArgs + array('op' => 'make_static', 'dry_run' => $staticDry));
}
check('file review: explicit conversion refusal makes no directory or object change', !is_dir($fileReviewDir . '/core/elements')
    && $fileReviewCall('get', $dbArgs)['revision'] === $dbRead['revision']);

$fileReview->options['modxmcp.static_roots'] = '{core_path},media/';
$keptFile = $fileReviewDir . '/core/model/fixture.tpl';
file_put_contents($keptFile, 'protected code');
$fileReview->store('modChunk', array('id' => 70, 'name' => 'Static fixture', 'static' => 1, 'static_file' => $keptFile, 'source' => 0, 'snippet' => 'database copy'));
$protectedArgs = array('kind' => 'chunk', 'id' => 70);
foreach (array(true, false) as $staticDry) {
    $fileReviewRefuse('update', $protectedArgs + array('dry_run' => $staticDry, 'fields' => array('description' => 'Attempted description')));
    $fileReviewRefuse('edit_code', $protectedArgs + array('dry_run' => $staticDry, 'edits' => array(array('start_line' => 1, 'replacement' => 'other code'))));
}
file_put_contents($fileReviewDir . '/media/repaired.tpl', 'new path');
$fileReviewCall('update', $protectedArgs + array('fields' => array('static_file' => $fileReviewDir . '/media/repaired.tpl')));
check('file review: changing the static path is allowed and preserves the old file', file_get_contents($keptFile) === 'protected code'
    && $fileReviewCall('get', $protectedArgs)['fields']['static_file'] === $fileReviewDir . '/media/repaired.tpl');
$fileReview->store('modChunk', array('static_file' => $keptFile) + $fileReview->row('modChunk', 70));
$fileReviewCall('update', $protectedArgs + array('fields' => array('static' => false)));
check('file review: switching to database storage also preserves the protected file', !$fileReviewCall('get', $protectedArgs)['fields']['static']
    && file_get_contents($keptFile) === 'protected code');

$fileReviewList = $fileReviewCall('list_files', array('source' => 3));
$fileReviewRead = $fileReviewCall('read_file', array('source' => 3, 'path' => 'repaired.tpl'));
check('file review: list returns a root id and label, read reports the configured edit limit', $fileReviewList['root'] === 's3'
    && $fileReviewList['label'] === 'media source 3 (Fixture media)' && $fileReviewRead['root'] === $fileReviewList['root'] && $fileReviewRead['line_edit_max_bytes'] === 16);

mkdir($fileReviewDir . '/media/empty/sub', 0700, true);
$directoryArgs = array('source' => 3, 'path' => 'empty', 'to' => 'moved');
$fileReviewJournal = $fileReviewContext->journal();
$noFileHistory = new \ModxMCP\Context($fileReview, array('denied_groups' => array('files')) + $dev->token, $dev->corePath, function () {});
foreach (array('move_path' => 'empty', 'delete_path' => 'moved') as $emptyAction => $emptyPath) {
    $emptyArgs = $emptyAction === 'move_path' ? $directoryArgs : array('source' => 3, 'path' => 'moved');
    $entries = $fileReviewJournal->changesets(array(), 50);
    $planned = $fileReviewCall($emptyAction, $emptyArgs + array('dry_run' => true));
    check('file review: empty directory preview gives no undo and does not change the site', $planned['reversible'] === false && $planned['files'] === array()
        && is_dir($fileReviewDir . '/media/' . $emptyPath . '/sub') && $fileReviewJournal->changesets(array(), 50) === $entries);
    $changed = $fileReviewCall($emptyAction, $emptyArgs);
    $journalEntry = $fileReviewJournal->changeset($changed['changeset_id']);
    check('file review: empty directory mutation has an informational journal entry', $changed['reversible'] === false && $changed['files'] === array()
        && !$journalEntry['reversible'] && $journalEntry['changes'] === array() && $journalEntry['tool'] === $emptyAction
        && !is_dir($fileReviewDir . '/media/' . $emptyPath));
    $historyId = $changed['changeset_id'];
    $hidden = throws('file review: directory history follows file visibility', \ModxMCP\ApiException::class, function () use ($call, $noFileHistory, $historyId) {
        $call($noFileHistory, 'history_diff', array('changeset_id' => $historyId));
    });
    check('file review: denied file tools hide directory-only journal entries', $hidden && $hidden->errorCode === 'not_found'
        && !in_array($historyId, array_column($call($noFileHistory, 'history', array())['changesets'], 'changeset_id'), true));
}

mkdir($fileReviewDir . '/media/mixed/empty', 0700, true);
file_put_contents($fileReviewDir . '/media/mixed/one.txt', 'ordinary file');
$mixed = $fileReviewCall('delete_path', array('source' => 3, 'path' => 'mixed'));
$fileReviewCall('undo', array('changeset_id' => $mixed['changeset_id'], 'confirm' => true));
check('file review: undo restores files and their parent paths in a mixed tree', $mixed['reversible'] === true
    && file_get_contents($fileReviewDir . '/media/mixed/one.txt') === 'ordinary file' && !is_dir($fileReviewDir . '/media/mixed/empty'));
