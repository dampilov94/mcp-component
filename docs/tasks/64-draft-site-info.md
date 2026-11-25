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
