# 63 — Keep write previews out of the change journal

Branch `task/63-preview-journal` from local `main` after task 62. Read spec sections 7.3
and 8, `Writer`, `Transaction`, and the registry entries and implementations of actions
that use `Writer` during a dry run.

- Pass the already computed dry-run flag explicitly from update, edit_code, delete,
  bulk_resources, write_file, edit_file, move_path and delete_path into the common writer.
  Keep their current snapshot and lock checks. A plan-only token uses this same path.
- Preview touches must not reconcile outside edits, write blobs, commit, prune history
  or restore captured objects after an error. Plans do not run mutation processors, so
  they need no cleanup of processor-created manager locks. Still release MCP locks.
- Keep actual writes and the manager recorder journaling outside changes as before. Keep
  the real rollback path. Authentication, replay records, retention tools and unrelated
  preview paths are outside this task.
- Add focused tests for outside content on an object and a file. Verify no history or
  blob changes in a dry run or plan-only call, and that the eventual write still records
  the external change separately. Include existing revision, failure and undo coverage.
  Run `npm run check` and `npm test` on PHP 7.4.

The architect will document the contract and verify it on fordev before merging.

## Report

Based on `main` at `a170ef1`.

- `Writer.php` passes the preview flag to `Transaction.php`. Preview transactions still
  capture locked state and release MCP locks. They skip external reconciliation,
  commit, rollback restoration and the cleanup of processor-created manager locks.
- The eight object and file write actions pass their existing dry-run decision. The
  default transaction behavior still applies to actual writes and the manager recorder.
- The fake MODX regression covers a database edit and an external file edit. It checks
  history and blobs with both explicit and forced previews, revision errors, actual
  writes that record the external changes separately, and undo back to the external
  content. Native MODX behavior is covered by the architect's stand verification.
- `npm run check` and `npm test` passed in WSL on PHP 7.4.33 with 6264 PHP checks and
  43 Node tests.

## Review

- On native MODX 2.8.8, a direct edit of harmless fixture content changed the live file
  revision. Both preview modes and a rejected stale-revision preview left its bytes,
  journal and blobs untouched. Confirmation recorded the external change separately, and
  undo restored the version present before the MCP edit.
- Deployed the eleven files from `8f159ef` to fordev, verified their hashes and saved
  originals in `.local/fordev-before-8f159ef/`. The API served the updated guide. A dry
  edit kept the revision and history intact, confirmation added one changeset, and session
  undo removed the temporary chunk.
