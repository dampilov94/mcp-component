# 60 — Preserve same-named chunk references when renaming a snippet

Branch `task/60-snippet-rename-tv-options` from local `main` after task 59. Read task 54,
`Rename`, `JsonReferences`, `RenameOperation` and the existing rename fixtures.

- Skip TV input-property reference rewriting when `rename` targets a snippet. These
  properties describe chunk and TV references. Keep the existing chunk and TV handling,
  including standalone MIGX configurations, and keep actual snippet references rewritable.
  The shared collector must apply the same rule to the plan and confirmed rename.
- Extend the existing snippet regression fixture with a same-named chunk and a TV input
  option referring to that chunk. Verify the TV is absent from the plan and stays untouched,
  the snippet and its real calls change, and undo restores them. Keep existing chunk and TV
  reference tests. Run `npm run check` and `npm test` on PHP 7.4.

The architect will verify the behavior on fordev and update the changelog.
