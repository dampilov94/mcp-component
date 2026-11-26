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

## Report

Based on `main` at `10e78b5`.

- The three batch paths opt into deferral in `Transaction.php`. `Objects.php` passes
  the cache flags to supported core update processors, and `BulkResourcesAction.php`
  supplies them to resource delete and undelete. The batch uses MODX's resource
  providers with the context union, or a full refresh when an element processor
  requires one.
- The transaction refreshes before recording after-states and repeats the refresh
  after rollback when necessary. Cache cleanup errors are logged without replacing
  the original error. `ReplaceAction.php` returns committed revisions and skips
  processor calls for byte-identical text.
- The fake fixtures cover refresh counts, no-ops, cross-context scope, revision order,
  failed cleanup, lock release and ordinary saves. They simulate the publication
  side effect of a refresh. The architect checks native processors and scheduled
  publication on MODX 2.8.8.
- `npm run check` and `npm test` passed in WSL on PHP 7.4.33 with 6351 PHP checks and
  43 Node tests.

## Review

- Real MODX 2.8.8 refreshed once per resource, replace and rename batch. Preview and
  no-op batches did not refresh. Scheduled publication during a cache refresh appeared
  in the result revision. A single-object save retained its normal cache behavior.
- Deploying the five runtime files from `2d15910` to fordev preserved backups and matched
  the expected hashes. Two temporary chunks passed replace preview, confirmation and undo.
