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
