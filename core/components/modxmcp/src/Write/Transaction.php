<?php
namespace ModxMCP\Write;

use ModxMCP\Context;
use ModxMCP\ApiException;
use ModxMCP\Integration\GallerySubject;
use ModxMCP\Journal\ObjectSubject;
use ModxMCP\Journal\Retention;
use ModxMCP\Journal\Snapshot;
use ModxMCP\Journal\Subject;
use ModxMCP\Kind\Kind;

/**
 * One write call. Every object the call may change is touched first: that takes its lock and
 * records its state. On commit the states are compared and each real change goes to the
 * journal; on failure the touched objects are put back as they were.
 */
final class Transaction {
    private $context;
    private $tool;
    private $preview;
    private $preflighting = false;
    private $deferCache = false;
    private $cacheContexts = array();
    private $fullCacheRefresh = false;
    private $lock;
    private $touched = array();
    private $released = false;
    private $strict = false;

    /** @var int Transactions open in this process: the manager recorder stays silent while one that is not its own is. */
    private static $open = 0;

    public function __construct(Context $context, $tool, bool $preview = false) {
        $this->context = $context;
        $this->tool = $tool;
        $this->preview = $preview;
        $this->lock = new Lock($context->dataDir() . '/locks');
        self::$open++;
    }

    /** How many transactions are open (created and not yet released) in this process. */
    public static function depth() {
        return self::$open;
    }

    /** Take a lock that is not tied to an object (e.g. the package workspace), released with the transaction. */
    public function lock($key) {
        $this->lock->acquire($key);
    }

    /** Collect locked snapshots and check them before activating write recovery and journaling. */
    public function preflight(callable $check) {
        if ($this->preview || $this->preflighting || $this->touched) {
            throw new \LogicException('Write preflight must run before touching any subject.');
        }
        $this->preflighting = true;
        $result = $check($this);
        foreach ($this->touched as $id => $entry) {
            $this->recordOutsideChange($entry['subject'], $entry['before']);
            $this->touched[$id]['lock_before'] = $this->lockOwner($entry['subject']);
        }
        // If a check throws, keep recovery disabled: nothing has been restored yet.
        $this->preflighting = false;
        return $result;
    }

    /** Batch operations defer only the cache work of supported native processors. */
    public function deferCacheRefresh() {
        $this->deferCache = true;
    }

    public function processorCacheOptions(Kind $kind, $object, $operation, array $columns = array()): array {
        if (!$this->deferCache || $this->preview || !$object) { return array(); }
        $modx = $this->context->modx;
        $path = $kind->processorPath() . $operation;
        if (in_array($path, array('resource/update', 'resource/delete', 'resource/undelete'), true)) {
            if ($operation === 'update') {
                $class = $columns['class_key'] ?? $object->get('class_key');
                // The core dispatcher delegates to an installed class-specific processor when there is one.
                if (!in_array($class, array('', 'modResource', 'modDocument'), true) && class_exists($class . 'UpdateProcessor')) { return array(); }
            }
            if ($operation === 'update' || $modx->getOption('syncsite_default')) {
                $this->cacheContexts[(string) $object->get('context_key')] = true;
                if (isset($columns['context_key'])) { $this->cacheContexts[(string) $columns['context_key']] = true; }
                // A move to a parent in another context changes the resource's context in the native processor.
                if (!empty($columns['parent'])) {
                    $parent = $kind->findByKey($modx, $columns['parent']);
                    if ($parent) { $this->cacheContexts[(string) $parent->get('context_key')] = true; }
                }
            }
            return array('syncsite' => 0, 'clearCache' => 0);
        }
        if (in_array($path, array('element/chunk/update', 'element/template/update', 'element/snippet/update', 'element/plugin/update', 'element/tv/update'), true)) {
            $this->fullCacheRefresh = true;
            return array('clearCache' => 0);
        }
        return array();
    }

    private function refreshDeferredCache() {
        if (!$this->fullCacheRefresh && !$this->cacheContexts) { return; }
        $cache = $this->context->modx->getCacheManager();
        if (!$cache) { return; }
        if ($this->fullCacheRefresh) { $cache->refresh(); return; }
        $contexts = array('contexts' => array_map('strval', array_keys($this->cacheContexts)));
        $cache->refresh(array('db' => array(), 'auto_publish' => $contexts, 'context_settings' => $contexts, 'resource' => $contexts));
    }

    /** Lock an object and remember its current state. Returns that state (null if absent). */
    public function touch(Kind $kind, $key) {
        return $this->touchSubject(new ObjectSubject($this->context->modx, $kind, $key));
    }

    /** Lock any subject and remember its current state. Returns that state (null if absent). */
    public function touchSubject(Subject $subject) {
        $id = $subject->kindName() . ':' . $subject->key();
        if (!isset($this->touched[$id])) {
            if ($subject instanceof GallerySubject) {
                // Apply and recover gallery changes under the same resource lock, including its cover.
                $this->touch($this->context->kinds->get('resource'), $subject->key());
                $this->requireReversible();
            }
            $this->lock->acquire($id);
            $before = $subject->capture();
            if ($this->strict && $before !== null && !$this->context->blobs()->accepts(Snapshot::encode($before))) {
                throw new ApiException('validation_failed', 'The original state exceeds the configured history blob limit.');
            }
            $entry = array('subject' => $subject, 'extra' => array(), 'before' => $before);
            if (!$this->preview && !$this->preflighting) {
                $this->recordOutsideChange($subject, $before);
                $entry['lock_before'] = $this->lockOwner($subject);
            }
            $this->touched[$id] = $entry;
        }
        return $this->touched[$id]['before'];
    }

    /** The remaining operation may write only if every changed snapshot fits in history. */
    public function requireReversible() {
        if ($this->strict) { return; }
        $blobs = $this->context->blobs();
        foreach ($this->touched as $entry) {
            if ($entry['before'] !== null && !$blobs->accepts(Snapshot::encode($entry['before']))) {
                throw new ApiException('validation_failed', 'The original state exceeds the configured history blob limit.');
            }
        }
        $this->strict = true;
    }

    /**
     * Who holds the object's manager lock (null when the subject has no such locks). Some MODX processors lock
     * objects they touch and never unlock them — the resource delete processor locks every child and releases those
     * locks only when saving fails — so afterwards the children would look "open in the manager" by whoever deleted
     * them (the API's service user, or the person in the manager) for lock_ttl seconds, and an undo would see a
     * conflict. release() removes such locks of the acting user; a lock that existed before the call is kept.
     */
    private function lockOwner(Subject $subject) {
        if (!($subject instanceof ObjectSubject)) { return null; }
        try {
            return $subject->kind()->managerLockOwner($this->context->modx, $subject->key());
        } catch (\Throwable $e) {
            return null;
        }
    }

    /** Remove manager locks that this call's processors left on objects that had none before it. */
    private function releaseLeftLocks() {
        $modx = $this->context->modx;
        $self = $modx->user ? (int) $modx->user->get('id') : 0;
        if ($self <= 0) { return; }
        foreach ($this->touched as $entry) {
            if (!array_key_exists('lock_before', $entry) || $entry['lock_before'] !== 0) { continue; }
            $subject = $entry['subject'];
            try {
                if ($subject->kind()->managerLockOwner($modx, $subject->key()) === $self) {
                    $subject->kind()->releaseManagerLock($modx, $subject->key(), $self);
                }
            } catch (\Throwable $e) {
                $modx->log(\modX::LOG_LEVEL_ERROR, '[modxmcp] Could not release the lock MODX left on ' . $subject->kindName() . ' ' . $subject->key() . ': ' . $e->getMessage());
            }
        }
    }

    /**
     * The journal knows the state it last left a subject in. If it is in another state now,
     * somebody changed it without the journal (a manager edit with no save event, a file
     * edited over FTP, a direct database query). Record that as a changeset of its own, so
     * it shows in the history and can be undone like any other.
     */
    private function recordOutsideChange(Subject $subject, $current) {
        $journal = $this->context->journal();
        $last = $journal->lastChange($subject->kindName(), $subject->key());
        $revision = Snapshot::revision($current);
        if ($last && $last['after_revision'] === $revision) { return; }
        $baseline = $last === null;
        if ($baseline && ($this->context->managerEvent === null || $current === null)) { return; }
        $blobs = $this->context->blobs();
        $previous = $baseline ? $revision : $last['after_revision'];
        $reversible = !$baseline && ($previous === null || $blobs->has($previous));
        if ($current !== null && $blobs->put(Snapshot::encode($current)) === null) { $reversible = false; }
        // Only the recorder's after-only events know the author: the change was made by the person acting now.
        // A difference found before a save (or during an undo from the history page) was made earlier, by someone unknown.
        if ($this->context->managerUserId !== null && $this->context->outsideChangeIsManagers) {
            $meta = array(
                'source' => 'manager', 'tool' => 'manager', 'user_id' => $this->context->managerUserId,
                'summary' => "{$subject->kindName()} {$subject->key()} was changed in the manager",
            );
            $note = $baseline ? 'Only the state after the manager event was recorded; the previous state is unknown.' : '';
            if ($baseline) {
                $meta['summary'] = "{$this->context->managerEvent} {$subject->kindName()} {$subject->key()} in the manager";
            }
        } else {
            $meta = array('source' => 'external', 'tool' => '', 'summary' => "{$subject->kindName()} {$subject->key()} was changed outside the journal");
            $note = 'Detected at the next write to the object; author and exact time are unknown.';
        }
        $journal->commit($meta, array(array(
            'kind' => $subject->kindName(), 'object_key' => $subject->key(),
            'label' => $current !== null ? $subject->label($current) : $last['label'],
            'op' => $previous === null ? 'create' : ($current === null ? 'delete' : 'update'),
            'before_revision' => $previous, 'after_revision' => $revision,
            'reversible' => $reversible,
            'note' => $note,
        )));
    }

    /** Register an object that this call has just created. */
    public function created(Kind $kind, $key) {
        $subject = new ObjectSubject($this->context->modx, $kind, $key);
        $id = $subject->kindName() . ':' . $subject->key();
        if (!isset($this->touched[$id])) {
            $this->lock->acquire($id);
            $this->touched[$id] = array('subject' => $subject, 'extra' => array(), 'before' => null);
        }
    }

    /** Before a delete: keep the rows that would be destroyed with the object. */
    public function keepDeleteExtra(Kind $kind, $key) {
        $this->touch($kind, $key);
        $subject = new ObjectSubject($this->context->modx, $kind, $key);
        $this->touched[$subject->kindName() . ':' . $subject->key()]['extra'] = $subject->captureDeleteExtra();
    }

    /**
     * Compare states and journal the differences.
     * @param int[] $undoes changesets this call undoes
     * @param bool  $informational record a changeset without changes when nothing journaled changed (an irreversible
     *                      action such as installing a package); it is shown in the history and ignored by undo
     * @return array ['changeset_id' => int|null, 'changes' => [...]]; no changeset when nothing changed
     */
    public function commit($summary, array $undoes = array(), $informational = false) {
        if ($this->preview) { return array('changeset_id' => null, 'changes' => array()); }
        // Native refresh can publish scheduled resources. Capture the resulting state.
        $this->refreshDeferredCache();
        $blobs = $this->context->blobs();
        $rows = array();
        $changes = array();
        foreach ($this->touched as $entry) {
            /** @var Subject $subject */
            $subject = $entry['subject'];
            $before = $entry['before'];
            $after = $subject->capture();
            $beforeRevision = Snapshot::revision($before);
            $afterRevision = Snapshot::revision($after);
            if ($beforeRevision === $afterRevision) { continue; }

            $reversible = true;
            $note = '';
            foreach (array($before, $after) as $state) {
                if ($state !== null && $blobs->put(Snapshot::encode($state)) === null) {
                    if ($this->strict) { throw new ApiException('validation_failed', 'The change exceeds the configured history blob limit.'); }
                    $reversible = false;
                    $note = 'Snapshot is larger than modxmcp.history_max_blob_bytes; this change cannot be undone.';
                }
            }
            $extraBlob = null;
            if ($after === null && $entry['extra']) {
                $extraBlob = $blobs->put(json_encode($entry['extra'], JSON_UNESCAPED_UNICODE | JSON_THROW_ON_ERROR));
                if ($extraBlob === null) {
                    if ($this->strict) { throw new ApiException('validation_failed', 'Related data exceeds the configured history blob limit.'); }
                    $reversible = false;
                    $note = 'Related data is larger than modxmcp.history_max_blob_bytes; this delete cannot be fully undone.';
                }
            }
            $op = $before === null ? 'create' : ($after === null ? 'delete' : 'update');
            $key = $subject->key();
            $rows[] = array(
                'kind' => $subject->kindName(), 'object_key' => $key, 'op' => $op,
                'label' => $subject->label($after !== null ? $after : $before),
                'before_revision' => $beforeRevision, 'after_revision' => $afterRevision,
                'extra_blob' => $extraBlob, 'reversible' => $reversible, 'note' => $note,
            );
            $changes[] = array(
                'kind' => $subject->kindName(), 'id' => $subject->publicKey(), 'op' => $op,
                'revision' => $afterRevision, 'before_revision' => $beforeRevision,
                'changed' => $subject->changed($before, $after), 'reversible' => $reversible,
            );
            if ($note !== '') { $this->context->warnings[] = "{$subject->kindName()} {$key}: {$note}"; }
        }
        if (!$rows && !$informational) { return array('changeset_id' => null, 'changes' => array()); }

        $journal = $this->context->journal();
        $meta = array('tool' => $this->tool, 'summary' => $summary, 'undoes' => $undoes);
        if ($this->context->managerUserId !== null) {
            $meta += array('source' => 'manager', 'token_id' => null, 'user_id' => $this->context->managerUserId, 'session_id' => null, 'request_id' => null);
        } else {
            $meta += array('source' => 'mcp', 'token_id' => $this->context->token['id'], 'session_id' => $this->context->sessionId, 'request_id' => $this->context->requestId);
        }
        $id = $journal->commit($meta, $rows);
        if ($undoes) { $journal->setUndone($undoes, $id); }
        $this->maybePrune();
        return array('changeset_id' => $id, 'changes' => $changes);
    }

    /** Best-effort maintenance, at most hourly and without waiting for another collector. */
    private function maybePrune() {
        try {
            $dir = $this->context->dataDir();
            $lock = @fopen($dir . '/prune.lock', 'c');
            if (!$lock) { throw new \RuntimeException('Cannot open journal retention lock.'); }
            try {
                if (!flock($lock, LOCK_EX | LOCK_NB)) { return; }
                $stamp = $dir . '/prune.stamp';
                clearstatcache(true, $stamp);
                $now = time();
                if (is_file($stamp) && $now - filemtime($stamp) < 3600) { return; }
                if (!@touch($stamp, $now)) { throw new \RuntimeException('Cannot stamp journal retention run.'); }
                (new Retention())->run($this->context, $now);
            } finally {
                flock($lock, LOCK_UN);
                fclose($lock);
            }
        } catch (\Throwable $e) {
            try {
                $this->context->modx->log(\modX::LOG_LEVEL_ERROR, '[modxmcp] Journal retention failed: ' . $e->getMessage());
            } catch (\Throwable $logError) { /* Even a logging failure must preserve the committed write. */ }
        }
    }

    /** Put every touched object back into the state it had when it was touched. */
    public function rollback() {
        if ($this->preview || $this->preflighting) { return; }
        foreach (array_reverse($this->touched) as $entry) {
            $subject = $entry['subject'];
            try {
                if ($subject instanceof GallerySubject) { $subject->rollback($entry['before']); continue; }
                if (Snapshot::revision($subject->capture()) !== Snapshot::revision($entry['before'])) {
                    $subject->restore($entry['before'], $entry['extra']);
                }
            } catch (\Throwable $e) {
                $this->context->modx->log(\modX::LOG_LEVEL_ERROR, '[modxmcp] Rollback of ' . $subject->kindName() . ' ' . $subject->key() . ' failed: ' . $e->getMessage());
            }
        }
        try {
            $this->refreshDeferredCache();
        } catch (\Throwable $e) {
            try {
                $this->context->modx->log(\modX::LOG_LEVEL_ERROR, '[modxmcp] Could not refresh the cache after rollback: ' . $e->getMessage());
            } catch (\Throwable $logError) { /* Cleanup must preserve the original error. */ }
        }
    }

    public function release() {
        if (!$this->released && !$this->preview && !$this->preflighting) { $this->releaseLeftLocks(); }
        $this->lock->releaseAll();
        if (!$this->released) {
            $this->released = true;
            self::$open--;
        }
    }
}
