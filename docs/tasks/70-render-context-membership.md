# 70 — Check the exact resource and context in the render gate

Branch `task/70-render-context-membership` from local `main` after task 69. Read task 52,
`RenderGate`, `RenderKeys`, the native `modContextResource` map and xPDO `getCount()`.

- Use named `context_key` and `resource` criteria for the secondary-context lookup.
  Keep the primary context path, existing permission checks, token binding, one-time
  semantics and cache controls.
- Add focused assertions to the render-gate fixtures for a resource explicitly linked to
  the active context and for unrelated context/resource pairs. Run `npm run check` and
  `npm test` on PHP 7.4.

The architect will verify the composite lookup on native MODX 2.8.8, check the deployed
file on fordev and update the changelog.

## Report

Based on `main` at `57e3771`.

- `RenderGate.php` checks secondary membership with named `context_key` and
  `resource` criteria. The MODX 2.8.8 map declares those as the composite key,
  and xPDO `getCount()` forwards its criteria to `newQuery()`.
- The offline fixture verifies that separate partial matches do not grant a
  render, refusal consumes the key, and the exact link permits rendering
  in memory with caching disabled. The architect verified the lookup on MODX
  2.8.8, including the primary path and one-time key behavior.
- `npm run check` and `npm test` passed in WSL on PHP 7.4.33 with 6328 PHP checks and
  43 Node tests.

## Review

- On native MODX 2.8.8 with MariaDB, an exact secondary `modContextResource` link allowed
  the uncached preview. Other-resource and other-context links were refused, replay was
  refused, and the main context still worked without changing the stored resource.
- Deployed `RenderGate.php` from `5c92b04` to fordev and verified its hash. Its original
  is in `.local/fordev-before-5c92b04/`. Ordinary `modx_check_page` returned a successful
  draft preview, and session undo removed the test objects.
