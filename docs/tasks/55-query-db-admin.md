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

## Report

Based on `main` at `c529080`.

- `QueryDbAction` declares the existing `admin` scope and continues to require the site
  setting. The setting help reflects the new scope in English and Russian.
- The offline endpoint denies a harmless constant select to a develop token and omits the
  tool in both manifests. It exercises admin execution with the setting enabled and refusal
  with it disabled. The PHP tests reach the SQL guards through the admin action and exercise
  the below-admin guard rules directly.
- `npm run check` and `npm test` passed in WSL on PHP 7.4.33. The run covered 6122 PHP
  checks and 43 Node tests with no skips.

## Review

- Verified all five deployed files on fordev from `62986af`. The live setting is off, so the
  tool was absent from the admin manifest and dispatch refused a constant query. Refreshed
  the MODX cache for the English and Russian manager descriptions. The enabled authorization
  cases were verified offline on both transports.
