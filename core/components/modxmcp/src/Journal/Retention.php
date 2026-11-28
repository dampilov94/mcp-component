<?php
namespace ModxMCP\Journal;

use ModxMCP\Context;

/** Age and size limits for journal rows and their content-addressed snapshots. */
final class Retention {
    private const BATCH_LIMIT = 5;

    public function run(Context $context, $now = null) {
        $now = $now === null ? time() : (int) $now;
        $days = max(0, (int) $context->modx->getOption('modxmcp.history_retention_days', null, 30));
        $maxBytes = max(0, (int) $context->modx->getOption('modxmcp.history_max_bytes', null, 209715200));
        $removed = array('changesets' => 0, 'blobs' => 0, 'bytes' => 0);
        if ($days === 0 && $maxBytes === 0) { return $removed; }

        $journal = $context->journal();
        $blobs = $context->blobs();
        $cutoff = $days > 0 ? $now - $days * 86400 : 0;
        if ($days > 0) {
            for ($batch = 0; $batch < self::BATCH_LIMIT; $batch++) {
                $ids = $journal->oldestChangesetIds($cutoff, 500);
                if (!$ids) { break; }
                $deleted = $journal->deleteChangesets($ids, $cutoff);
                $removed['changesets'] += $deleted;
                if ($deleted === 0) { break; }
            }
        }
        $inventory = array();
        $oldBlobs = array();
        $grace = $now - 3600;
        foreach ($blobs->each() as list($hash, $bytes, $mtime)) {
            $inventory[$hash] = $bytes;
            if ($mtime < $grace) { $oldBlobs[$hash] = $bytes; }
        }
        if (!$inventory) { return $removed; }
        if ($maxBytes > 0) {
            $referenced = $journal->referencedBlobs();
            // Only snapshots the journal still refers to count against the limit. Blobs that
            // are merely waiting out their grace period will go on their own; deleting more
            // history because of them would free nothing.
            for ($batch = 0; $batch < self::BATCH_LIMIT; $batch++) {
                $total = 0;
                foreach ($referenced as $hash => $unused) { $total += $inventory[$hash] ?? 0; }
                if ($total <= $maxBytes) { break; }
                $newest = $journal->lastChangesetId();
                $ids = array_values(array_diff($journal->oldestChangesetIds(PHP_INT_MAX, 100), array($newest)));
                if (!$ids) { break; }
                $deleted = $journal->deleteChangesets($ids, $cutoff);
                $removed['changesets'] += $deleted;
                if ($deleted === 0) { break; }
                $referenced = $journal->referencedBlobs();
            }
        }
        if (!$oldBlobs) { return $removed; }
        // A writer may have started while retention was selecting rows. Check the
        // references again and confirm each old candidate's mtime before deleting.
        $referenced = $journal->referencedBlobs();
        foreach ($oldBlobs as $hash => $bytes) {
            if (!isset($referenced[$hash]) && $blobs->delete($hash, $grace)) {
                $removed['blobs']++;
                $removed['bytes'] += $bytes;
            }
        }
        return $removed;
    }
}
