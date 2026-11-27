# Protect service and sudo users during writes and undo

Branch `task/77-protected-user-writes` from local `main` at `82627b2`.
See task 17 and section 8.6 of the 2.0 specification.

- Treat changes to either scheduled block field like a change to `blocked` in
  `UserKind::assertUpdatable()`. An unchanged date, including the empty date, is allowed.
- A user-requested undo (including through manager history) must refuse to change the
  configured service user. If either snapshot is a sudo account, refuse to create or remove
  it or change its sudo flag, username, authentication data, active flag or profile block
  state. Preserve normal undo of unrelated profile edits and ordinary users.
- Check the rule when planning undo and again using the snapshot captured under the write
  lock. `force` only resolves conflicts. Keep failure recovery in `Snapshot::restore()`
  able to restore a previously captured state. Return the existing `not_reversible` error.
- Add focused offline coverage for the new rules, including an allowed undo. Run the
  repository checks with PHP 7.4. Leave live accounts untouched during verification.

Changes to the service user's runtime privileges and to other kinds are separate work.

## Report

Based on `main` at `82627b2`.

- `UserKind.php` validates both sudo schedule fields and leaves the stored timestamps
  out of the processor's date parsing. `Objects.php` checks user write protection again
  using the user loaded in the locked write.
- `Undo.php` and `UndoAction.php` check protected user transitions during planning and
  under lock. The rules preserve ordinary edits and the independent `Snapshot` rollback.
- Offline regression fixtures exercise sudo schedule changes, unchanged dates, historical
  account/login/profile transitions, manager history, a permitted contact undo and
  transaction rollback. All account fixtures are synthetic.

## Review

`npm run check` and `npm test` passed on PHP 7.4.33 with 6414 PHP checks and 43 Node tests.
The four runtime files from `45293e0` were backed up, uploaded and verified over FTPS on
fordev. The updated stand returned the user schema and listed the undo tool. The protection
tests ran offline against fake MODX accounts.
- `npm run check` and `npm test` passed in WSL on PHP 7.4.33 with 6414 PHP checks and
  43 Node tests.
