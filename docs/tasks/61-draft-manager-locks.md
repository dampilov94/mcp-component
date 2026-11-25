# 61 — Honor the manager-lock setting for draft operations

Branch `task/61-draft-manager-locks` from local `main` after task 60. Read spec sections 8 and
10, `InvokeAction`, the resource operation definitions, `Drafts` and `Manager/DraftService`.

- Honor existing `check_open: false` for create and discard. An open original must not
  block either operation. The generic plan marker should follow the same setting. The
  discard plan and handler must still report and respect the draft's own manager lock.
- Keep transaction touches, authorization, `force`, `apply_draft` checks for both resources,
  and the rename handler's own lock policy. Leave the informational operation path alone.
- Tighten the existing lock regression: it locks a different page from the creation target.
  Lock the actual original, then verify creation and discard without force, the original
  revision and lock, refusal on a locked draft, and unchanged apply behavior. Keep tests
  focused and run `npm run check` and `npm test` on PHP 7.4.

The architect will verify native MODX locks in an isolated instance, check the ordinary MCP
flow on fordev and update the changelog.

## Report

Based on `main` at `777fe1c`.

- `InvokeAction.php` reads `check_open` once for generic plan markers and confirmed
  operations. The transaction still touches its targets, and discard and apply keep their
  checks on the resources they modify.
- `tests/php/run.php` locks the actual original and verifies creation and discard without
  force, including the original's revision and lock. It checks that discard plans and
  refusals identify the draft's lock, and that apply still refuses either locked resource.
  These checks use the fake manager locks. Native MODX locks are part of the architect's
  verification.
- `npm run check` and `npm test` passed in WSL on PHP 7.4.33 with 6238 PHP checks and
  43 Node tests.

## Review

- Native MODX 2.8.8 verified creation by a draft-only token and confirmed discard while
  the original stayed locked and kept its revision. Both discard routes respected the
  draft lock, and apply respected the original lock. Plans showed only relevant locks.
- Deployed `InvokeAction.php` from `e9a3556` to fordev and verified its hash. Its backup is
  in `.local/fordev-before-e9a3556/`. The API created the draft, planned and confirmed
  discard, then removed the temporary objects with session undo.
