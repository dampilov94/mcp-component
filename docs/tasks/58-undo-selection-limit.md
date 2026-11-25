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
