<?php
namespace ModxMCP\Draft;

use ModxMCP\Db;
use ModxMCP\DbException;
use ModxMCP\Context;

/**
 * The links between a resource and its draft (modxmcp_drafts), in plain SQL like the journal.
 *
 * The table is not journaled. It is kept consistent with the resources, which are: a link whose draft (or original) is gone is
 * dropped by reconcile(), and when the draft was removed by a journaled change (apply, discard, an undo), the link is kept in
 * modxmcp_draft_archive under the changeset that removed it. Undoing that changeset brings the draft resource back, and
 * reconcile() then moves the link back from the archive. The newest link with both resources outside the trash is open.
 */
final class DraftStore {
    private $modx;
    private $installIfMissing;

    public function __construct(\xPDO $modx, $installIfMissing = true) {
        $this->modx = $modx;
        $this->installIfMissing = $installIfMissing;
    }

    private function t($name) {
        return Db::table($this->modx, $name);
    }

    /** Create the tables (MySQL). Safe to call repeatedly. */
    public function install() {
        $statements = array(
            'CREATE TABLE IF NOT EXISTS ' . $this->t('drafts') . ' ('
                . '`id` INT UNSIGNED NOT NULL AUTO_INCREMENT,'
                . '`original_id` INT UNSIGNED NOT NULL,'
                . '`draft_id` INT UNSIGNED NOT NULL,'
                . '`created_at` INT UNSIGNED NOT NULL,'
                . '`token_id` INT UNSIGNED NULL,'
                . '`user_id` INT UNSIGNED NULL,'
                . '`base_revision` CHAR(64) NOT NULL,'
                . '`base_state` MEDIUMTEXT NULL,'
                . 'PRIMARY KEY (`id`), UNIQUE KEY `draft_id` (`draft_id`), KEY `original_id` (`original_id`)'
                . ') ENGINE=InnoDB DEFAULT CHARSET=utf8mb4',
            'CREATE TABLE IF NOT EXISTS ' . $this->t('draft_archive') . ' ('
                . '`changeset_id` INT UNSIGNED NOT NULL,'
                . '`draft_id` INT UNSIGNED NOT NULL,'
                . '`original_id` INT UNSIGNED NOT NULL,'
                . '`created_at` INT UNSIGNED NOT NULL,'
                . '`token_id` INT UNSIGNED NULL,'
                . '`user_id` INT UNSIGNED NULL,'
                . '`base_revision` CHAR(64) NOT NULL,'
                . '`base_state` MEDIUMTEXT NULL,'
                . 'PRIMARY KEY (`changeset_id`, `draft_id`), KEY `draft_id` (`draft_id`)'
                . ') ENGINE=InnoDB DEFAULT CHARSET=utf8mb4',
        );
        foreach ($statements as $sql) {
            if ($this->modx->exec($sql) === false) { throw new \RuntimeException('Cannot create the modxMCP draft tables.'); }
        }
    }

    /** Run a query, creating the tables once if they do not exist yet. */
    private function run($sql, array $params = array()) {
        try {
            return Db::run($this->modx, $sql, $params);
        } catch (DbException $e) {
            if (!$e->tableMissing || !$this->installIfMissing) { throw $e; }
            $this->install();
            return Db::run($this->modx, $sql, $params);
        }
    }

    private function exists($id) {
        return $this->modx->getCount('modResource', array('id' => (int) $id)) > 0;
    }

    private function outsideTrash($id) {
        return $this->modx->getCount('modResource', array('id' => (int) $id, 'deleted' => 0)) > 0;
    }

    private static function row(array $row) {
        return array(
            'id' => (int) ($row['id'] ?? 0),
            'original_id' => (int) $row['original_id'], 'draft_id' => (int) $row['draft_id'], 'created_at' => (int) $row['created_at'],
            'token_id' => $row['token_id'] === null ? null : (int) $row['token_id'],
            'user_id' => $row['user_id'] === null ? null : (int) $row['user_id'],
            'base_revision' => (string) $row['base_revision'],
            'base_state' => $row['base_state'] === null || $row['base_state'] === '' ? null : json_decode($row['base_state'], true),
        );
    }

    /** One eligible draft per original, oldest first. Ownership limits the result, never the choice of open draft. */
    public function all($tokenId = null) {
        $rows = $this->draftRows();
        $publication = array();
        $open = $this->openRows($rows, $this->trashStates($rows, $publication), $tokenId);
        return array_map(static function ($row) use ($publication) {
            return self::row($row) + array('published_or_scheduled' => $publication[(int) $row['draft_id']]);
        }, $open);
    }

    private function openRows(array $rows, array $deleted, $tokenId = null) {
        $out = array();
        $seen = array();
        foreach ($rows as $row) {
            $original = (int) $row['original_id'];
            $draft = (int) $row['draft_id'];
            if (isset($seen[$original]) || !isset($deleted[$draft], $deleted[$original]) || $deleted[$draft] || $deleted[$original]) { continue; }
            $seen[$original] = true;
            if ($tokenId === null || ($row['token_id'] !== null && (int) $row['token_id'] === (int) $tokenId && $row['user_id'] === null)) {
                $out[] = $row;
            }
        }
        return array_reverse($out);
    }

    /** The open draft of an original, or null. */
    public function ofOriginal($originalId) {
        $rows = $this->draftRows($originalId);
        if (!$rows || !$this->outsideTrash($originalId)) { return null; }
        foreach ($rows as $row) {
            if ($this->outsideTrash($row['draft_id'])) { return self::row($row); }
        }
        return null;
    }

    /** A draft ID identifies the open link only if it is the newest eligible draft of its original. */
    public function ofOpenDraft($draftId) {
        $row = $this->draftRow($draftId);
        $open = $row ? $this->ofOriginal($row['original_id']) : null;
        return $open && $open['draft_id'] === (int) $draftId ? $open : null;
    }

    private function draftRows($originalId = null) {
        $where = $originalId === null ? '' : ' WHERE `original_id` = ?';
        $params = $originalId === null ? array() : array((int) $originalId);
        return $this->run('SELECT * FROM ' . $this->t('drafts') . $where . ' ORDER BY `created_at` DESC, `draft_id` DESC', $params)->fetchAll(\PDO::FETCH_ASSOC);
    }

    /** The stored link of a physically present draft, including trashed and superseded drafts. */
    public function ofDraft($draftId) {
        $row = $this->draftRow($draftId);
        return $row && $this->exists($row['draft_id']) && $this->exists($row['original_id']) ? self::row($row) : null;
    }

    private function draftRow($draftId) {
        return $this->run('SELECT * FROM ' . $this->t('drafts') . ' WHERE `draft_id` = ?', array((int) $draftId))->fetch(\PDO::FETCH_ASSOC);
    }

    /** Stored draft identities and the open original links for a bounded page of resources. */
    public function listLinks(array $ids): array {
        if (!$ids) { return array(); }
        $holders = implode(',', array_fill(0, count($ids), '?'));
        $rows = $this->run('SELECT * FROM ' . $this->t('drafts')
            . " WHERE `draft_id` IN ({$holders}) OR `original_id` IN ({$holders}) ORDER BY `created_at` DESC, `draft_id` DESC",
            array_merge($ids, $ids))->fetchAll(\PDO::FETCH_ASSOC);
        $deleted = $this->trashStates($rows);
        $selected = array_fill_keys($ids, true);
        $drafts = array();
        $originals = array();
        foreach ($rows as $row) {
            $draft = (int) $row['draft_id'];
            $original = (int) $row['original_id'];
            if (!isset($deleted[$draft], $deleted[$original])) { continue; }
            if (isset($selected[$draft])) { $drafts[$draft] = self::row($row); }
            if (isset($selected[$original]) && !isset($originals[$original]) && !$deleted[$draft] && !$deleted[$original]) {
                $originals[$original] = self::row($row);
            }
        }
        return $drafts + $originals;
    }

    private function trashStates(array $rows, ?array &$publication = null): array {
        $related = array_unique(array_merge(array_column($rows, 'draft_id'), array_column($rows, 'original_id')));
        $deleted = array();
        $columns = $publication === null ? array('id', 'deleted') : array('id', 'deleted', 'published', 'pub_date', 'unpub_date');
        foreach (array_chunk($related, 200) as $page) {
            $query = $this->modx->newQuery('modResource', array('id:IN' => $page));
            $query->select($columns);
            if (!$query->prepare() || !$query->stmt->execute()) {
                throw new \RuntimeException('Cannot inspect draft resource state.');
            }
            while ($row = $query->stmt->fetch(\PDO::FETCH_ASSOC)) {
                $id = (int) $row['id'];
                $deleted[$id] = (bool) $row['deleted'];
                if ($publication !== null) { $publication[$id] = Drafts::isPublishedOrScheduled($row); }
            }
        }
        return $deleted;
    }

    /** The open link or one removed by a selected changeset, including removals awaiting reconciliation. */
    public function forUndo(Context $context, $draftId, array $changesetIds) {
        $row = $this->draftRow($draftId);
        if ($row) {
            if ($this->exists($draftId)) {
                if ($this->exists($row['original_id'])) { return self::row($row); }
            } else {
                $last = $context->journal()->lastChange('resource', (int) $draftId);
                if ($last && $last['op'] === 'delete' && in_array($last['changeset_id'], $changesetIds, true)) {
                    return self::row($row);
                }
            }
        }
        if (!$changesetIds) { return null; }
        $placeholders = implode(',', array_fill(0, count($changesetIds), '?'));
        $row = $this->run(
            'SELECT * FROM ' . $this->t('draft_archive') . " WHERE `draft_id` = ? AND `changeset_id` IN ({$placeholders}) ORDER BY `changeset_id` DESC LIMIT 1",
            array_merge(array((int) $draftId), $changesetIds)
        )->fetch(\PDO::FETCH_ASSOC);
        return $row ? self::row($row) : null;
    }

    /** The link a resource takes part in, as the original or as the draft, or null. */
    public function linkOf($resourceId) {
        $link = $this->ofDraft($resourceId);
        return $link ? $link : $this->ofOriginal($resourceId);
    }

    public function isDraft($resourceId) {
        return $this->ofDraft($resourceId) !== null;
    }

    /** The draft keeps its original marker. Only the open draft is marked on the original. */
    public function marks() {
        $marks = array();
        $rows = $this->draftRows();
        $deleted = $this->trashStates($rows);
        foreach ($this->openRows($rows, $deleted) as $link) {
            $marks[(int) $link['draft_id']]['draft_of'] = (int) $link['original_id'];
            $marks[(int) $link['original_id']]['draft_id'] = (int) $link['draft_id'];
        }
        foreach ($rows as $row) {
            $id = (int) $row['draft_id'];
            if (!isset($marks[$id]['draft_of']) && isset($deleted[$id], $deleted[(int) $row['original_id']])) {
                $marks[$id]['draft_of'] = (int) $row['original_id'];
            }
        }
        return $marks;
    }

    /** Ids of the draft resources. */
    public function draftIds() {
        $ids = array();
        $rows = $this->draftRows();
        $deleted = $this->trashStates($rows);
        foreach ($rows as $row) {
            if (isset($deleted[(int) $row['draft_id']], $deleted[(int) $row['original_id']])) { $ids[(int) $row['draft_id']] = true; }
        }
        return $ids;
    }

    public function add($originalId, $draftId, $createdAt, $tokenId, $userId, $baseRevision, array $baseState = null) {
        $this->run('DELETE FROM ' . $this->t('drafts') . ' WHERE `draft_id` = ?', array((int) $draftId));
        // The id is the draft's from now on, whatever an older resource of that id left behind.
        $this->run('DELETE FROM ' . $this->t('draft_archive') . ' WHERE `draft_id` = ?', array((int) $draftId));
        $this->run(
            'INSERT INTO ' . $this->t('drafts') . ' (`original_id`,`draft_id`,`created_at`,`token_id`,`user_id`,`base_revision`,`base_state`) VALUES (?,?,?,?,?,?,?)',
            array((int) $originalId, (int) $draftId, (int) $createdAt, $tokenId, $userId, (string) $baseRevision,
                $baseState === null ? null : json_encode($baseState, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES))
        );
    }

    /**
     * Bring the table in line with the resources. Call after anything that can add or remove a draft resource (apply, discard,
     * an undo). Failures are logged and never thrown: the change itself is done.
     */
    public function reconcile(Context $context) {
        try {
            $this->dropGone($context);
            $this->restoreBack($context);
            $this->pruneArchive();
        } catch (\Throwable $e) {
            $this->modx->log(\modX::LOG_LEVEL_ERROR, '[modxmcp] Could not reconcile the draft links: ' . $e->getMessage());
        }
    }

    /** A link whose draft is gone is archived under the changeset that removed the draft (when the journal knows it), then dropped. */
    private function dropGone(Context $context) {
        foreach ($this->run('SELECT * FROM ' . $this->t('drafts'))->fetchAll(\PDO::FETCH_ASSOC) as $row) {
            $draftGone = !$this->exists($row['draft_id']);
            if ($this->exists($row['original_id']) && !$draftGone) { continue; }
            if ($draftGone) {
                $last = $context->journal()->lastChange('resource', (string) (int) $row['draft_id']);
                if ($last && $last['op'] === 'delete') {
                    $this->run('DELETE FROM ' . $this->t('draft_archive') . ' WHERE `changeset_id` = ? AND `draft_id` = ?', array($last['changeset_id'], (int) $row['draft_id']));
                    $this->run(
                        'INSERT INTO ' . $this->t('draft_archive') . ' (`changeset_id`,`draft_id`,`original_id`,`created_at`,`token_id`,`user_id`,`base_revision`,`base_state`) VALUES (?,?,?,?,?,?,?,?)',
                        array($last['changeset_id'], (int) $row['draft_id'], (int) $row['original_id'], (int) $row['created_at'], $row['token_id'], $row['user_id'], $row['base_revision'], $row['base_state'])
                    );
                }
            }
            $this->run('DELETE FROM ' . $this->t('drafts') . ' WHERE `id` = ?', array((int) $row['id']));
        }
    }

    /**
     * A draft resource that exists again because an undo undid the changeset that removed it gets its link from the archive,
     * unless the original has another draft by now. A changeset that has not been undone does not count: the id of a removed
     * resource can be given to a new one.
     */
    private function restoreBack(Context $context) {
        $rows = $this->run('SELECT * FROM ' . $this->t('draft_archive') . ' ORDER BY `changeset_id` DESC')->fetchAll(\PDO::FETCH_ASSOC);
        foreach ($rows as $row) {
            if (!$this->exists($row['draft_id'])) { continue; }
            if (!$this->exists($row['original_id'])) { continue; }
            $changeset = $context->journal()->changesets(array('ids' => array((int) $row['changeset_id'])), 1);
            if (!$changeset || $changeset[0]['status'] !== 'undone') { continue; }
            if ($this->ofDraft($row['draft_id']) !== null || $this->hasStoredDraft($row['original_id'])) { continue; }
            $this->add($row['original_id'], $row['draft_id'], $row['created_at'], $row['token_id'], $row['user_id'], $row['base_revision'],
                $row['base_state'] === null || $row['base_state'] === '' ? null : json_decode($row['base_state'], true));
            $this->run('DELETE FROM ' . $this->t('draft_archive') . ' WHERE `draft_id` = ?', array((int) $row['draft_id']));
        }
    }

    private function hasStoredDraft($originalId): bool {
        foreach ($this->draftRows($originalId) as $row) {
            if ($this->exists($row['draft_id'])) { return true; }
        }
        return false;
    }

    /** Archived links whose changeset the retention has removed can never be restored. */
    private function pruneArchive() {
        $archive = $this->t('draft_archive');
        $this->run(
            'DELETE FROM ' . $archive . ' WHERE NOT EXISTS (SELECT 1 FROM ' . $this->t('changesets') . ' c'
            . ' WHERE c.`id` = ' . $archive . '.`changeset_id`)'
        );
    }
}
