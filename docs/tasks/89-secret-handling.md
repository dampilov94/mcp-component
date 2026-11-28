# Protect secrets in token issuance, builds and SQL diagnostics

Branch `task/89-secret-handling` from `main`.

- Require POST and send `Cache-Control: no-store` in the manager token creation
  processor. Keep the existing manager permission and response contract.
- Make `_build/build.transport.php` CLI-only before MODX bootstrap. Remove the
  URL token flow and preserve CLI output and package behavior. Do not build a release.
- Protect the database process list using the existing `modx_query_db` table
  guard. Preserve schema metadata and projection aliases.
- Add focused offline coverage for token issuance and the SQL guard. Run the
  standard checks and tests.

## Report

- The manager token creation processor sends `Cache-Control: no-store` and requires
  POST before token issuance. The existing settings permission and issuance response
  stay in place. MODX 2.8.8 already selects POST for the token form's Ajax parameters.
- The transport builder rejects non-CLI use before locating or loading MODX. CLI
  builds use their existing text log target and transport package assembly.
- `QueryDbAction` refuses the database process list through its existing SQL name
  guard. Ordinary schema metadata and explicit projection aliases remain available.
- Offline fixtures exercise issuance against fake MODX and check the SQL guard
  without executing queries against the process list. The architect verified GET,
  POST and `no-store` using a stub connector on local PHP. The web builder returned
  HTTP 403 before bootstrap, and its CLI path reached an isolated bootstrap marker.

## Review

Both runtime files from `df1a895` were backed up and deployed to fordev with byte
verification. The authenticated API responded, and the stand's disabled SQL setting
still kept the tool out of the manifest and blocked dispatch. Token issuance and the
SQL table guard were verified offline.
- `npm run check` and `npm test` passed on PHP 7.4.33 in the disposable WSL tree.
  The suite completed 5888 PHP checks and 45 Node tests with no skips.
