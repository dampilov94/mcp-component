# 65 — Open broken-link nodes from the graph sidebar

Branch `task/65-graph-broken-link-navigation` from local `main` after task 64. Read task 14
and the graph's `ingest`, `renderIssues` and click handler in `graph.js`.

- Resolve each broken-link row to the placeholder node created by `ingest`. Reuse its
  existing index by missing kind and name. Keep same-named missing chunks and snippets
  distinct and reuse the placeholder when several sources refer to the same element.
- Preserve unused-item navigation, entries whose source node is absent, and the existing
  reveal, select and center actions. Keep the fix in the graph UI.
- Run `npm run check` and `npm test`. The architect will exercise the sidebar in a browser
  with same-named missing elements, a filtered node and an unused element, then verify the
  deployed asset on fordev.
