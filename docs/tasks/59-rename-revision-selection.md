# 59 — Match rename revisions to the current plan

Branch `task/59-rename-revision-selection` from local `main` after task 58. Read task 54,
`Rename`, `RenameOperation`, `InvokeAction` and the journal touch path.

- Recompute the current rename plan with the token's writable kinds. The submitted
  `expected_revisions` must have exactly the same keys as the element and current rewrite
  targets. Reject surplus keys and keep the revision conflict when a planned target is
  missing or changed. A bound on input size must allow 500 rewrite targets plus the element.
- Validate key membership before the first object lock or journal touch. Use the recomputed
  kinds and identifiers for the touches and keep revision checks under lock. Preserve the
  manager lock guard and `force` behavior for the renamed element and rewrite targets.
  A narrow invoke option letting this operation touch its own target is acceptable. Keep
  the default invoke path and other operation behavior as they are.
- Use a benign non-target fixture for the extra-key regression test. Verify refusal without
  object or journal writes, acceptance of an exact map, and existing conflicts, force and
  undo. Run `npm run check` and `npm test` with PHP 7.4.

The architect will update the guide and verify the confirmed rename and cleanup on fordev.

## Report

Based on `main` at `a579725`.

- `Rename.php` compares the submitted revision keys with the current writable rewrite
  targets and renamed element. It allows 501 entries and rejects missing or surplus keys
  before taking locks. Revision and manager lock checks use the planned kinds and IDs.
- `RenameOperation.php` opts into managing its own target touch in `InvokeAction.php`.
- The fake MODX checks cover a benign surplus chunk, a missing primary revision and
  rejection before lock acquisition. They verify the exact map with a manager-locked page,
  a successful forced rename and undo. Native processor behavior is part of the stand check.
- `npm run check` and `npm test` passed in WSL on PHP 7.4.33 with 6230 PHP checks and
  43 Node tests.

## Review

- Deployed four files from `0c7db60` to fordev and verified their hashes. Backups are in
  `.local/fordev-before-0c7db60/`.
- The fordev API refused a map with an extra temporary chunk and preserved the revisions,
  source name, reference text and session history. It accepted the exact map and rewrote
  the reference. Session undo removed all three temporary chunks.
