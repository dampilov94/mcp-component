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

## Report

Based on `main` at `485ef1d`.

- `ReplaceAction.php` skips outside-root static elements before matching, excludes
  readable matches that fail the static write policy, and emits one path-free warning.
  Confirmation checks revisions first, then validates static paths before saving any
  object.
- The fake MODX fixtures use harmless temporary files to cover the preview count and
  limit, independent search behavior, policy refusal before saves, and priority of a
  stale revision. They also check the rows, journal, events and file bytes after refusal.
  Native static writes and undo are covered in the architect's verification.
- `npm run check` and `npm test` passed in WSL on PHP 7.4.33 with 6252 PHP checks and
  43 Node tests.

## Review

- Native MODX 2.8.8 excluded an outside-root static file and emitted one warning without
  its path. Confirmation with a mixed selection left both files untouched. A valid plan
  replaced only the allowed file, and undo restored its original bytes.
- Deployed two files from `49f4fce` to fordev, verified their hashes and saved backups in
  `.local/fordev-before-49f4fce/`. The API served the updated guide and completed the
  preview, confirmation and undo cycle. Session undo removed the temporary chunk.
