<?php
// Page body and TV values can refer to elements without adding graph nodes.
$graphOrphanDir = $siteDir . '/graph-orphan-references';
mkdir($graphOrphanDir . '/core/components/pdotools/model/pdotools', 0700, true);
file_put_contents($graphOrphanDir . '/core/components/pdotools/model/pdotools/pdotools.class.php', '<?php');
$graphOrphanSeed = fakeSite($graphOrphanDir, array('pdotools_fenom_parser' => true));
$graphOrphanSite = new class($graphOrphanDir . '/objects.json') extends modX {
    public $large = false;

    public function getCount($class, $criteria = null) {
        if ($this->large && $class === 'modResource' && $criteria === array('deleted' => 0)) {
            return \ModxMCP\Graph\GraphBuilder::ORPHAN_AUTO_RESOURCES + 1;
        }
        return parent::getCount($class, $criteria);
    }
};
$graphOrphanSite->pdo = $graphOrphanSeed->pdo;
$graphOrphanSite->options = $graphOrphanSeed->options;
$graphOrphanChunks = array('pageClassic', 'pageFenom', 'classicInComment', 'classicInLiteral', 'skippedFenom',
    'tvClassic', 'tvFenom', 'tvBinding', 'trashedOnly', 'page', 'unused');
foreach ($graphOrphanChunks as $i => $name) {
    $graphOrphanSite->store('modChunk', array('id' => $i + 1, 'name' => $name, 'snippet' => 'fixture', 'category' => 0));
}
$graphOrphanSite->store('modSnippet', array('id' => 1, 'name' => 'pageSnippet', 'snippet' => 'return 1;'));
$graphOrphanSite->store('modTemplateVar', array('id' => 1, 'name' => 'textTv', 'type' => 'text'));
$graphOrphanSite->store('modTemplateVar', array('id' => 2, 'name' => 'bindingTv', 'type' => 'text'));
$graphOrphanSite->store('modResource', array('id' => 1, 'pagetitle' => 'Example page', 'published' => 1, 'deleted' => 0,
    'content' => "[[\$pageClassic]] [[!pageSnippet]] [[*bindingTv]] {include 'pageFenom'} {* [[\$classicInComment]] {include 'skippedFenom'} *} {ignore}[[\$classicInLiteral]]{/ignore}"));
$graphOrphanSite->store('modResource', array('id' => 2, 'pagetitle' => 'Trash fixture', 'published' => 0, 'deleted' => 1,
    'content' => '[[$trashedOnly]]'));
$graphOrphanSite->store('modTemplateVarResource', array('id' => 1, 'contentid' => 1, 'tmplvarid' => 1, 'value' => "[[\$tvClassic]] {include 'tvFenom'}"));
$graphOrphanSite->store('modTemplateVarResource', array('id' => 2, 'contentid' => 1, 'tmplvarid' => 2, 'value' => '@CHUNK tvBinding'));
$graphOrphanSite->store('modTemplateVarResource', array('id' => 3, 'contentid' => 2, 'tmplvarid' => 1, 'value' => '[[$trashedOnly]]'));
$graphOrphanContext = new \ModxMCP\Context($graphOrphanSite, $dev->token, $dev->corePath, function () {});
$graphOrphanScan = function (array $args = array()) use ($call, $graphOrphanContext) {
    return $call($graphOrphanContext, 'dependency_graph', $args + array('format' => 'summary'));
};
$graphOrphanResult = $graphOrphanScan();
$graphOrphanNames = array_column($graphOrphanResult['orphans'], 'name');
check('graph orphan scan: classic page and TV references, bindings and active Fenom count as usage',
    $graphOrphanResult['stats']['orphans_verified'] && !$graphOrphanResult['stats']['edges']
    && !array_intersect(array('pageClassic', 'pageFenom', 'tvClassic', 'tvFenom', 'tvBinding', 'pageSnippet', 'bindingTv'), $graphOrphanNames));
check('graph orphan scan: classic tags survive Fenom literals and comments, but ignored Fenom and trash do not count',
    !array_intersect(array('classicInComment', 'classicInLiteral'), $graphOrphanNames)
    && array_intersect(array('skippedFenom', 'trashedOnly', 'page', 'unused'), $graphOrphanNames) === array('skippedFenom', 'trashedOnly', 'page', 'unused'));

$graphOrphanSite->options['pdotools_fenom_parser'] = false;
$graphOrphanOff = array_column($graphOrphanScan()['orphans'], 'name');
check('graph orphan scan: disabling the page parser excludes only the Fenom references',
    in_array('pageFenom', $graphOrphanOff, true) && in_array('tvFenom', $graphOrphanOff, true) && !in_array('tvClassic', $graphOrphanOff, true));
$graphOrphanSite->large = true;
$graphOrphanSkipped = $graphOrphanScan();
check('graph orphan scan: the large-site default skips resource and TV checks and explains why',
    !$graphOrphanSkipped['stats']['orphans_verified'] && in_array('tvClassic', array_column($graphOrphanSkipped['orphans'], 'name'), true)
    && strpos($graphOrphanSkipped['orphans_note'], 'non-trashed resources') !== false);
$graphOrphanForced = $graphOrphanScan(array('verify_orphans' => true));
check('graph orphan scan: explicit verification scans large sites within the limits',
    $graphOrphanForced['stats']['orphans_verified'] && !in_array('tvClassic', array_column($graphOrphanForced['orphans'], 'name'), true));
$graphOrphanSite->options['fake_query_unavailable_class'] = 'modTemplateVarResource';
$graphOrphanIncomplete = $graphOrphanScan(array('verify_orphans' => true));
check('graph orphan scan: an incomplete TV query reports partial verification and retains checks already done',
    !$graphOrphanIncomplete['stats']['orphans_verified'] && strpos($graphOrphanIncomplete['orphans_note'], 'could not be checked completely') !== false
    && !in_array('pageClassic', array_column($graphOrphanIncomplete['orphans'], 'name'), true));
