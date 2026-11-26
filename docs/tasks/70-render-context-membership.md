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
