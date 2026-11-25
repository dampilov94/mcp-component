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
