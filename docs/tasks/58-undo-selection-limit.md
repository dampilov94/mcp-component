# 58 — Refuse oversized session and checkpoint undo selections

Branch `task/58-undo-selection-limit` from local `main` after task 57. Read spec section 8,
`UndoAction`, the action registry, the journal selector and `Manager/HistoryService`.

- Keep the existing limit of 500 matching changesets for `this_session` and `to_checkpoint`.
  Read one extra result in the same bounded selection so the first unprocessed changeset
  is detected before loading object history, building the plan or touching any objects.
  Preserve the existing selector filters and normal journal pagination.
- When more than 500 match, return `validation_failed` with `details.limit` and a message
  that nothing was undone and suggests selecting changesets by ID. Apply this to plans and
  confirmed requests, including `force` and manager checkpoint rollback. Keep explicit
  `last` and `changeset_id` behavior. Reuse the manager's existing action and error handling.
- Add focused regression checks for both selectors at 500 and above, unchanged data and
  history on refusal, and manager behavior. Use an isolated journal fixture. Run
  `npm run check` and `npm test` on PHP 7.4.

The architect will update the guide and spec, verify the boundary on disposable native MODX
and check the ordinary supported flow on fordev before merging.

## Report

Based on `main` at `ce3085a`.

- `Journal.php` now uses the existing filter and query for a bounded undo selection with
  one extra row. Ordinary journal pagination keeps its 500-row page cap.
- `UndoAction.php` returns `validation_failed` with `details.limit = 500` before loading
  object history when a session or checkpoint has over 500 matches. The message suggests
  undoing by changeset ID. The manager still calls the same action.
- The isolated SQLite/fake MODX fixture checks exactly 500 matching rows despite excluded
  history, then 501 matches across plans and confirmed and forced requests. It exercises
  the manager processor, checks the journal and content after refusals, and confirms an
  explicit undo followed by a manager rollback of exactly 500 changesets.
- `npm run check` and `npm test` passed in WSL on PHP 7.4.33 with 6222 PHP checks and
  43 Node tests.

## Review

- On disposable MODX 2.8.8 with MariaDB, both selectors planned 500 matches. An oversized
  session refused the plan and confirmed force. The manager refused an oversized checkpoint
  rollback. Journal status and object revisions were preserved.
- Deployed three files from `0d5f260` to fordev, verified their hashes and stored backups in
  `.local/fordev-before-0d5f260/`. The updated help was served. A two-changeset session
  was planned in full and successfully undone, removing the temporary chunk.
