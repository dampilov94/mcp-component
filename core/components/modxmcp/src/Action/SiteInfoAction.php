<?php
namespace ModxMCP\Action;

use ModxMCP\Context;
use ModxMCP\DbException;
use ModxMCP\Draft\DraftPolicy;
use ModxMCP\Journal\Visibility;
use ModxMCP\Kernel;
use ModxMCP\Schema;

/** One-call orientation. Scales with the site's structure, never its content: counts only. */
final class SiteInfoAction extends Action {
    public function name() { return 'site_info'; }

    public function description() {
        return 'Site overview with MODX versions, object counts, contexts and installed integrations. '
            . 'Where history is available, recent manager changes default to the last 24 hours. '
            . 'PHP version, database details, paths and user count are omitted for draft-only tokens.';
    }

    public function inputSchema() {
        return Schema::obj(array('manager_changes_since' => Schema::int('Unix timestamp to count visible manager changes from. Default: 24 hours ago.',
            array('minimum' => 0))));
    }

    public function outputSchema() {
        return Schema::obj(array(
            'site_name'       => Schema::str(),
            'site_url'        => Schema::str(),
            'modx_version'    => array('type' => array('string', 'null')),
            'modxmcp_version' => Schema::str(),
            'php_version'     => Schema::str(),
            'database'        => Schema::obj(array(), array(), true),
            'paths'           => Schema::obj(array(), array(), true),
            'counts'          => Schema::obj(array(), array(), true),
            'contexts'        => Schema::arr(Schema::obj(array(), array(), true)),
            'integrations'    => Schema::arr(Schema::obj(array(), array(), true)),
            'recent_manager_changes' => Schema::int(),
            'manager_changes_since' => Schema::int(),
        ), array('modxmcp_version', 'counts', 'contexts'), true);
    }

    public function run(array $args, Context $context) {
        $modx = $context->modx;
        $version = method_exists($modx, 'getVersionData') ? $modx->getVersionData() : array();
        $count = function ($class, $criteria = null) use ($modx) { return (int) $modx->getCount($class, $criteria); };

        $contexts = array();
        $byContext = array();
        $query = $modx->newQuery('modResource');
        $query->select(array('context_key', 'COUNT(*) AS total'));
        $query->where(array('deleted' => 0));
        $query->groupby('context_key');
        if ($query->prepare() && $query->stmt->execute()) {
            while ($row = $query->stmt->fetch(\PDO::FETCH_ASSOC)) { $byContext[$row['context_key']] = (int) $row['total']; }
        }
        foreach ($modx->getCollection('modContext') as $item) {
            $key = $item->get('key');
            $contexts[] = array(
                'key'       => $key,
                'name'      => (string) $item->get('name'),
                'resources' => isset($byContext[$key]) ? $byContext[$key] : 0,
            );
        }

        $result = array(
            'site_name'       => (string) $modx->getOption('site_name'),
            'site_url'        => (string) $modx->getOption('site_url'),
            'modx_version'    => isset($version['full_version']) ? $version['full_version'] : (isset($version['version']) ? $version['version'] : null),
            'modxmcp_version' => Kernel::VERSION,
            'counts'          => array(
                'resources'           => $count('modResource', array('deleted' => 0)),
                'resources_published' => $count('modResource', array('deleted' => 0, 'published' => 1)),
                'resources_deleted'   => $count('modResource', array('deleted' => 1)),
                'templates'           => $count('modTemplate'),
                'tvs'                 => $count('modTemplateVar'),
                'chunks'              => $count('modChunk'),
                'snippets'            => $count('modSnippet'),
                'plugins'             => $count('modPlugin'),
                'categories'          => $count('modCategory'),
            ),
            'contexts'        => $contexts,
            'integrations'    => $context->capabilities->integrationsReport(),
        );
        if (!DraftPolicy::applies($context)) {
            $result['php_version'] = PHP_VERSION;
            $result['database'] = array(
                'type'         => (string) $modx->getOption('dbtype'),
                'table_prefix' => (string) $modx->getOption('table_prefix'),
            );
            $result['paths'] = array(
                'base'   => (string) $modx->getOption('base_path'),
                'core'   => (string) $modx->getOption('core_path'),
                'assets' => (string) $modx->getOption('assets_path'),
            );
            $result['counts']['users'] = $count('modUser');
        }
        if ($context->actions->blockReason($context->actions->get('history'), $context) === null) {
            $since = $args['manager_changes_since'] ?? (time() - 86400);
            try {
                $result['recent_manager_changes'] = $context->journal()->countChangesets(array(
                    'source' => 'manager', 'since' => $since, 'hidden_kinds' => Visibility::hiddenKinds($context),
                ));
                $result['manager_changes_since'] = $since;
            } catch (DbException $e) {
                $context->warnings[] = 'Manager activity is unavailable in the change journal.';
            }
        }
        return $result;
    }
}
