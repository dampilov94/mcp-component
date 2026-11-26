# 73 — Refresh the MODX cache once per write batch

Branch `task/73-batch-cache-refresh` from local `main` after task 72. Read spec section 7,
`Writer`, `Transaction`, `Objects::save`, the three batch paths below, and native MODX
2.8.8 resource and element processors and cache manager. Native `auto_publish` may write
resource state during a refresh.

- Coalesce native processor cache refreshes in confirmed `bulk_resources`, `replace` and
  `rename`. Pass `syncsite: 0`, `clearCache: 0` to the core resource processors and
  `clearCache: 0` to core chunk/template/snippet/plugin/TV update processors only during
  these batches. Let third-party events and other processors keep their own behavior.
- Refresh once for a batch that ran a cache-affecting processor. Resource-only batches
  refresh the existing resource providers for the union of affected contexts, including
  both contexts on a move. Element batches use the normal full refresh. Honor
  `syncsite_default` for bulk delete and undelete. Dry runs and no-ops refresh nothing.
- Flush before the successful after-snapshots are captured, since native MODX refresh can
  process scheduled publications. Keep returned revisions aligned, including `replace`.
  On a failed batch, refresh after rollback if a refresh was deferred or had already run.
  A cleanup failure must not mask the original write failure or leak locks. Single-object
  writes, permissions, native events and journaling must continue to work as before.
- Test batch refresh counts, dry runs and no-ops, failure and restore, and ordinary saves.
  Run `npm run check` and `npm test` on PHP 7.4. The architect verifies real processors on
  isolated MODX and the ordinary flow on fordev.
