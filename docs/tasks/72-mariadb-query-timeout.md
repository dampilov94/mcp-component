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

## Report

Based on `main` at `a12db9f`.

- `QueryDbAction.php` probes the MySQL timeout in milliseconds and then the MariaDB
  timeout in seconds when the first probe or assignment fails. It keeps a stricter
  nonzero session limit and restores a changed variable from the validated numeric
  text returned by the server.
- The existing query tests use a simulated MySQL-style driver with local SQLite
  statements to check fallback on false returns and exceptions, preservation of
  stricter values and fractional restoration after success or failure.
- On isolated native MariaDB, the architect observed the ten-second session
  limit and the preserved stricter limit. The original fractional value was
  restored after both successful and failed queries.
- `npm run check` and `npm test` passed in WSL on PHP 7.4.33 with 6339 PHP checks and
  43 Node tests.

## Review

- Native MariaDB and MODX 2.8.8 used the ten-second session limit with previous values
  of zero and 20.125 seconds, and kept the stricter 2.125-second limit. A failed statement
  restored the original 30.750125-second value. The probe observed the session before
  preparing a harmless read-only statement.
- Deployed `QueryDbAction.php` from `9126dbe` to fordev and verified the hash. Its backup
  is in `.local/fordev-before-9126dbe/`. The manifest and direct call both respected the
  site's disabled SQL setting.
