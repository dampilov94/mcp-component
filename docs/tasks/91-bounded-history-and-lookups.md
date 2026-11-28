# Bound journal pruning and common lookups

Branch `task/91-bounded-history-and-lookups`, stacked on task 90.

- Keep one blob inventory per retention run, cap pruning batches, and recheck
  references and blob freshness before collecting any orphan. Keep the newest
  changeset for size-only pruning.
- Count recent activity by source in one query. Add the journal token index for
  clean installs and idempotent upgrades.
- Resolve resource names using a two-ID query. Mark the TV candidate scan limit
  in the rename plan when page values exceed the scan budget.
