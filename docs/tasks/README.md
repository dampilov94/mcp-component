# Task briefs for the executor

One brief = one branch = one reviewable change. The architect writes the briefs and merges;
the executor implements them. Rules for both roles are in `AGENTS.md` ("Two-agent workflow").

## Executor: how to do a task

1. Read `AGENTS.md` in full, then the brief. Read the code the brief points to before
   writing anything. `docs/spec-2.0.md` is the specification (in Russian); the brief names
   the sections that matter.
2. Create the branch named in the brief from the current `main`:
   `git switch main && git pull --ff-only && git switch -c task/NN-name`.
3. Implement only what the brief asks. If something outside its scope looks wrong, write it
   down in your report instead of fixing it. If the brief is ambiguous or contradicts the
   code, choose the most conservative reading, say so in the report, and continue.
4. Add tests as the brief specifies. Run `npm run check` and `npm test`; both must pass.
5. Commit to your branch (one or a few commits, imperative English subject, no attribution
   lines). Do not push, do not merge, do not deploy, do not run `scripts/stand/*`.
6. Append a `## Report` section to the brief file, in the same commit or a final one:
   - what you implemented, file by file, in a few lines;
   - every deviation from the brief and why;
   - what you could verify only against the fake MODX and want checked on the stand;
   - open questions.
   Then tell the user the branch is ready for review.

Do not edit other briefs, `docs/spec-2.0.md`, `CHANGELOG.md`, version numbers, `.env`,
`.mcp.json`, `.local/` or anything under `scripts/stand/`.

## Architect: review loop

Read the diff against `main`, run the checks, deploy the branch to the stand
(`python3 scripts/stand/deploy.py`), run the matching `scripts/stand/check-*.cjs` plus any
check the brief adds, then either merge into `main` (updating `CHANGELOG.md` and the status
below) or append a `## Review` section to the brief with numbered change requests.

## Status

| # | Brief | Branch | Status |
|---|---|---|---|
| 01 | [modx_duplicate](01-duplicate.md) | `task/01-duplicate` | merged |
| 02 | [Journal retention](02-journal-retention.md) | `task/02-journal-retention` | merged |
| 03 | [modx_search](03-search.md) | `task/03-search` | merged |
| 04 | [modx_replace](04-replace.md) | `task/04-replace` | merged |
| 05 | [modx_find_usages](05-find-usages.md) | `task/05-find-usages` | merged |
| 06 | [modx_read_log](06-read-log.md) | `task/06-read-log` | merged |
| 07 | [modx_maintenance](07-maintenance.md) | `task/07-maintenance` | merged |
| 08 | [Access kinds](08-access-kinds.md) | `task/08-access-kinds` | merged |
| 09 | [Usages in the delete dry run](09-delete-usages.md) | `task/09-delete-usages` | merged |
| 10 | [modx_invoke and membership](10-invoke.md) | `task/10-invoke` | merged |
| 11 | [TV operations](11-tv-operations.md) | `task/11-tv-operations` | merged |
| 12 | [make_static and auto-static](12-make-static.md) | `task/12-make-static` | merged |
| 13 | [modx_check_page](13-check-page.md) | `task/13-check-page` | merged |
| 14 | [modx_dependency_graph](14-dependency-graph.md) | `task/14-dependency-graph` | merged |
| 15 | [Object keys that are not numeric ids](15-object-keys.md) | `task/15-object-keys` | merged |
| 16 | [Settings kinds](16-settings-kinds.md) | `task/16-settings-kinds` | merged |
| 17 | [Kind user](17-users.md) | `task/17-users` | merged |
| 18 | [Access rules](18-access-rules.md) | `task/18-access-rules` | merged |
| 19 | [Packages](19-packages.md) | `task/19-packages` | merged |
| 20 | [run_processor and query_db](20-escape-hatches.md) | `task/20-escape-hatches` | merged |
| 21 | [miniShop2 products and options](21-minishop2-products.md) | `task/21-minishop2-products` | merged |
| 22 | [miniShop2 links and orders](22-minishop2-links-orders.md) | `task/22-minishop2-links-orders` | merged |
| 23 | [MIGX](23-migx.md) | `task/23-migx` | merged |
| 24 | [VirtualPage](24-virtualpage.md) | `task/24-virtualpage` | merged |
| 25 | [History page](25-history-page.md) | `task/25-history-page` | merged |
| 26 | [Recording manager edits](26-manager-recorder.md) | `task/26-manager-recorder` | merged |
| 27 | [Open in the manager](27-manager-lock.md) | `task/27-manager-lock` | merged |
| 28 | [modx_audit_site](28-audit-site.md) | `task/28-audit-site` | merged |
| 29 | [modx_run](29-run.md) | `task/29-run` | merged |
| 30 | [Tokens page and panel](30-tokens-panel.md) | `task/30-tokens-panel` | merged |
| 31 | [Resource drafts](31-drafts.md) | `task/31-drafts` | merged |
| 32 | [Fenom](32-fenom.md) | `task/32-fenom` | merged |
| 33 | [Scenarios (prompts)](33-prompts.md) | `task/33-prompts` | merged |
| 34 | [MCP over HTTP](34-mcp-http.md) | `task/34-mcp-http` | merged |
| 35 | [Static paths, cleanup, fixes](35-security-cleanup.md) | `task/35-security-cleanup` | merged |
| 36 | [property_set, lexicon_entry, source properties](36-missing-kinds.md) | `task/36-missing-kinds` | merged |
| 37 | [File boundaries and static file cleanup](37-file-boundaries.md) | `task/37-file-boundaries` | merged |
| 38 | [MCP warnings and response limits](38-mcp-warnings-limits.md) | `task/38-mcp-warnings-limits` | merged |
| 39 | [Property diffs, history keys and prompts](39-properties-history-prompts.md) | `task/39-properties-history-prompts` | merged |
| 40 | [Replace 1.x with a fresh 2.0 installation](40-clean-install-guide.md) | `task/40-clean-install-guide` | merged |
| 41 | [Token labels and credential reads](41-token-and-credential-guards.md) | `task/41-token-and-credential-guards` | merged |
| 42 | [Alpha2 review follow-ups](42-review-followups.md) | `task/42-review-followups` | merged |
| 43 | [Draft-only token](43-draft-only.md) | `task/43-draft-only` | merged |
| 44 | [Shareable draft preview](44-draft-preview.md) | `task/44-draft-preview` | merged |
| 45 | [miniShop2 product drafts](45-product-drafts.md) | `task/45-product-drafts` | merged |
| 46 | [ClientConfig values](46-clientconfig.md) | `task/46-clientconfig` | merged |
| 47 | [miniShop2 gallery reads and safe restore](47-minishop2-gallery.md) | `task/47-minishop2-gallery` | merged |
| 48 | [miniShop2 gallery writes and byte-level undo](48-minishop2-gallery-writes.md) | `task/48-minishop2-gallery-writes` | merged |
| 49 | [Redirector for alias changes](49-redirector.md) | `task/49-redirector` | merged |
| 50 | [Search and line edits in files](50-file-lines.md) | `task/50-file-lines` | merged |
| 51 | [Log repeats, TV sources, API pause, history by token](51-small-wins.md) | `task/51-small-wins` | merged |
| 52 | [check_page renders drafts](52-check-draft.md) | `task/52-check-draft` | merged |
| 53 | [miniShop2 vendors, deliveries, payments](53-ms2-references.md) | `task/53-ms2-references` | merged |
| 54 | [Rename with references](54-rename.md) | `task/54-rename` | merged |
| 55 | [Restrict raw SQL to admin tokens](55-query-db-admin.md) | `task/55-query-db-admin` | merged |
| 56 | [Keep linked page drafts unpublished](56-draft-publication.md) | `task/56-draft-publication` | merged |
| 57 | [Preserve source lines in combined line edits](57-line-edit-order.md) | `task/57-line-edit-order` | merged |
| 58 | [Refuse oversized undo selections](58-undo-selection-limit.md) | `task/58-undo-selection-limit` | merged |
| 59 | [Match rename revisions to the current plan](59-rename-revision-selection.md) | `task/59-rename-revision-selection` | merged |
| 60 | [Preserve chunk links during snippet rename](60-snippet-rename-tv-options.md) | `task/60-snippet-rename-tv-options` | merged |
| 61 | [Honor draft manager lock settings](61-draft-manager-locks.md) | `task/61-draft-manager-locks` | merged |
| 62 | [Keep protected static elements out of replace plans](62-replace-static-path-plan.md) | `task/62-replace-static-path-plan` | merged |
| 63 | [Keep write previews out of the change journal](63-preview-journal.md) | `task/63-preview-journal` | merged |
| 64 | [Limit site info for draft-only tokens](64-draft-site-info.md) | `task/64-draft-site-info` | merged |
| 65 | [Open broken-link nodes from the graph sidebar](65-graph-broken-link-navigation.md) | `task/65-graph-broken-link-navigation` | merged |
| 66 | [Align TV input help with the API](66-tv-input-help.md) | `task/66-tv-input-help` | merged |
| 67 | [Keep live draft archive links during cleanup](67-draft-archive-retention.md) | `task/67-draft-archive-retention` | merged |
| 68 | [Find active references before deleting elements](68-find-usages-reference-accuracy.md) | `task/68-find-usages-reference-accuracy` | merged |
| 69 | [Keep trashed drafts out of the open-draft workflow](69-trashed-drafts.md) | `task/69-trashed-drafts` | merged |
| 70 | [Check exact render context membership](70-render-context-membership.md) | `task/70-render-context-membership` | merged |
| 71 | [Require a kind for the history ID filter](71-history-object-filter.md) | `task/71-history-object-filter` | merged |
| 72 | [Apply the query timeout on MariaDB](72-mariadb-query-timeout.md) | `task/72-mariadb-query-timeout` | merged |
| 73 | [Refresh the MODX cache once per write batch](73-batch-cache-refresh.md) | `task/73-batch-cache-refresh` | merged |
| 74 | [Bound resource and lookup work in lists](74-list-performance.md) | `task/74-list-performance` | merged |
| 75 | [Align manager hints, installer defaults and diagnostics](75-manager-and-diagnostics.md) | `task/75-manager-and-diagnostics` | merged |
| 77 | [Protect service and sudo users during writes and undo](77-protected-user-writes.md) | `task/77-protected-user-writes` | merged |
| 78 | [Protect drafts when deleting a resource subtree](78-draft-delete-cascade.md) | `task/78-draft-delete-cascade` | merged |
| 79 | [Use the service user's stored MODX permissions](79-service-user-permissions.md) | `task/79-service-user-permissions` | merged |
| 80 | [Finish the current component audit](80-component-audit-followups.md) | `task/80-component-audit-followups` | merged |
| 81 | [Enforce kind visibility in the journal](81-history-kind-visibility.md) | `task/81-history-kind-visibility` | merged |
| 82 | [Recheck the entire undo under its write locks](82-undo-locked-preflight.md) | `task/82-undo-locked-preflight` | merged |
| 83 | [Protect the packaged recorder plugin from API changes](83-protect-recorder-plugin.md) | `task/83-protect-recorder-plugin` | merged |
| 84 | [Apply Fenom checks only where pdoTools parses Fenom](84-fenom-parser-modes.md) | `task/84-fenom-parser-modes` | merged |
| 85 | [Complete the remaining review corrections](85-audit-followups.md) | `task/85-audit-followups` | merged |
| 86 | [Validate explicit line ranges against expect](86-line-edit-range.md) | `task/86-line-edit-range` | merged |
| 87 | [Finish validation before resource writes](87-resource-write-preflight.md) | `task/87-resource-write-preflight` | merged |
| 88 | [Keep directory listing within the read policy](88-list-files-boundaries.md) | `task/88-list-files-boundaries` | merged |
| 89 | [Protect secrets in token issuance, builds and SQL diagnostics](89-secret-handling.md) | `task/89-secret-handling` | merged |
| 90 | [Make draft preview omissions and unexpected publication visible](90-draft-preview-warnings.md) | `task/90-draft-preview-warnings` | merged |
| 91 | [Bound journal pruning and common lookups](91-bounded-history-and-lookups.md) | `task/91-bounded-history-and-lookups` | merged |
| 92 | [Align rendering, manager requests and journal diagnostics](92-audit-behavior-and-docs.md) | `task/92-audit-behavior-and-docs` | merged |

## Doing several briefs in a row

Do the briefs in number order. The architect may not have merged the previous one yet;
then **stack**: create the next branch from the previous task branch instead of `main`
(`git switch task/03-search && git switch -c task/04-replace`). Each branch then contains
the earlier tasks plus its own commits, and the tool and kind counts asserted in the tests
simply accumulate. Rules for a stack:

- one branch per brief, never several briefs in one branch, never commits for a later
  brief on an earlier branch;
- do not rewrite or rebase a branch once you have reported it;
- start each report with the line `Based on: <branch or main> at <short sha>`;
- if a later brief needs a fix to code from an earlier one, make it on the later branch
  and list it under deviations;
- if `main` moved because the architect merged something with changes, do not merge or
  rebase onto it yourself — keep stacking; the architect integrates.

Lessons from briefs 01–08 (all of the architect's corrections came from these):

- The fake MODX is ASCII-clean and tidy; real sites are not. Use Unicode-aware functions
  for anything that compares or folds text (`mb_*`, `/u` patterns), and include Cyrillic
  in your test data.
- Do not add checks the brief does not ask for on return values of MODX calls: several
  MODX methods return false in normal situations (e.g. `modCacheManager::refresh()`).
- Files MODX writes are not always the bytes you gave it: snippet and plugin files get an
  opening PHP tag (`Kind::fileContent()` / `codeFromFile()` handle it). Anything that
  reads or writes a static file must go through the kind.
- MySQL reserved words (`key`, `order`, `group`, `rank`) must be quoted where xPDO does not
  quote them (sort columns: `$modx->escape()`); the fake now fails on them like MySQL.
- Think about how a token could read or change through a side door what a rule forbids
  (copying, changing a type, undo). Test those doors.
- When MODX's real behaviour or data format matters, read it in `modx-example-2-8-8/`
  rather than trusting the brief's summary, and say in the report where the two differ.

Stop and report after each brief only if you are blocked; otherwise continue with the next
one and tell the user at the end which branches are ready.

Lessons from briefs 25–26:

- A page that shows details "below the table" hides them off screen on a full page; open
  details next to what was clicked.
- MODX fires some events it never registered (`OnContextUpdate`); a plugin can only be attached
  to events present in the `modEvent` table. Check `_build`/setup data, not only `invokeEvent`.
- When the journal differs from an object's current state, the difference belongs to whoever is
  acting now only if their action has no before-event; otherwise it was made earlier by someone
  unknown.

Lessons from briefs 27–29:

- MODX processors can leave state behind that looks like a person's action (the resource delete
  processor locks children and never unlocks them). Anything that reads such state must tell
  "there before the call" from "left by the call".
- A setting added in `_build/data/transport.settings.php` exists on a site only after a package
  install; on the stand (deployed file by file) it must be created by hand before checking.

Lessons from briefs 33–34:

- Shared hosting often runs PHP under FastCGI behind Apache, which drops the `Authorization`
  header before PHP sees it; anything a client must authenticate with goes in a custom header too.
- A long executor run is lost when the host machine sleeps; commit work in progress early.

<a id="handoff-2026-11-24"></a>

## Handoff (2026-11-29)

- Tasks 90–92 are merged locally. The stand has all 41 changed component files
  from `5d27a03`, verified over FTPS. Original files are in
  `.local/fordev-before-task90-92/`. The authenticated activity summary,
  resource name lookup, orphan scan and draft listing passed on fordev.
  Both offline checks passed on PHP 7.4.33 with 5915 PHP checks and 45 Node
  tests. The new journal token index is applied by the package installer.
- Task 89 is merged locally. Both runtime files from `df1a895` were deployed and
  verified over FTPS on fordev. Originals are in `.local/fordev-before-task89/`.
  The authenticated API still works with raw SQL disabled. PHP 7.4.33 passed 5888
  checks and all 45 Node tests passed in WSL. The package builder was checked on
  local PHP without building a release.
- Tasks 87 and 88 are merged locally. Six files from `22d882c` were deployed and
  verified on fordev. Originals are in `.local/fordev-before-task87-88/`. The stand
  listing, two-page reorder, undo and fixture cleanup passed. PHP 7.4.33 passed 5880
  checks and all 45 Node tests passed in WSL.
- Task 86 is merged locally. Four component files from `2336c31` were deployed
  and verified on fordev. Originals are in `.local/fordev-before-task86/`. Range
  previews passed on a temporary chunk, which session undo removed. PHP 7.4.33
  passed 5861 checks and all 45 Node tests passed in WSL.
- Task 85 is merged locally. The 41 component files from `c440ab2` were deployed and
  verified on fordev. Originals are in `.local/fordev-before-task85/`. The stand's
  preflight, authenticated API and file root response passed. PHP 7.4.33 passed 5854
  checks and all 45 Node tests passed in the disposable WSL checkout.
- Task 84 is merged locally. fordev has six runtime files from `c87ff94` and two updated
  guides, verified over FTPS. Originals are in `.local/fordev-before-task84/`. Ordinary
  template preview passed there, and disposable MODX 2.8.8 with pdoTools 2.13.3 covered
  both modes and `{ignore}`. PHP 7.4.33 passed 5811 checks in WSL. All 43 Node tests passed
  with PHP 7.4 and SQLite on Windows after the initial WSL startup timeout.
- Task 83 is merged locally. fordev has the 14 runtime files from `8793930` and the
  updated guide, verified over FTPS. Originals are in `.local/fordev-before-task83/`.
  Recorder reads and update preview refusal passed on fordev, along with creation,
  editing and session undo for a temporary disabled plugin. PHP 7.4.33 passed 5801
  PHP checks and 43 Node tests.
- Task 82 is merged locally. fordev has the three runtime files from `8220784` and
  the updated guide, verified over FTPS. Originals are in `.local/fordev-before-task82/`.
  A two-chunk replace, undo and session cleanup passed on fordev. PHP 7.4.33 passed
  5729 PHP checks and 43 Node tests, with the race fixtures offline.
- Task 81 is merged locally. fordev has the five runtime files from `0fd4e44` and the
  updated guide, verified by hash. Originals are in `.local/fordev-before-task81/`.
  Both transports returned matching resource history details. Restricted records were
  exercised offline. PHP 7.4.33 passed 5721 PHP checks and 43 Node tests.
- Task 80 is merged locally. On fordev, 23 component files from `bd818d3` were deployed
  and verified by hash. Originals are in `.local/fordev-before-task80/`. Both transports
  returned matching prompts. Fresh install, update from alpha3 and uninstall passed on
  disposable MODX 2.8.8. PHP 7.4.33 passed 5700 PHP checks and 43 Node tests.
- Task 79 is merged locally. fordev has the kernel and both setting lexicons from
  `674f8cf`, verified over FTPS. Originals are in `.local/fordev-before-task79/`.
  Protocol 2 and direct MCP HTTP answered with the existing service account. Account
  state was verified offline with synthetic users. PHP 7.4.33 passed 6439 PHP checks
  and 43 Node tests.
- Task 78 is merged locally. fordev has the three runtime files from `ab9de82` and the
  updated guide, all verified over FTPS. Originals are in `.local/fordev-before-task78/`.
  Both deletion previews refused a nested draft and succeeded after discard. Session
  undo removed every temporary resource. PHP 7.4.33 passed 6433 PHP checks and 43 Node tests.
- Task 77 is merged locally. fordev has the four runtime files from `45293e0`, verified
  over FTPS. Originals are in `.local/fordev-before-task77/`. Read-only checks confirmed
  that the user kind and undo tool are available on fordev. PHP 7.4.33 passed 6414 PHP
  checks and 43 Node tests. Account protection was checked with synthetic users.
- Tasks 73–75 are merged locally. fordev has the five runtime files from `2d15910` and
  another 20 from `a19ff91`, with originals in `.local/fordev-before-2d15910/` and
  `.local/fordev-before-a19ff91/`. Two-object replace and undo, projected resource lists,
  draft markers, stale-revision details and fixture cleanup passed on fordev. Native
  MODX 2.8.8 covered the cache refreshes and MariaDB projections. Chrome verified the
  draft link hints. The combined suite passed 6352 PHP checks and 43 Node tests on PHP
  7.4.33 with a longer subprocess timeout in the disposable copy. Installer defaults
  changed in source and take effect in a newly built transport package.
- Task 72 is merged locally. fordev has `QueryDbAction.php` from `9126dbe` with its
  original in `.local/fordev-before-9126dbe/`. Native MariaDB verified the effective
  timeout and fractional restoration. The fordev SQL setting still refuses requests.
  PHP 7.4.33 passed 6339 PHP checks and 43 Node tests.
- Task 71 is merged locally. fordev has two files from `6451b58`, with originals in
  `.local/fordev-before-6451b58/`. Both routes refused an ID without its kind and accepted
  complete filters. PHP 7.4.33 passed 6330 PHP checks and 43 Node tests.
- Task 70 was merged locally on 2026-11-26. fordev has `RenderGate.php` from `5c92b04`,
  with its original in `.local/fordev-before-5c92b04/`. The regular preview and cleanup
  passed there. Native MODX 2.8.8 verified the exact secondary-context link and one-time
  key. PHP 7.4.33 passed 6328 PHP checks and 43 Node tests.
- Task 69 was merged locally on 2026-11-26. fordev has seven files from `3be3d1e`, with
  originals in `.local/fordev-before-3be3d1e/`. Native MODX 2.8.8 confirmed manager trash,
  replacement, and restoration of both draft and original. The fordev draft flow and
  cleanup passed. PHP 7.4.33 passed 6325 PHP checks and 43 Node tests.
- Task 68 is merged locally. fordev has the five files from `44e3080`, with originals in
  `.local/fordev-before-44e3080/`. fordev confirmed accurate usage and delete previews and
  fixture cleanup. Native MODX also confirmed settings with a string key. PHP 7.4.33 passed
  6288 PHP checks and 43 Node tests.
- Task 67 is merged locally. fordev has `DraftStore.php` from `949c9c0`, with its original
  in `.local/fordev-before-949c9c0/`. Draft discard, link restoration and fixture cleanup
  passed there. Native MODX and MariaDB verified retention across 502 archive links.
  PHP 7.4.33 passed 6279 PHP checks and 43 Node tests.
- Task 66 is merged locally. fordev has the three files from `68fb728`, with originals in
  `.local/fordev-before-68fb728/`. Verified that TV help, field descriptions and input hints
  agree with the API. PHP 7.4.33 passed 6276 PHP checks and 43 Node tests.
- Task 65 is merged locally. fordev serves the `graph.js` asset from `0765546` with the
  expected hash. Its original is in `.local/fordev-before-0765546/`. Chrome verified
  sidebar navigation and distinct same-name missing nodes with a local graph fixture.
  PHP 7.4.33 passed 6274 PHP checks and 43 Node tests.
- Task 64 is merged locally. fordev has the two files from `93d9a5b`, with originals in
  `.local/fordev-before-93d9a5b/`. Native MODX 2.8.8 verified the full administrator and
  reduced draft-only responses. fordev confirmed the administrator response and guide.
  PHP 7.4.33 passed 6274 PHP checks and 43 Node tests.
- Task 63 is merged locally. fordev has the eleven files from `8f159ef`, with originals in
  `.local/fordev-before-8f159ef/`. Preview, confirmation and fixture cleanup passed there.
  Native MODX 2.8.8 confirmed isolated external-change recording and byte-preserving undo.
  PHP 7.4.33 passed 6264 PHP checks and 43 Node tests.
- Task 62 is merged locally. fordev has the two files from `49f4fce`, with originals in
  `.local/fordev-before-49f4fce/`. The MCP preview, replacement, undo and fixture cleanup
  passed. Native MODX 2.8.8 verified static file exclusion and byte-preserving undo.
  PHP 7.4.33 passed 6252 PHP checks and 43 Node tests.
- Task 61 is merged locally. fordev has `InvokeAction.php` from `e9a3556`, with a backup in
  `.local/fordev-before-e9a3556/`. The live draft creation, discard and cleanup passed.
  Native MODX 2.8.8 confirmed that creation and discard preserve a locked original and
  that discard still protects a locked draft. PHP 7.4.33 passed 6238 PHP checks and 43 Node tests.
- Task 60 is merged locally. fordev has `Rename.php` from `74728bd`, with a backup in
  `.local/fordev-before-74728bd/`. Native snippet rename changed the snippet call and
  preserved the chunk and TV options. Undo and fixture cleanup passed. PHP 7.4.33 passed
  6232 PHP checks and 43 Node tests.
- Task 59 is merged locally. fordev has four updated files from `0c7db60`, with originals
  in `.local/fordev-before-0c7db60/`. The stand refused an extra revision without object or
  journal writes, accepted the exact rename map and removed all fixtures through undo.
  PHP 7.4.33 passed 6230 PHP checks and 43 Node tests.
- Task 58 is merged locally. fordev has the three updated files from `0d5f260`, with originals
  in `.local/fordev-before-0d5f260/`. A small session was planned in full and undone on fordev.
  Disposable MODX 2.8.8 and MariaDB confirmed the 500-change limit and preserved state on
  refusal. PHP 7.4.33 passed 6222 PHP checks and 43 Node tests.
- Task 57 is merged locally. fordev has both changed files from `0904d9c`. Backups are in
  `.local/fordev-before-0904d9c/`. Native `edit_code` and `edit_file` preserved insertion order,
  rejected interior insertions and left both temporary fixtures clean after session undo.
  PHP 7.4.33 passed 6200 PHP checks and 43 Node tests. A focused PHP 8.4.26 check passed.
- Task 56 is merged locally. fordev has the runtime from `7b7ef22`. Verified eight files,
  saved their originals in `.local/fordev-before-7b7ef22/` and checked the updated guide.
  On native MODX 2.8.8, publication and scheduling were refused for a page draft. Editing,
  manager approval and undo of a normal draft passed. WSL PHP 7.4.33 passed 6176 PHP checks
  and 43 Node tests.
- Task 55 is merged locally. fordev has the runtime from `62986af` for this change. Verified
  the five files and saved their originals in `.local/fordev-before-62986af/`. The stand's
  existing query switch blocks admin calls. Offline checks with the setting enabled confirmed
  that both transports hide the tool from `develop` and refuse a direct call. Passed 6122 PHP
  checks and 43 Node tests on PHP 7.4.33.
- Tasks 50–54 are merged on GitHub. Verified the preceding fordev runtime against `d9e34c5`.
  Compared 50 changed component paths with the local deployment journal and updated it with
  the remote SHA-256 values. `modxMCP` is registered for `OnWebPageInit` on the stand and its
  stored plugin body calls `RenderGate`.
- On fordev, the authenticated `check_page` rendered an unpublished fixture. Anonymous
  requests before and after kept it private. Renaming a fixture chunk updated its exact
  references, including a native MIGX configuration, and undo restored them. Read the
  miniShop2 vendor, delivery and payment lists with identifiers and names only. All fixtures
  were removed through the dedicated session, and the saved deployment journal has no delta.
  The owner confirmed that miniShop2 vendor support remains in scope.
- Reran `npm run check` and `npm test` on `d9e34c5` with PHP 7.4.33. All 6125 PHP checks and
  43 Node tests passed, with no failures or skips.

- Task 49 was deployed to fordev from `59d9acc` and merged into `main`.
  Verified 16 files and saved backups in `.local/fordev-before-59d9acc/`. fordev confirmed
  optional absence. Native MODX 2.8.8 and Redirector 2.0.11 verified actual HTTP 301,
  neighboring route, undo and refusal of a conflicting redo. The PHP 7.4 suite passed
  5784 PHP checks and 41 Node tests.
- Task 48 was deployed to fordev from `b605d1a` and merged into local `main`.
  Verified the 12 files and saved backups in `.local/fordev-before-b605d1a/`. The fordev MCP
  API exposes both file-writing operations and the updated guide. On disposable MODX 2.8.8 and
  miniShop2 3.0.7, upload, deletion, undo and undo-of-undo preserved the correct bytes, modes,
  gallery IDs and cover. The PHP 7.4 suite passed 5753 PHP checks and 41 Node tests.
- Task 47 was deployed to fordev from `8681733` and merged into local `main`.
  Verified all 3 files and saved originals in `.local/fordev-before-8681733/`. fordev advertised
  gallery reads. Native MODX 2.8.8 and miniShop2 3.0.7 on a disposable site verified image
  pages, checksums after undo, cover preservation and product and category removal guards.
  The PHP 7.4 suite passed 5726 PHP checks and 41 Node tests.
- Task 46 was deployed to fordev from `8937458` and merged into local `main`.
  Verified the 16 deployed files and saved backups in `.local/fordev-before-8937458/`.
  Confirmed optional absence and existing tools on fordev. Native ClientConfig 2.5.0 on
  local MODX 2.8.8 covered saving and restoring global and context values, permissions and
  cache behavior. The PHP 7.4 suite passed 5685 PHP checks and 41 Node tests.
- Task 45 was deployed to fordev from `ac5b1bc` and merged into local `main`.
  Verified all 11 files, saved backups in `.local/fordev-before-ac5b1bc/`, and updated the
  deployment journal. Product staging and approval passed against native miniShop2 3.0.7 on
  fordev and the fixture objects were removed. Separate native MODX and Chrome verified undo
  and the manager price plan. The PHP 7.4 suite passed 5599 PHP checks and 41 Node tests.
- Task 44 was deployed to fordev from `5a96106` and merged into local `main`.
  Verified all 13 files and updated `.local/deploy-fordev.json`. Backups are in
  `.local/fordev-before-5a96106/`. fordev confirmed refusal over plain HTTP and the existing MCP
  workflow. A disposable MODX 2.8.8 instance confirmed issuance and anonymous redemption over TLS.
- Task 43 was deployed to fordev from `3a22cf5` and merged into local `main`.
  The 14 changed files were verified, the original files were saved in
  `.local/fordev-before-3a22cf5/`, and `.local/deploy-fordev.json` was updated. The existing
  admin connection and manager approval path were checked after deployment. The draft-only
  workflow was verified on disposable MODX 2.8.8 with Chrome. PHP 7.4 checks passed with
  5511 PHP checks and 41 Node tests.
- Task 42 was deployed to fordev from `634cb85` and merged into local `main`.
  Verified all 19 deployed files and updated `.local/deploy-fordev.json`. Backups are in
  `.local/fordev-before-634cb85/`. Both attempts' staging files were removed. MIGX, VirtualPage,
  Unicode TV bindings and MCP over HTTP passed on fordev. Chrome checks used disposable MODX
  2.8.8. The PHP 7.4 suite passed 5463 PHP checks and 40 Node tests.

- Tasks 37–41 were previously deployed to fordev from `6c683cd` and merged into local `main`.
  The 24 files were verified, with the old files backed up in `.local/fordev-before-6c683cd/`
  and `.local/deploy-fordev.json` updated. Compare text line endings when using a Windows checkout.
- `npm run check` and `npm test` passed in WSL on PHP 7.4 (5459 PHP checks and 39 Node tests).
  Disposable real MODX 2.8.8 checks covered the prior static file and undo, Unicode token labels,
  credential masking and the `query_db` guard. On fordev, direct HTTP checks covered warning
  isolation, property previews and diffs, and history by string key. All test fixtures were undone.
- The `2.0.0-alpha3` transport and its SHA-256 file are in `_packages/`. On disposable MODX
  2.8.8 with PHP 7.4, upgrading from alpha2 preserved the token, journal and retained request
  response, which the new resolver indexed. Removing `1.10.0-pl` and then installing alpha3
  preserved existing site content and allowed a new admin token. On Devshop, the package list
  shows alpha3 installed. The existing MCP connection could read site info, the dependency
  graph and history.

Lessons from briefs 50–54:

- The plugin body and its events live in the database. A file-only deploy to the stand does not
  change them: after a deploy that changes `elements/plugins/recorder.php` or the plugin's events,
  update plugin `modxMCP` on the stand (its `content` and `events`) before the stand checks. A
  package install does this itself (`Recorder::syncPlugin`).
