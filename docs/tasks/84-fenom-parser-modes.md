# Apply Fenom checks only where pdoTools parses Fenom

Branch `task/84-fenom-parser-modes` from local `main` at `21547d2`. See task 32 and
section 9.1 of the 2.0 specification.

- Distinguish chunk processing (`pdotools_fenom_default`) from templates and resource
  content (`pdotools_fenom_default` plus `pdotools_fenom_parser`, off by default).
  Both modes require pdoTools. The bundled pdoTools 2.13.3 page parser calls `fenom()`,
  which checks the default switch too. Keep the configured syntax pattern.
- Apply the mode to pre-save Fenom compilation, `fenom_syntax` and broken-link
  audit, and existing Fenom scanning in dependency graph and rename. Preserve classic
  MODX tag detection in either mode. Resource content currently participates in link
  audit; do not introduce a new pre-save lint or syntax audit over resource rows.
- Keep genuine Fenom inside HTML script/style tags visible to the compiler. Respect
  `{ignore}` and comments in Fenom reference scans and defer syntax semantics to the
  site's compiler. No change to PHP lint or conservative usage search before deletion.
- Test a normal template with inline JS in chunk-only mode, broken template and chunk
  Fenom in their active modes, and a resource Fenom link toggled by the page switch.
  Keep checks focused and run them on PHP 7.4.

## Report

- `Fenom` shares the source-kind rule. `FenomCheck` and `Objects` compile the original
  chunk or template text under its applicable mode, including Fenom inside script and
  style tags. The pdoTools 2.13.3 `pdoParser::processElementTags()` calls `fenom()` when
  `useFenomParser` is on, and `fenom()` also checks `useFenom` and the syntax pattern.
- `GraphBuilder` and `Rename` apply the same modes to their existing element scans.
  The graph skips Fenom literal blocks and comments even in its PHP-call heuristic
  when scanning active Fenom text. Classic tags and conservative usage searches keep
  their existing behavior.
- `SiteAudit` applies the page mode to template syntax and template and resource links.
  Resource writes and syntax audits keep their existing scope.
- The fake MODX fixture verifies when the compiler is called and the text it receives.
  The architect also verified both switch combinations, real Fenom in script tags and
  `{ignore}` with MODX 2.8.8 and pdoTools 2.13.3 in a disposable native fixture.
- `npm run check` and the PHP test leg passed on PHP 7.4.33 (5811 checks).
  The WSL bridge timed out at startup with dependencies on the Windows mount.
  The same Node test leg passed natively on Windows with PHP 7.4, 43 tests and no skips.

## Review

On disposable MODX 2.8.8 with pdoTools 2.13.3, chunk-only mode accepted an ordinary
template with inline JavaScript and still rejected invalid chunk Fenom. Page mode
checked Fenom inside script tags and accepted JavaScript inside `{ignore}`. Turning
off `pdotools_fenom_default` disabled compilation in both modes.

The six runtime files from `c87ff94` and both bundled guides were deployed and verified
over FTPS on fordev. Originals are in `.local/fordev-before-task84/`. The template
preview passed with the stand's page setting off. The on/off compiler checks were
verified on the disposable native site.
