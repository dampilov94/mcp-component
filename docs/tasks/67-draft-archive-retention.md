# 67 — Keep live draft archive links during cleanup

Branch `task/67-draft-archive-retention` from local `main` after task 66. Read task 31,
spec sections 8 and 10, `DraftStore::reconcile`, and `Journal` pagination and retention.

- Delete an archived draft link only when its owning changeset is absent from the
  journal. Prefer one portable correlated `DELETE ... WHERE NOT EXISTS` against the
  two component tables. Do not use the paged changeset query as an existence check.
- Preserve the current link lifecycle, the `reconcile` failure handling and the journal's
  500-row selection limit. Keep the fix local to archive cleanup. SQL must work on MySQL
  and SQLite.
- Add a targeted fixture with more than 500 distinct retained changesets and at least
  one expired entry. Verify that the oldest retained draft link survives cleanup and
  that undo still restores the draft and its link. Verify that expired rows are removed.
  Run `npm run check` and `npm test` on PHP 7.4.

The architect will check the cleanup and undo on isolated native MODX with MariaDB,
verify the normal draft flow on fordev and update the changelog.

## Report

Based on `main` at `b93c370`.

- `DraftStore.php` removes orphaned archive rows with a correlated delete against
  the prefixed changeset table. Archive cleanup checks existence without journal
  pagination.
- The isolated fake MODX/SQLite fixture archives two real draft discards and seeds
  500 later archived IDs. It removes one changeset from the journal, checks the
  complete set of retained links and confirms undo restores the oldest retained
  draft, its original revision and its link.
- The architect confirmed the cleanup and the oldest retained draft undo on MODX
  2.8.8 with MariaDB.
- `npm run check` and `npm test` passed in WSL on PHP 7.4.33 with 6279 PHP checks and
  43 Node tests.

## Review

- Native MODX 2.8.8 and MariaDB kept 502 archived links with existing owners and removed
  the expired link. Undo restored the oldest discarded draft and its original link.
- Deployed `DraftStore.php` from `949c9c0` to fordev and verified the hash. Its backup is
  in `.local/fordev-before-949c9c0/`. A discard and undo through the MCP API restored the
  temporary draft and its link. Session cleanup removed the fixtures.
