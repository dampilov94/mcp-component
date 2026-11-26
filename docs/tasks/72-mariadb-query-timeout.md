# 72 — Apply the query timeout on MariaDB

Branch `task/72-mariadb-query-timeout` from local `main` after task 71. Read spec section 6,
task 20, task 55 and `QueryDbAction`, including the journal-free read-only execution path.

- Keep the existing ten-second bound where the server supports timeouts. Probe MySQL
  `max_execution_time` (milliseconds) and fall back to MariaDB `max_statement_time`
  (seconds) when the first variable is unavailable or cannot be set. Handle both false
  driver returns and exceptions. Preserve a stricter existing nonzero limit.
- Restore the exact prior variable value, including MariaDB fractional values, after
  success or failure. Interpolate only internal variable names and validated database
  numeric values. Keep existing transaction, parser, binding, row limits and access rules.
  Preserve compatibility when neither timeout variable is available.
- Add focused coverage if helpful through the existing tests. Run `npm run check` and
  `npm test` on PHP 7.4. The architect will verify the effective timeout and restored
  session value on native MariaDB, without enabling the tool on fordev.
