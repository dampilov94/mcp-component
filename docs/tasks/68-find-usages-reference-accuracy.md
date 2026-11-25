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

## Report

Based on `main` at `42af966`.

- `Usages.php` preserves text match categories and line positions while masking
  comments and ignore blocks. It uses Unicode name boundaries for valid text and
  falls back to byte-wise matching for invalid UTF-8. Template and TV argument
  keys are case-insensitive, while names are case-sensitive.
- The lookup adds default properties, property sets, TV bindings and inline MIGX,
  visible template settings, and miniShop2 mail-body references. Text and stored
  matches share their source row and only the first five matches are shown per
  source. The setting row uses its key and a field label. `FindUsagesAction.php`
  describes these sources and delete previews continue to use the same lookup.
- `ReferenceRewriter.php` exposes the ignored spans for lookup, and
  `IntegrationReferences.php` exposes the existing MIGX walker for inline options.
- The fake MODX fixture tests syntax boundaries, line numbers, combined sources,
  access filtering, limits, and the compact delete preview. It uses a synthetic
  miniShop2 order-status row. `FakeModx.php` handles equality in grouped conditions
  for that query. The architect also verified text, default properties, TV options,
  the setting key and the delete preview on native MODX 2.8.8.
- `npm run check` and `npm test` passed in WSL on PHP 7.4.33 with 6288 PHP checks and
  43 Node tests.

## Review

- Native MODX 2.8.8 returned active source lines, default properties, TV bindings and
  inline MIGX options, and a system-setting reference identified by key. Delete preview
  returned the same sources. Order-status and read-group checks were covered offline.
- Deployed five files from `44e3080` to fordev and verified their hashes. Originals are
  in `.local/fordev-before-44e3080/`. The stand confirmed active matches, ignored comments
  and longer names, and reported the same source objects in both tools. Session undo
  removed the temporary chunks and TV.
