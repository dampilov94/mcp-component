<?php
namespace ModxMCP\Action;

use ModxMCP\ApiException;
use ModxMCP\Context;
use ModxMCP\Draft\DraftStore;
use ModxMCP\Files\FileSubject;
use ModxMCP\Journal\Snapshot;
use ModxMCP\Integration\GallerySubject;
use ModxMCP\Integration\Redirector;
use ModxMCP\Journal\Journal;
use ModxMCP\Kind\RedirectKind;
use ModxMCP\Journal\Subjects;
use ModxMCP\Journal\Undo;
use ModxMCP\Schema;
use ModxMCP\Write\Writer;

final class UndoAction extends WriteAction {
    public function name() { return 'undo'; }

    public function group() { return 'history'; }

    public function destructive() { return true; }

    public function description() {
        return 'Revert changes recorded in the journal: one changeset, the last N, everything from this session, '
            . 'or everything after a checkpoint. Without confirm:true it only returns the plan. Per object the plan '
            . 'says: restore (back to its earlier state), recreate (a deleted object returns with its id) or remove '
            . '(an object that was created is removed). An object changed since (e.g. by a person in the manager) is a '
            . 'conflict and stops the undo unless force:true. Selecting by last / this_session / to_checkpoint skips '
            . 'changesets already undone, undos themselves and records that restore nothing (installed packages). '
            . 'Session and checkpoint selections allow at most ' . Journal::UNDO_SELECTION_LIMIT . ' matching changesets. The undo is itself a changeset; to re-apply, undo it '
            . 'by its changeset_id. To get rid of objects created in this session, undo is the cleanest way.';
    }

    public function inputSchema() {
        return Schema::obj(array(
            'changeset_id'  => Schema::int('Undo this changeset.', array('minimum' => 1)),
            'last'          => Schema::int('Undo the last N changesets made through MCP.', array('minimum' => 1, 'maximum' => 100)),
            'this_session'  => Schema::bool('Undo everything changed since this MCP client was started.'),
            'to_checkpoint' => Schema::int('Undo everything done through MCP after this checkpoint.', array('minimum' => 1)),
            'confirm'       => Schema::bool('Actually perform the undo. Without it the plan is returned.'),
            'force'         => Schema::bool('Undo even over later changes. Their current state is journaled first.'),
        ));
    }

    public function outputSchema() {
        return Schema::obj(array(
            'changesets'   => Schema::arr(Schema::int()),
            'objects'      => Schema::arr(Schema::obj(array(), array(), true)),
            'conflicts'    => Schema::int(),
            'performed'    => Schema::bool(),
            'changeset_id' => array('type' => array('integer', 'null')),
        ), array('changesets', 'objects', 'conflicts', 'performed'), true);
    }

    public function run(array $args, Context $context) {
        $selectors = array_intersect(array('changeset_id', 'last', 'this_session', 'to_checkpoint'), array_keys(array_filter($args)));
        if (count($selectors) !== 1) {
            throw new ApiException('validation_failed', 'Give exactly one of: changeset_id, last, this_session, to_checkpoint.');
        }
        $journal = $context->journal();
        // Bulk selections never pick up an undo itself; to re-apply, undo that changeset by id.
        $open = array('status' => 'committed', 'exclude_undos' => true, 'with_changes' => true);
        if (isset($args['changeset_id'])) {
            $changesets = $journal->changesets(array('ids' => array($args['changeset_id'])), 1);
            if (!$changesets) { throw new ApiException('not_found', "No changeset {$args['changeset_id']}."); }
        } elseif (isset($args['last'])) {
            $changesets = $journal->changesets($open + array('source' => 'mcp'), $args['last']);
        } elseif (!empty($args['this_session'])) {
            $changesets = $journal->undoCandidates($open + array('session_id' => (string) $context->sessionId));
        } else {
            $checkpoint = $journal->checkpoint($args['to_checkpoint']);
            if (!$checkpoint) { throw new ApiException('not_found', "No checkpoint {$args['to_checkpoint']}."); }
            $changesets = $journal->undoCandidates($open + array('source' => 'mcp', 'after_id' => $checkpoint['last_changeset_id']));
        }
        if (count($changesets) > Journal::UNDO_SELECTION_LIMIT) {
            $limit = Journal::UNDO_SELECTION_LIMIT;
            throw new ApiException('validation_failed', "More than {$limit} changesets match. Nothing was undone. Select individual changesets by ID (changeset_id).", array('limit' => $limit));
        }
        $ids = array_column($changesets, 'id');
        if (!$ids) {
            return array('changesets' => array(), 'objects' => array(), 'conflicts' => 0, 'performed' => false, 'note' => 'Nothing to undo.');
        }
        $byChangeset = array();
        foreach ($journal->changes($ids) as $change) { $byChangeset[$change['changeset_id']][] = $change; }
        foreach ($changesets as $index => $changeset) {
            $changesets[$index]['changes'] = isset($byChangeset[$changeset['id']]) ? $byChangeset[$changeset['id']] : array();
        }

        $plan = Undo::plan($context, $changesets);
        $objects = array();
        foreach ($plan['items'] as $item) {
            $kindName = $item['subject']->kindName();
            $objects[] = array('kind' => $kindName, Subjects::keyField($context, $kindName) => Subjects::publicKey($context, $kindName, $item['key']), 'name' => $item['label'], 'action' => $item['action'])
                + ($item['conflict'] !== null ? array('conflict' => $item['conflict']) : array());
        }
        $summary = array('changesets' => $ids, 'objects' => $objects, 'conflicts' => $plan['conflicts']);

        if (empty($args['confirm']) || !empty($context->token['plan_only'])) {
            return $summary + array('performed' => false, 'note' => $plan['conflicts']
                ? 'Conflicts found. Review them; confirm:true with force:true undoes over the later changes.'
                : 'Plan only. Repeat with confirm:true to perform the undo.');
        }
        if ($plan['conflicts'] && empty($args['force'])) {
            throw new ApiException('undo_conflict', 'Some objects changed after the selected changesets. Nothing was undone.', $summary);
        }

        $hasRedirect = false;
        foreach ($plan['items'] as $item) {
            if ($item['subject']->kindName() === RedirectKind::NAME) { $hasRedirect = true; break; }
        }
        $mutate = function ($tx) use ($context, $plan, $ids, $args, $hasRedirect) {
            $warnings = $tx->preflight(function ($tx) use ($context, $plan, $ids, $args, $hasRedirect) {
                if ($hasRedirect) { $tx->lock('redirector:rules'); $tx->requireReversible(); }
                $before = array();
                foreach ($plan['items'] as $index => $item) {
                    $before[$index] = $tx->touchSubject($item['subject']);
                }
                $warnings = array();
                foreach ($plan['items'] as $index => $item) {
                    $subject = $item['subject'];
                    $kind = $subject->kindName();
                    $key = $subject->key();
                    if (Snapshot::revision($before[$index]) !== $item['current_revision']) {
                        throw new ApiException('undo_conflict', "{$kind} {$key} changed while preparing undo. Review the new state and retry.");
                    }
                    $open = Undo::openInManager($context, $subject, $before[$index]);
                    if ($open) {
                        // A gallery and its product share one manager lock.
                        $lockKind = $subject instanceof GallerySubject ? 'resource' : $kind;
                        $message = "{$lockKind} {$key} is open in the manager by {$open['username']}";
                        if (empty($args['force'])) {
                            throw new ApiException('undo_conflict', $message . '. Nothing was undone.');
                        }
                        $warnings[$lockKind . ':' . $key] = $message . '; undone anyway because force is set.';
                    }
                    if ($subject instanceof FileSubject) { $subject->root()->assertWritable($context, $subject->relative()); }
                    Undo::assertRestorable($context, $subject, $before[$index], $item['target'], $ids);
                }
                Undo::assertGalleryBatch($context, $plan['items']);
                return array_values($warnings);
            });
            $context->warnings = array_merge($context->warnings, $warnings);
            Snapshot::takeNotes();
            foreach ($plan['items'] as $item) {
                $item['subject']->restore($item['target'], $item['extra']);
                foreach (Snapshot::takeNotes() as $note) { $context->warnings[] = $note; }
            }
            $cache = $context->modx->getCacheManager();
            if ($cache) { $cache->refresh(); }
            return array('result' => array(), 'summary' => 'undo changesets ' . implode(', ', $ids), 'undoes' => $ids);
        };
        $write = function () use ($context, $mutate) { return Writer::run($context, $this->name(), $mutate); };
        list(, $info) = $hasRedirect ? Redirector::withoutTracker($write) : $write();
        // A draft resource that this undo removed or brought back: its link follows (the link table is not journaled).
        (new DraftStore($context->modx))->reconcile($context);
        // Undoing an undo re-applies the original changes, so those are live again.
        foreach ($changesets as $changeset) {
            if ($changeset['undoes']) { $journal->setUndone($changeset['undoes'], null); }
        }
        return $summary + array('performed' => true, 'changeset_id' => $info['changeset_id']);
    }
}
