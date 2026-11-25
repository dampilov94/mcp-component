# 68 — Find active references before deleting elements

Branch `task/68-find-usages-reference-accuracy` from local `main` after task 67. Read task
05, `Usages`, `FindUsagesAction`, `DeleteAction`, `ReferenceRewriter`, `GraphBuilder`,
`IntegrationReferences` and current fixtures.

- Fix name boundaries for Unicode letters/marks/numbers and `/`. Ignore MODX comments
  with nested tags and Fenom comments and ignore blocks without shifting line numbers.
  Recognize template argument keys such as `rowTpl` case-insensitively and keep names
  case-sensitive. Keep compatibility with the documented existing text patterns,
  invalid UTF-8 handling, source ordering and per-source match limit where possible.
- Add read-only sources recognized by the graph: element default properties and property
  sets, TV `@CHUNK` bindings, inline MIGX input options, template-named system settings,
  and miniShop2 order-status mail chunks by ID. Reuse existing property decoding, rules
  and integration readers where suitable. Respect read access and available groups for
  the new sources and do not include raw setting values or unrelated properties.
- Count each source object once even if it has multiple reference types. Preserve the
  limit/truncated contract, structural extras, and existing standalone MIGX/VirtualPage
  results. Keep both callers on `Usages::find`. Do not change `rename`, the graph UI or
  deletion enforcement.
- Extend focused PHP fixtures for boundaries, comment line numbers, case-insensitive
  property keys, structured references and `modx_delete {dry_run: true}`. Run
  `npm run check` and `npm test` on PHP 7.4.

The architect will update the guide/changelog and check genuine and ignored references
on fordev with a temporary fixture.
