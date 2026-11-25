# 55 — Restrict raw SQL to admin tokens

Branch `task/55-query-db-admin` from local `main` after task 54. Read `QueryDbAction`,
the action registry, section 6 of the spec and task 20. This task addresses raw SQL access.

- Require `Scope::ADMIN` for `modx_query_db`. The shared action registry controls the tool
  listing and dispatch on both transports. The existing setting still gates the tool.
- Keep the existing read-only transaction, parser protections, table restrictions and bounds.
  Keep the native setting descriptions in both languages consistent with the new scope.
- Keep testing SQL execution through the admin fixture. The narrower action access should
  not short-circuit the existing SQL guard assertions. Use a harmless constant query to
  test manifest exclusion and direct refusal for the develop scope, plus successful admin
  use when enabled and refusal when disabled. Run `npm run check` and `npm test` on PHP 7.4.

The architect will update the spec and changelog and check availability on the dedicated
fordev stand with its current settings. Skip unrelated changes to database tools and policies.
