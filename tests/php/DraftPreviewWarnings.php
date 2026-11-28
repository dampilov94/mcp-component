<?php
// Public preview flags and unexpected draft publication (task 90).
$previewWarningsDir = $siteDir . '/draft-preview-warnings';
mkdir($previewWarningsDir . '/core', 0700, true);
$previewWarningsSite = fakeSite($previewWarningsDir, array('modxmcp.auto_static' => false,
    'site_url' => 'https://preview.example.test/', 'assets_url' => '/assets/', 'base_url' => '/', 'manager_url' => '/manager/'));
$previewWarningsSite->store('modUser', array('id' => 2, 'username' => 'Fixture manager'));
$previewWarningsSite->user = $previewWarningsSite->getObject('modUser', 2);
$previewWarningsContext = new \ModxMCP\Context($previewWarningsSite, $dev->token, $dev->corePath, function () {});
$previewWarningsOwner = (new \ModxMCP\Auth\TokenStore($previewWarningsSite))->create('Fixture author', 'draft_only');
$previewWarningsDraftContext = new \ModxMCP\Context($previewWarningsSite, $previewWarningsOwner, $dev->corePath, function () {});
$previewWarningsOriginal = $call($previewWarningsContext, 'create', array('kind' => 'resource',
    'fields' => array('pagetitle' => 'Fixture page', 'content' => '<p>Unchanged markup</p>')));
$previewWarningsDraft = $call($previewWarningsDraftContext, 'invoke', array('kind' => 'resource', 'op' => 'create_draft', 'id' => $previewWarningsOriginal['id']))['draft_id'];
$previewWarningsUpdate = function ($context, array $fields) use ($call, $previewWarningsDraft) {
    return $call($context, 'update', array('kind' => 'resource', 'id' => $previewWarningsDraft, 'fields' => $fields));
};
$previewWarningsUpdate($previewWarningsDraftContext, array('pagetitle' => 'Changed title'));
$previewWarningsPublic = new \ModxMCP\Draft\DraftPreview($previewWarningsSite);
$previewWarningsTime = 1795348800;
$previewWarningsFields = array('pagetitle' => 'Changed title');
$previewWarningsPlain = $previewWarningsPublic->issue($previewWarningsDraft, $previewWarningsTime);
check('draft preview warnings: unchanged markup does not make a plain change partial',
    $previewWarningsPublic->redeemDetails($previewWarningsPlain, $previewWarningsTime) === array('fields' => $previewWarningsFields, 'partial' => false));

$previewWarningsUpdate($previewWarningsContext, array('content' => '<p>Omitted changed markup</p>'));
$previewWarningsLink = (new \ModxMCP\Draft\DraftStore($previewWarningsSite))->ofOpenDraft($previewWarningsDraft);
$previewWarningsRow = $previewWarningsSite->getObject('modResource', array('id' => $previewWarningsDraft))->toArray('', true);
ksort($previewWarningsRow, SORT_STRING);
$previewWarningsDigest = hash('sha256', json_encode(array($previewWarningsFields, $previewWarningsRow), JSON_THROW_ON_ERROR));
$previewWarningsOld = implode('.', array('v1', $previewWarningsLink['id'], $previewWarningsDraft, $previewWarningsTime + 1800, $previewWarningsDigest));
$previewWarningsOld .= '.' . hash_hmac('sha256', $previewWarningsOld, (new \ModxMCP\Draft\PreviewKey($previewWarningsSite))->read());
check('draft preview warnings: older grant signs the same revision and reports only a partial flag',
    $previewWarningsPublic->redeemDetails($previewWarningsOld, $previewWarningsTime) === array('fields' => $previewWarningsFields, 'partial' => true)
    && $previewWarningsPublic->redeem($previewWarningsOld, $previewWarningsTime) === $previewWarningsFields
    && $previewWarningsPublic->issue($previewWarningsDraft, $previewWarningsTime) === $previewWarningsOld
    && $previewWarningsPublic->redeemDetails($previewWarningsPlain, $previewWarningsTime) === null);

$previewWarningsManager = new \ModxMCP\Manager\DraftService($previewWarningsSite, $previewWarningsSite->user);
$previewWarningsHttps = array('HTTPS' => 'on');
$previewWarningsList = function () use ($call, $previewWarningsDraftContext) {
    return $call($previewWarningsDraftContext, 'invoke', array('kind' => 'resource', 'op' => 'list_drafts'))['drafts'];
};
check('draft preview warnings: normal draft is listed without a publication flag and can be shared',
    $previewWarningsList()[0]['published_or_scheduled'] === false && $previewWarningsManager->drafts($previewWarningsHttps)[0]['shareable'] === true);
foreach (array('published' => 1, 'pub_date' => $previewWarningsTime + 3600, 'unpub_date' => $previewWarningsTime + 3600) as $previewWarningsFlag => $flagValue) {
    $previewWarningsSite->store('modResource', array($previewWarningsFlag => $flagValue) + $previewWarningsRow);
    $previewWarningsApiItem = $previewWarningsList()[0];
    $previewWarningsManagerItem = $previewWarningsManager->drafts($previewWarningsHttps)[0];
    check('draft preview warnings: ' . $previewWarningsFlag . ' stays visible to the owner and manager but cannot be shared',
        $previewWarningsApiItem['draft_id'] === $previewWarningsDraft && $previewWarningsApiItem['published_or_scheduled'] === true
        && $previewWarningsManagerItem['published_or_scheduled'] === true && $previewWarningsManagerItem['shareable'] === false
        && $previewWarningsPublic->redeemDetails($previewWarningsOld, $previewWarningsTime) === null);
}
$e = throws('draft preview warnings: scheduled draft still rejects draft-only updates', \ModxMCP\ApiException::class, function () use ($previewWarningsUpdate, $previewWarningsDraftContext) {
    $previewWarningsUpdate($previewWarningsDraftContext, array('pagetitle' => 'Fixture update'));
});
check('draft preview warnings: existing write guard still applies', $e && $e->errorCode === 'forbidden_scope');
