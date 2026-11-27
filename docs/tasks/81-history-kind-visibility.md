# Enforce kind visibility in the journal

Branch `task/81-history-kind-visibility` from local `main` at `306004e`.
See sections 6 and 8.6 of the 2.0 specification.

- Build journal visibility from registered kinds' read scope and group access. Include
  a token's denied groups even when one is also disabled globally. Keep the existing
  private integration restrictions and apply the same visibility to the history list
  and history diff. Manager history with an authenticated manager context remains able
  to inspect journal metadata when a capability group has been disabled.
- Filter restricted-only changesets before pagination and suppress filters on hidden
  kinds. Keep the visible objects in mixed entries and replace their summary with the
  existing generic summary. Direct diff of a hidden-only changeset returns `not_found`.
- Handle legacy and current order-status records, which are informational `invoke`
  changesets without change rows. Hide them before pagination and in direct diff when
  the order kind is hidden. Preserve the existing order audit for allowed admins and
  other objectless records. No schema migration is required. Today only order status
  has the informational invoke contract. Keep this distinction clear in the code.
- Close the corresponding summary and non-reversible error leak from `modx_undo`.
  Check visibility before the planner formats journal values. No changes to undo
  locking, and no partial undo of a mixed entry offered to a restricted token.
- Add focused offline fixtures for restricted user metadata, a mixed changeset, a
  denied group, restricted-only pagination, manager history, and informational order
  records. Use only synthetic data. Run the repo tests on PHP 7.4.

## Report

Based on `main` at `306004e`.

- `Visibility.php` derives hidden kinds from read scope and group access and checks
  every row selected for explicit undo before the planner uses its metadata.
- `Journal.php` filters restricted-only changesets and objectless order-status records
  before pagination. List and diff apply the same visibility. Mixed entries keep their
  visible objects and use the existing generic summary.
- Authenticated manager history retains metadata access when a group is disabled.
  Its object reconstruction and existing write checks still apply.
- Synthetic fixtures verify restricted users, denied groups, pagination, mixed results,
  no partial undo and legacy order metadata. The tests run on the offline MODX fixture.
- `npm run check` and `npm test` passed on WSL with PHP 7.4.33, 5721 PHP checks and
  43 Node tests. The test subprocess timeout was raised to 300 seconds in the
  isolated copy to accommodate the slower WSL run.

## Review

The five runtime files from `0fd4e44` and the updated guide were deployed and
verified over FTPS on fordev. The original files are in `.local/fordev-before-task81/`.
The stand's resource history filter and change details agreed over the two transports
before and after deployment. Visibility cases used synthetic journal records offline.
