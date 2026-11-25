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

## Report

Based on `main` at `e890e97`.

- `Rename.php` skips the TV input-property pass for snippet renames in the collector shared
  by planning and confirmation. Chunk and TV renames still use their existing rules.
- `tests/php/run.php` extends the fake MODX fixture with a same-named chunk and a MIGX TV
  option pointing to it. Both are absent from the snippet plan and retain their stored
  values through confirmation. The explicit snippet calls are rewritten and restored by undo.
  Native MODX storage is covered by the architect's stand check.
- `npm run check` and `npm test` passed in WSL on PHP 7.4.33 with 6232 PHP checks and
  43 Node tests.

## Review

- Deployed `Rename.php` from `74728bd` to fordev and verified the hash. The original is
  in `.local/fordev-before-74728bd/`.
- The fordev plan listed the snippet and its caller. Confirmation rewrote the snippet
  call while preserving the same-named chunk, the chunk tag and direct and nested TV
  input options. Undo restored the call and the original name. Session undo removed all
  four temporary objects.
