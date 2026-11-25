# 57 — Preserve source lines in combined line edits

Branch `task/57-line-edit-order` from local `main` after task 56. Inspect `Code/LineEdit.php`,
both edit actions, their registry entries, and task 50. Both tools interpret edits against
the original text and must agree on the result regardless of the PHP sort implementation.

- Resolve and validate every edit against the original lines, including ranges relocated
  by `expect`. An insertion immediately before the first line of a replacement or deletion
  survives and precedes its result. Apply the replacement or deletion first at that offset.
- Several insertions at one position appear in request order. Keep a deterministic tie-break
  for PHP 7.4 and PHP 8. Refuse insertions strictly inside a replaced or deleted range after
  resolving `expect`, with `validation_failed`. This position has no surviving line boundary.
  Leave insertions directly after the range valid and keep existing replacement overlap,
  EOL, revision, dry-run and journal behavior.
- Keep the fix in the shared implementation. Add focused tests for both input orders,
  multiple insertions at the same position, and collisions with resolved ranges. Run
  `npm run check` and `npm test` on PHP 7.4.

The architect will document the ordering and verify both actions on fordev before merging.
