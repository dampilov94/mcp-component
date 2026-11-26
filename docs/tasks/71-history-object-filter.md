# 71 — Require a kind for the history ID filter

Branch `task/71-history-object-filter` from local `main` after task 70. Read section 8.4
of the spec, `HistoryAction`, its registry entry, and the existing history tests.

- Return `validation_failed` before querying the journal when `modx_history` receives an
  `id` without `kind`. Keep the existing `key` rules, valid object and kind filters,
  unfiltered history and manager history behavior.
- Add a focused regression assertion near the existing history filter tests. Run
  `npm run check` and `npm test` on PHP 7.4.

The architect will update the help and changelog, and verify both API routes on fordev.
