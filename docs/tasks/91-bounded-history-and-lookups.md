# Bound journal pruning and common lookups

Branch `task/91-bounded-history-and-lookups`, stacked on task 90.

- Keep one blob inventory per retention run, cap pruning batches, and recheck
  references and blob freshness before collecting any orphan. Keep the newest
  changeset for size-only pruning.
- Count recent activity by source in one query. Add the journal token index for
  clean installs and idempotent upgrades.
- Resolve resource names using a two-ID query. Mark the TV candidate scan limit
  in the rename plan when page values exceed the scan budget.

## Report

- Pruning reads the blob inventory once and processes at most five batches per
  limit on each run. A subsequent run picks up any remaining backlog.
- The package installer ensures a `token_id` index for both new and existing
  journals. File-only updates leave that installer step for the next package upgrade.
- The overview still shows the same source totals. Ambiguous resource names
  return two example IDs. A rename plan flags TV values beyond the first 200
  text candidates.
