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

## Report

Based on `main` at `0536135`.

- `graph.js` uses the indexes built by `ingest` to connect a broken-link row to its
  placeholder by missing kind and name. Rows whose source node is absent still have
  no target. Unused rows keep resolving to real nodes through the existing index.
- `npm run check` and `npm test` passed in WSL on PHP 7.4.33 with 6274 PHP checks and
  43 Node tests.
- The architect's Chrome fixture verified filtered, duplicate, same-name,
  absent-source and unused rows through their browser click handlers.

## Review

- Chrome rendered the manager graph template with an isolated fixture. Clicks selected
  distinct missing chunk and snippet nodes of the same name, and revealed nodes hidden by
  the type filter. Repeated references reused a node, entries with no source did not
  navigate, and unused items still opened their details.
- Deployed `graph.js` from `0765546` to fordev. The original is in
  `.local/fordev-before-0765546/`. The public HTTP response matched the deployed hash and
  the local script.
