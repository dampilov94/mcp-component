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
