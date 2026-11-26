# 71 — Require a kind for the history ID filter

Branch `task/71-history-object-filter` from local `main` after task 70. Read section 8.4
of the spec, `HistoryAction`, its registry entry, and the existing history tests.

- Return `validation_failed` before querying the journal when `modx_history` receives an
  `id` without `kind`. Keep the existing `key` rules, valid object and kind filters,
  unfiltered history and manager history behavior.
- Add a focused regression assertion near the existing history filter tests. Run
  `npm run check` and `npm test` on PHP 7.4.

The architect will update the help and changelog, and verify both API routes on fordev.

## Report

Based on `main` at `430d75f`.

- `HistoryAction.php` validates an ID without its kind before building the journal
  filter. The existing key validation runs first.
- `tests/php/run.php` asserts `validation_failed` for an ID-only request next to the
  valid kind-and-ID lookup. The fake MODX suite exercises the action directly. The
  architect verifies both HTTP routes on the stand.
- `npm run check` and `npm test` passed in WSL on PHP 7.4.33 with 6330 PHP checks and
  43 Node tests.

## Review

- Both fordev API routes refused `id` without `kind` and accepted the complete filter.
  Session and string-key filters also worked on the bridge route. The help described the
  complete filter. The check made no changes to site objects.
- Deployed two files from `6451b58` to fordev and verified their hashes. Originals are
  in `.local/fordev-before-6451b58/`.
