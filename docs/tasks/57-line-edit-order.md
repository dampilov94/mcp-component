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

## Report

Based on `main` at `bee373b`.

- `Code/LineEdit.php` records range starts after resolving `expect` and rejects insertions
  inside those ranges. The splice order is descending by line, with ranges first at any
  shared offset and insertions reversed so the final text follows request order.
- `tests/php/run.php` exercises both actions with replacement, deletion, both request
  orders, multiple insertions and the two boundaries of a relocated range. It also tests
  rejection inside the range in dry runs and writes, and verifies the original content and
  revision after undo. The file fixture uses CRLF and has a final newline.
- The code action uses the fake MODX processor. Native MODX storage is part of the
  architect's stand check.
- `npm run check` and `npm test` passed in WSL on PHP 7.4.33 with 6200 PHP checks and
  43 Node tests.

## Review

- Deployed the two component files from `0904d9c` to fordev and verified their hashes.
  Backups are in `.local/fordev-before-0904d9c/`.
- Native `edit_code` and `edit_file` both reported the expected line count in dry run,
  rejected an insertion inside a replaced range without changing the revision, and saved
  the two insertions in request order before the replacement. The file kept its CRLF and
  final newline. Session undo removed both temporary fixtures.
- A focused local PHP 8.4.26 check also passed for insertion order, CRLF and refusal of
  an interior insertion after `expect` relocation.
