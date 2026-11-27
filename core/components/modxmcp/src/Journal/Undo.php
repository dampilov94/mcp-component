<?php
namespace ModxMCP\Journal;

use ModxMCP\ApiException;
use ModxMCP\Context;
use ModxMCP\Draft\Drafts;
use ModxMCP\Draft\DraftStore;
use ModxMCP\Draft\ProductDraft;
use ModxMCP\Integration\GallerySubject;
use ModxMCP\Integration\MiniShop2Gallery;
use ModxMCP\Kind\PluginKind;
use ModxMCP\Kind\PropertySetKind;
use ModxMCP\Kind\UserKind;

/**
 * Plans an undo of one or more changesets. For every object the plan gives the state to go
 * back to (the state before the oldest selected change) and says whether the object is still
 * in the state the newest selected change left it in.
 */
final class Undo {
    /**
     * @param array $changesets journal changesets (any order) with their changes loaded
     * @return array ['items' => [...], 'conflicts' => int]; each item has subject (Subject), key,
     *               label, action (restore|recreate|remove), target (state|null), extra, conflict, open and current_revision
     */
    public static function plan(Context $context, array $changesets) {
        Visibility::assertUndoable($context, $changesets);
        usort($changesets, function ($a, $b) { return $b['id'] - $a['id']; });
        $ids = array_column($changesets, 'id');
        $objects = array();
        foreach ($changesets as $changeset) {
            if ($changeset['status'] !== 'committed') {
                throw new ApiException('not_reversible', "Changeset {$changeset['id']} is already undone (status {$changeset['status']}).");
            }
            if (!$changeset['changes'] && !$changeset['reversible']) {
                throw new ApiException('not_reversible', "Changeset {$changeset['id']} only records that something happened ({$changeset['summary']}); it changed nothing the journal can restore.");
            }
            foreach (array_reverse($changeset['changes']) as $change) {
                if (!$change['reversible']) {
                    throw new ApiException('not_reversible', "Changeset {$changeset['id']} cannot be undone: {$change['kind']} {$change['object_key']} — " . ($change['note'] !== '' ? $change['note'] : 'not reversible.'));
                }
                $id = $change['kind'] . ':' . $change['object_key'];
                if (!isset($objects[$id])) {
                    $objects[$id] = array('newest' => $change, 'oldest' => $change, 'broken' => null);
                } else {
                    // Walking from new to old: this change must have produced the state the next one started from.
                    if ($objects[$id]['oldest']['before_revision'] !== $change['after_revision'] && $objects[$id]['broken'] === null) {
                        $objects[$id]['broken'] = $change['changeset_id'];
                    }
                    $objects[$id]['oldest'] = $change;
                }
            }
        }

        $blobs = $context->blobs();
        $journal = $context->journal();
        $items = array();
        $conflicts = 0;
        foreach ($objects as $entry) {
            $newest = $entry['newest'];
            $oldest = $entry['oldest'];
            $subject = Subjects::forChange($context, $newest['kind'], $newest['object_key'], true);
            $key = $newest['object_key'];
            $currentState = $subject->capture();
            $current = Snapshot::revision($currentState);

            $conflict = null;
            if ($entry['broken'] !== null) {
                $conflict = "another change between the selected changesets also modified it (after changeset {$entry['broken']})";
            } elseif ($current !== $newest['after_revision']) {
                $last = $journal->lastChange($subject->kindName(), $key);
                $conflict = $last && $last['changeset_id'] > $newest['changeset_id']
                    ? "changed later by changeset {$last['changeset_id']} ({$last['source']}, {$last['tool']})"
                    : 'changed outside the journal since this change';
            }
            // A person with the object open would overwrite the restored state on their next save.
            $open = self::openInManager($context, $subject, $currentState);
            if ($open) {
                $reason = 'open in the manager by ' . $open['username'];
                $conflict = $conflict === null ? $reason : $conflict . '; ' . $reason;
            }
            if ($conflict !== null) { $conflicts++; }

            $target = null;
            if ($oldest['before_revision'] !== null) {
                $json = $blobs->get($oldest['before_revision']);
                if ($json === null) {
                    throw new ApiException('not_reversible', "The stored state of {$subject->kindName()} {$key} is no longer available.");
                }
                $target = json_decode($json, true);
            }
            // A kind may refuse to have an object put back or taken away; say so before anything is touched.
            self::assertRestorable($context, $subject, $currentState, $target, $ids);
            $extra = array();
            if ($oldest['extra_blob'] !== null) {
                $json = $blobs->get($oldest['extra_blob']);
                if ($json !== null) { $extra = json_decode($json, true); }
            }
            $items[] = array(
                'subject' => $subject, 'key' => $key, 'label' => $newest['label'],
                'action' => $target === null ? 'remove' : ($current === null ? 'recreate' : 'restore'),
                'target' => $target, 'extra' => $extra, 'conflict' => $conflict, 'open' => $open,
                'current_revision' => $current,
            );
        }
        self::assertGalleryBatch($context, $items);
        return array('items' => $items, 'conflicts' => $conflicts);
    }

    public static function openInManager(Context $context, Subject $subject, $current) {
        if ($subject instanceof GallerySubject) { return $subject->openInManager(); }
        if ($subject instanceof ObjectSubject && $current !== null) {
            return $subject->kind()->openInManager($context->modx, $subject->key());
        }
        return null;
    }

    public static function assertRestorable(Context $context, Subject $subject, $current, $target, array $changesetIds) {
        if ($subject instanceof ObjectSubject) {
            self::assertTransition($context, $subject, $current, $target, $changesetIds);
            foreach (array($target, $current) as $state) {
                if ($state !== null) { $subject->kind()->assertRestorable($state); }
            }
            $subject->kind()->assertUndoable($context->modx, $subject->key(), $target);
        }
        if ($subject instanceof GallerySubject) { $subject->assertRestorable($target); }
    }

    /** Only explicit undo enforces this invariant. Writer rollback restores the exact captured state. */
    public static function assertTransition(Context $context, Subject $subject, $current, $target, array $changesetIds) {
        if ($subject instanceof ObjectSubject) {
            $kind = $subject->kind();
            if ($kind instanceof UserKind) { $kind->assertExplicitUndo($context->modx, $subject->key(), $current, $target); }
            if ($kind instanceof PluginKind) { PluginKind::assertExplicitUndo($current, $target); }
            if ($kind instanceof PropertySetKind) { PropertySetKind::assertExplicitUndo($context->modx, $current, $target); }
        }
        self::assertDraftPublication($context, $subject, $target, $changesetIds);
    }

    public static function assertDraftPublication(Context $context, Subject $subject, $target, array $changesetIds) {
        if ($subject->kindName() !== 'resource' || $target === null || !Drafts::isPublishedOrScheduled($target['fields'])) { return; }
        $link = (new DraftStore($context->modx))->forUndo($context, $subject->key(), $changesetIds);
        if ($link && !ProductDraft::isLink($link)) {
            throw new ApiException('not_reversible', Drafts::PUBLICATION_ERROR);
        }
    }

    /** Keep gallery restoration separate from any removal of the restored product or its data. */
    public static function assertGalleryBatch(Context $context, array $items) {
        $galleries = array();
        foreach ($items as $item) {
            if ($item['subject'] instanceof GallerySubject) { $galleries[$item['key']] = true; }
        }
        if (!$galleries) { return; }
        foreach ($items as $item) {
            if ($item['subject']->kindName() !== 'resource') { continue; }
            $target = $item['target'];
            $removing = array();
            if ($target === null) {
                $removing = MiniShop2Gallery::productsInTree($context->modx, (int) $item['key']);
            } elseif (($target['fields']['class_key'] ?? '') !== 'msProduct' || (isset($target['relations']['ms2_data']) && !$target['relations']['ms2_data'])) {
                $removing = array($item['key']);
            }
            if (array_intersect(array_keys($galleries), $removing)) {
                throw new ApiException('not_reversible', 'Undo gallery changes separately from removing the product or its data.');
            }
        }
    }
}
