# 66 — Align TV input help with the supported API

Branch `task/66-tv-input-help` from local `main` after task 65. Read tasks 11 and 51,
`TvKind`, `TvInputTypes` and the `tv_input_types` help topic.

- Replace obsolete manager-only instructions with supported `fields.input_properties`,
  `fields.output_properties` and `relations.media_sources` examples. Explain map updates,
  per-context assignment and `null` removal. Cover existing custom types and resource picker
  options without implying that the component installs their widgets.
- Point the image and file requirements returned by `list_input_types` to
  `relations.media_sources`. Align numeric and date requirement hints with native MODX 2.8.8
  keys `minValue` / `maxValue` and `minDateValue` / `maxDateValue`. Preserve recommendation
  ranking, skeleton shape, tools and write behavior. Verify against the native TV templates.
- Adjust existing tests for the changed hints and help. Run `npm run check` and `npm test`
  on PHP 7.4. The architect will verify both help surfaces on fordev and update the changelog.

## Report

Based on `main` at `176dee9`.

- `TvInputTypes.php` points the image and file hints to per-context media sources and
  names the number and date bounds supported by the native MODX 2.8.8 widgets.
- `tv_input_types.md` explains replacement of nonempty option maps, contextual source
  assignment and removal, the resource picker and add-on widget options. The guide
  and the `TvKind.php` field description use the native image renderer's `alttext` option.
- I checked the native manager input templates and image output properties template,
  the resource-list and image renderers, and the TV update processor in the MODX 2.8.8
  distribution. The PHP fixtures check the help and hint text and retain the existing
  exact recommendation and creation skeleton assertions.
- `npm run check` and `npm test` passed in WSL on PHP 7.4.33 with 6276 PHP checks and
  43 Node tests.

## Review

- Deployed three files from `68fb728` to fordev, verified their hashes and saved originals
  in `.local/fordev-before-68fb728/`.
- The stand's help, TV field descriptions and input-type hints matched the writable API
  fields and relation. `suggest_type` still recommended an image TV for a single image.
