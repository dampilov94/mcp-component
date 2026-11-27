# Finish the current component audit

Branch `task/80-component-audit-followups` from local `main` at `7612c9c`.
See the protocol, write preview, dependency graph and manager sections of `docs/spec-2.0.md`.

## Runtime

- Keep both structured and text results on structured Streamable HTTP versions. Give
  `query_db` and `run_processor` a transport-aware budget that accounts for both copies,
  JSON string escaping, the response envelope and remaining legacy batch space. Keep
  the protocol 2 budget and final response-size checks. Verify with bounded results
  containing characters that need JSON escaping. Preserve replay and scope checks.
- Reuse `IntegrationReferences::migxReferences()` for inline MIGX TV input references,
  preserve the `migx`/binding labels, and handle `Throwable` in graph code reads.
- Keep byte windows UTF-8 valid, with a clear error if the supplied offset starts inside
  a character or the limit cannot fit the next character. Normal offsets must advance
  without dropping bytes. Keep binary and line modes intact.
- In update previews, compare stored datetimes with their equivalent API values. Keep
  malformed inputs from being mistaken for empty dates. Add a focused regression.
- Remove below-admin SQL code made obsolete by the admin-only tool. Keep an explicit
  admin authorization check on execution, unconditional protected schemas/token tables,
  and existing SQL and read-only transaction rules.

## Manager and packaging

- Describe `disabled_groups` and `max_read_bytes` in both setting lexicons.
- Provide EN/RU prompt titles, descriptions and messages in both transports, with stable
  command and argument names. Select from configured MODX languages with English fallback.
- Show an overview warning when the recorder plugin is missing, disabled or lacks required
  events, without changing the plugin or exposing unrelated information.
- Consolidate redundant plugin installation work while keeping exact event synchronization,
  upgrade semantics and package uninstall ownership. Verify before changing the installer.

Keep unrelated feature proposals out of this task. Run npm check and test on PHP 7.4.

## Report

- `query_db` and `run_processor` check their output against the remaining HTTP response
  space, with both representations, escaping, warnings and the response ID included.
  The final transport size guard and previously stored replay results remain authoritative.
- The graph uses the shared MIGX parser. File byte windows stay on UTF-8 boundaries and
  reject a limit that cannot fit the next character. Update previews compare datetimes in
  API form. The SQL tool retains its admin gate and unconditional restrictions.
- Both transports use the configured MODX manager language for prompt text and metadata,
  with `cultureKey` used when no manager language is configured and English as fallback.
- The manager warns about the plugin and its required events. The plugin vehicle owns its
  row, and the vehicle resolver synchronizes the event bindings after the row is saved.

## Review

`npm run check` and `npm test` passed on PHP 7.4.33 with 5700 PHP checks and 43 Node tests.
The temporary transport passed fresh installation and uninstall, plus an update from
alpha3 on disposable MODX 2.8.8 with MariaDB. The update preserved the plugin ID,
restored its code and synchronized the exact event set. The stock MODX Smarty rendered
all overview warning states in a local fixture.

Deployed and verified the 23 component files from `bd818d3` on fordev. The originals are
in `.local/fordev-before-task80/`. The stand returned matching prompt titles, arguments and
messages over protocol 2 and direct MCP HTTP. Response budget cases used the local HTTP
harness. The installer itself was checked on the disposable site.
