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
