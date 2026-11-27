# Protect drafts when deleting a resource subtree

Branch `task/78-draft-delete-cascade` from local `main` at `1d29d4c`. See sections 8.3 and
8.9 of the 2.0 specification and tasks 31, 45, 56 and 69.

- `modx_delete` on a resource and `modx_bulk_resources` with `operation: delete` must
  refuse to move a live descendant that is a linked draft or has an open draft to the
  trash. Apply the same rule to previews and to calls with `force`. Identify the
  blocking resource and its draft relationship using the existing delete error and advice.
- Reuse the existing cascade traversal and draft-link semantics (`DraftStore::listLinks`
  allows bounded batch queries). Inspect deeper levels and keep walking through trashed
  intermediate parents. An already trashed descendant, or an original with only a
  trashed draft, must not block deletion. Match native MODX 2.8.8's skipped site-start
  and site-unavailable branches for this delete cascade. Keep undelete behavior as is.
- Check the descendants under the same MCP locks used to journal the cascade. Preflight
  the entire bulk selection before any native delete processor runs. Reuse the checked
  IDs for journaling, and keep ordinary deletes and their undo working. Keep the native
  manager behavior and the separately managed apply/discard actions as they are.
- Use focused offline regression fixtures for single and bulk preview and confirmation,
  a deeper descendant, and an allowed delete and undo after a draft ceases to block.
  Run the repository checks with PHP 7.4.

## Report

Based on `main` at `1d29d4c`.

- `ResourceKind.php` shares the existing draft delete error across direct and descendant
  checks. It uses the bounded traversal to lock and capture the native targets, checks
  draft links in pages, and skips the configured protected branches.
- `DeleteAction.php` uses that check for previews and confirmed writes.
  `BulkResourcesAction.php` checks every selected tree before its first delete processor.
  When an earlier ancestor already trashed a selected resource, the batch skips calling
  a second processor for it.
- The fake MODX fixtures exercise both draft roles below a trashed parent, rejection
  before processor events, both skipped branches, and successful deletion and undo.
  The architect verifies the native behavior independently.
- `npm run check` and `npm test` passed in WSL on PHP 7.4.33 with 6433 PHP checks and
  43 Node tests.

## Review

The three runtime files from `ab9de82` and the bundled guide were deployed to fordev
and verified over FTPS. On the stand, both previews refused a nested draft and passed
after discarding it. Session undo removed all temporary resources. Confirmed deletion,
bulk preflight, protected branch selection and undo were exercised in the offline suite.
