# Validate explicit line ranges against expect

Branch `task/86-line-edit-range` from `main` at `c738b7e`. Applies to the shared
line editor used by `modx_edit_code` and `modx_edit_file` (see tasks 50 and 57).

- Reject a replacement or deletion with `validation_failed` when an explicit
  `end_line` specifies a different number of lines than `expect`. Check the length
  before matching or relocating the expected text. Use the existing line splitting.
- Retain length inference when `end_line` is omitted and retain unique relocation
  for valid replacements. Preserve inserts, where `expect` is already ignored.
- Update edit schemas and add focused offline fixtures. Run checks on PHP 7.4.

## Report

`LineEdit` preserves the distinction between an explicit `end_line` and an omitted
one. It verifies the expected line count before looking for a match. Both schemas and
the guide explain the rule. Offline fixtures cover unequal lengths in both directions,
an unchanged file after refusal, CRLF, inferred ranges, relocation and inserts.

## Review

`npm run check` and `npm test` passed on PHP 7.4.33 in WSL with 5861 PHP checks and
45 Node tests. The four component files from `2336c31` were deployed and verified
on fordev. Originals are in `.local/fordev-before-task86/`. A mismatched preview
was refused, a matching preview passed, and the fixture revision stayed the same.
Session undo removed the temporary chunk.
