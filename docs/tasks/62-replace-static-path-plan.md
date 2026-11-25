# 62 — Keep protected static elements out of replace plans

Branch `task/62-replace-static-path-plan` from local `main` after task 61. Read task 04,
`ReplaceAction`, the registry, `CodeSearch`, `Kind::effectiveContent`, `StaticPath` and
the static write guard in `Objects`.

- A preview must skip a static element flagged outside `modxmcp.static_roots`. Do not
  search its database copy for replacement. Also exclude matching readable static files
  protected by the existing write policy. Keep one aggregate warning with no file paths,
  and keep those elements out of the revisions map, counts and truncation limit. Preserve
  existing missing-file handling and regular `modx_search` behavior.
- During confirmation, refuse the flagged static state and run the existing static write
  guard for planned matching static files during preflight, before any object is saved.
  Preserve revision-conflict precedence and the final guard in `Objects::save()`.
- Add focused tests for mixed preview, warning and counts, and all-or-nothing confirmation
  on a harmless temporary outside-root fixture. Preserve the existing static edit and undo
  tests. Run `npm run check` and `npm test` on PHP 7.4. Scope covers `modx_replace` only.

The architect will update the guide and verify the ordinary replacement flow on fordev.
