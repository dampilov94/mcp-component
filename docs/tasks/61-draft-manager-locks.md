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
