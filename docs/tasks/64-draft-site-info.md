# 64 — Limit site info for draft-only tokens

Branch `task/64-draft-site-info` from local `main` after task 63. Read `SiteInfoAction`, its
registry entry, `DraftPolicy`, and the existing draft token tests. See spec sections 4 and 6.

- Omit `paths`, `database`, `php_version` and `counts.users` from `modx_site_info` for
  `draft_only`. Use `DraftPolicy::applies`, do not read the omitted settings or count users
  on that path, and keep the normal overview returned by all other existing scopes.
- Reflect the optional fields in the shared output schema and clarify the tool description.
  Keep the tool available to `draft_only` and retain its site and resource overview.
- Extend the existing draft-only regression block with focused assertions of omissions and
  compatibility for standard tokens. Run `npm run check` and `npm test` on PHP 7.4.

The architect will update the guide, verify authorization and schema on isolated native MODX
and check availability on fordev before merging.

## Report

Based on `main` at `5bcb1de`.

- `SiteInfoAction.php` reads PHP version, database details, paths and user count only for
  standard scopes. The shared schema makes PHP version optional alongside database
  details and paths. The tool description explains the draft-only response.
- The existing draft fixtures validate the reduced response against the schema and
  compare the common overview and full fields across standard scopes using fake MODX.
  The resource counts in this fixture are zero. The architect also checked the response
  and draft workflow on native MODX 2.8.8.
- `npm run check` and `npm test` passed in WSL on PHP 7.4.33 with 6274 PHP checks and
  43 Node tests.

## Review

- Two authenticated MCP tokens on isolated MODX 2.8.8 returned identical common fields.
  The draft-only response omitted the four technical fields. Its normal draft workflow
  also passed.
- Deployed two files from `93d9a5b` to fordev, verified their hashes and saved originals in
  `.local/fordev-before-93d9a5b/`. The administrator response, updated guide and draft operation
  availability were verified on fordev.
