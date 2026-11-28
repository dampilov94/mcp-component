# Align rendering, manager requests and journal diagnostics

Branch `task/92-audit-behavior-and-docs`, stacked on task 91.

- Match TV option previews and setting help to native MODX behavior. Cache allowed
  CORS preflights and require POST on mutating manager requests.
- Check resource and TV content for orphan candidates. Keep classical tags
  that MODX may process before pdoTools. Allow explicit Fenom chunk rendering.
- Record first after-only manager events with a baseline and no undo, and
  journal the explicit lint bypass flag. Expose bounded error-log and manager
  activity counts with their measurement windows and the existing visibility rules.

## Report

- The graph scans resource content and saved TV values in pages. It reports a
  skipped or incomplete scan when applicable. A classic tag inside a Fenom block
  can still be processed by MODX so the graph counts it as a reference.
- `modx_run` accepts `fenom: true` for named chunks. The normal renderer remains
  the default. Empty TV option maps keep their values in plans and saves.
- The first manager event with no before snapshot records the known state as a
  non-reversible history entry. Changed writes with an explicit `skip_lint` get
  a journal marker. The API reports shared error-log growth and recognises
  `manager_changes_since` in `modx_site_info`. The default activity window is 24 hours.
- Local PHP returned 405 before routing manager writes made with GET and
  accepted POST. The HTTP fixture also exercised CORS preflight caching.

## Review

The combined offline run passed `npm run check` and `npm test` with 5915 PHP
7.4.33 checks and 45 Node tests. All 41 changed component files were deployed
to fordev and verified against the local bytes. The authenticated API returned
site activity, the selected resource by name, a completed graph orphan scan,
and the open draft listing. The journal index migration awaits package upgrade.
