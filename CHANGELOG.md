# Changelog

## 2.0.0 (unreleased)

Full rework; not compatible with 1.x clients or tool names. Specification: `docs/spec-2.0.md`.
Work is staged; until a stage lands, the 1.x operations it covers are not available over the API.

Stage 1 — core:

- New PHP core in `core/components/modxmcp/src/` (namespace `ModxMCP\`, autoloaded): one class per
  action, each declaring its schema, effect, scope and group.
- Protocol 2: `{"v":2,"action","args","request_id","session_id"}` in, `{"ok","result","meta"}` or
  `{"ok":false,"error":{"code","message"}}` out, with a fixed list of error codes. Server-side
  argument validation against the advertised schema. Legacy top-level fields are gone.
- The site serves a tool manifest per token; the Node client is a thin bridge with no tool
  definitions (`client/contracts.js` removed). A manifest hash on every response refreshes the
  client's tool list when rights, groups or integrations change. The built-in guide is also
  offered as MCP resources.
- API tokens replace the single `modxmcp.api_token` setting: several tokens with scopes
  (`read`, `content`, `develop`, `admin`), plan-only flag, expiry and revocation, stored as
  SHA-256 hashes and shown once. Managed in Components > modxMCP; the `regenerate_token` action is
  removed. On upgrade the 1.x token is imported as an admin token and the setting is deleted.
- Tools in this stage: `modx_capabilities`, `modx_site_info`, `modx_describe`, `modx_help`,
  `modx_request_status`. Kind declarations for chunk, snippet, template, plugin, tv, category.
- Carried over unchanged in behaviour: request-ID replay protection, HTTPS/proxy and IP checks,
  payload/response limits, output buffering.
Stage 2 — writes and the change journal (element kinds):

- Object tools driven by kind declarations: `modx_list`, `modx_get`, `modx_create`,
  `modx_update`, `modx_delete`; code tools `modx_view_code` and `modx_edit_code`. Code is the
  `content` field for every kind; for a static element it is the file.
- One write contract: a revision is the SHA-256 of an object's canonical state (columns,
  related rows, static file content); writes accept `expected_revision` and `dry_run`, and
  return `changeset_id`, `revision`, `changed` and `reversible`. Plan-only tokens always dry-run.
- Change journal independent of VersionX: tables `modxmcp_changesets`, `modxmcp_changes`,
  `modxmcp_checkpoints`; snapshots in a content-addressed store under `core/modxmcp-data/history`.
  `modx_history`, `modx_history_diff`, `modx_checkpoint`, `modx_undo` (one changeset, last N,
  this session, to a checkpoint). Undo restores deleted objects with their ids and related
  rows, stops on conflicts unless forced, and is itself a changeset.
- A change made outside the journal (manager edit, FTP, SQL) is detected at the next write to
  the object and recorded as an `external` changeset.
- PHP syntax check before saving snippets and plugins (`lint_failed` with the line; nothing is
  written). Settings `modxmcp.lint_php`, `modxmcp.history_max_blob_bytes`.
- A failed write puts the touched objects back from their snapshots; per-object locks between
  concurrent MCP requests.
- The client remembers the revision of objects read or written in the session and sends it as
  `expected_revision` when the model omits it.
- Built-in guide rewritten for 2.0 (`index`, `getting_started`); 1.x topics moved to
  `docs/legacy-help/` until their stages land.
- A resource that a person has open in the manager is not written over: writes, line edits,
  replacements, bulk operations and undo are refused with `locked` (`details.reason:
  open_in_manager`, the user) unless `force: true`; dry runs report it. MODX's own processors
  leave locks behind (deleting a folder locks every child and never unlocks it); a write now
  removes the locks of the acting user that were not there before it, so the next write or the
  undo of a delete is not blocked. Elements have no such locks in MODX 2.8.

Stage 3 — resources:

- Kind `resource`, writable with the `content` scope: fields, `content` as line-editable code,
  TV values as the `tvs` relation ({name: value}, defaults shown when nothing is stored),
  publish dates as date strings. Lookup by id, alias, URI or title.
- MODX cascades are journaled with the main object: a delete moves the resource and its
  descendants to the trash in one changeset; parents whose container flag changes are included.
  `editedon` and generated URIs are not part of a revision.
- `modx_resource_tree` (bounded tree) and `modx_bulk_resources` (publish, unpublish,
  set_template, move, reorder, delete, undelete — all or nothing, one changeset).
- Resources of extended classes (e.g. msProduct) are writable with a warning: data kept outside
  the resource table is not journaled.

Stage 3 — files:

- `modx_list_files`, `modx_read_file` on local media sources and, read-only, on the code of
  installed components; `modx_write_file`, `modx_move_path`, `modx_delete_path` on media sources.
- Paths are relative, without traversal, drives or schemes, and must stay inside the root after
  symlinks are resolved. `core/config`, `core/modxmcp-data` and credential files are never
  accessible. A source that spans the site root or the core needs
  `modxmcp.allow_root_filesystem_read`. A directory tree containing symlinks is not moved or
  deleted as a whole.
- Server-executed files (`.php`, `.htaccess`, …) need the `develop` scope; PHP files must parse.
- Files are journaled like objects (kind `file`): revisions, `expected_revision`, diffs, undo of
  writes, moves and directory deletes, and detection of edits made over FTP. The journal now
  works on subjects (objects or files).
- Kind `media_source` (read; writes need `admin`; source properties are not editable yet).

After stage 3:

- `modx_duplicate`: a generic copy of one object with its writable relations, created through
  the normal create path (journaled, undoable). A resource copy is unpublished, unscheduled,
  not a container and without children; a copy of a static element is not static.

- Journal retention: changesets older than `modxmcp.history_retention_days` (30) are removed,
  and the oldest go first when referenced snapshots exceed `modxmcp.history_max_bytes` (200 MB);
  the newest changeset always stays. Unreferenced snapshots are collected after a one-hour
  grace period. Runs at most hourly after a write and can never fail the write.

- `modx_search`: literal, Unicode-aware search in the effective code of elements (and resource
  content on request) with line numbers.
- `modx_replace`: literal replace across element code in two steps — a dry run returns the
  affected objects and their revisions, the real run applies exactly those as one changeset
  after checking revisions and PHP syntax.
- `modx_find_usages`: where a chunk, snippet, TV, template, category or resource is used
  (tags, API calls, snippet properties, Fenom).
- `modx_read_log`: bounded tail of the MODX error log with a byte cursor for "only new entries".
- `modx_maintenance` (admin): clear_cache, refresh_uris, remove_locks, flush_permissions and
  empty_trash (permanent, needs confirm). Not journaled.
- Kinds `user_group`, `role`, `resource_group` in the toggleable `access` group; writes need
  `admin`. Members, resources and access rules are part of the snapshot, so a deleted group
  comes back complete.

- `modx_delete` dry run lists where the object is still used and warns.
- `modx_invoke`: operations declared by kinds. First operations: group membership
  (`add_member`, `remove_member`, `member_count`; `add_resource`, `remove_resource`), TV input
  types (`list_input_types`, `suggest_type`) and `make_static`.
- Static elements: with `modxmcp.auto_static` (on by default) new chunks, snippets, templates
  and plugins are created as files under `core/elements/`; those files are removed when the
  element is deleted or its creation undone. Snippet and plugin files carry the opening PHP
  tag as MODX writes them; the API always shows the code without it.
- `modx_check_page`: fetches one page of the site itself and reports status, time, title and
  the error-log entries written during the request.
- `modx_dependency_graph` in the 2.0 core; the manager graph page uses the same builder, and
  nothing loads the 1.x model any more.
- Help topics `tv_input_types` and `graph` rewritten for 2.0.

- Objects are identified by a kind-defined key; kinds without a numeric id are addressed with
  `key` (`modx_describe` shows `key_type` / `key_field`).
- Kinds `system_setting` (develop), `context` (admin), `context_setting` (develop, key
  `<context>:<key>`) and `namespace` (admin). The configuration in memory is current after a
  write. Credentials are hidden from non-admin tokens and in every diff, and cannot be copied
  or made visible by them. modxMCP's own settings are read-only through the API, undo included.
- `modx_list` quotes sort columns and searches literally.
- Kind `user` (admin only, reading included): profile fields, write-only password through
  MODX's own mechanism, memberships; the service user and sudo users are protected; login
  statistics are not part of a user's revision.
- Kinds `access_policy` (permissions as an object), `policy_template`, `context_access`,
  `resourcegroup_access` (admin only). The API never changes the Administrator group's
  rules, the policies they use, or the policies and templates MODX installs, and refuses to
  delete a policy that rules still use. Permissions are flushed after every write.
- Packages: kind `package` (read-only list of the workspace), kind `provider` (API key hidden),
  provider catalogue search through `modx_invoke`, `modx_install_package` and
  `modx_uninstall_package` (plan without `confirm`, error-log entries of the install returned,
  recorded in the history but never undone; modxMCP cannot replace or remove itself).
- `modx_run_processor` (admin; setting `modxmcp.allow_run_processor`) and `modx_query_db`
  (develop; new setting `modxmcp.allow_query_db`), both off by default. Processors that would
  bypass the API's safety rules are refused with the tool to use instead; destructive ones
  need `confirm`. Queries are single read-only SELECTs with a time limit; tables with password
  or token hashes and sessions are refused for every token.
- miniShop2: a product's data (`ms2_data`), option values (`ms2_options`) and extra categories
  (`ms2_categories`) are relations of the resource, journaled and undone with it; kind
  `ms2_option` with category assignment. Only present when miniShop2 is installed and enabled.
- miniShop2: kinds `ms2_link`, `ms2_product_link` (every row the link type writes is
  journaled), `ms2_order` (admin, read-only, operation `change_status` with a plan showing
  whether e-mails go out; never undone) and `ms2_order_status`.
- `modx_list` items of string-key kinds always carry their `key`.
- MIGX: kind `migx_config` (form tabs and columns as JSON, shape checked; delete marks deleted),
  MIGX TV values on pages written and read as lists with `MIGX_id`s; TV `input_properties`
  (binds a MIGX TV to its configuration); help topic `migx`.
- VirtualPage: kinds `vp_event`, `vp_handler`, `vp_route` (validated; cascades journaled; on
  VirtualPage 1.x its plugin is wired to the events routes use, journaled with the route), route
  tester `modx_invoke {kind: "vp_route", op: "resolve"}`, help topic `virtualpage`.

Stage 4 — checking the result:

- `modx_audit_site`: concrete problems tied to objects — links `[[~id]]` to missing, deleted or
  unpublished pages, calls of missing chunks and snippets, unused elements (candidates, from the
  dependency graph), missing static files, duplicate page addresses, PHP that does not parse,
  pages with a missing template. Read-only; pages in the trash are not audited.
- `modx_run` (setting `modxmcp.allow_run`, off by default; scope develop): run a snippet, render a
  chunk or parse a string of tags in a context and for a resource; returns the output after the
  page's parser passes, unparsed tags, errors of the code as results, new error-log entries.
  Context, resource and output buffers are always restored. What the code changes is not journaled.

Stage 8 — drafts and Fenom:

- Resource drafts (`modx_invoke` on `resource`: `create_draft`, `apply_draft`, `discard_draft`,
  `list_drafts`): an unpublished hidden copy next to the page, previewable by a logged-in manager
  user; applying copies the content fields and TVs to the live page and removes the draft in one
  changeset (one undo brings both back), with a plan first and a refusal when the page changed
  since the draft was made. A "Черновики" block on the panel previews, applies and discards
  without the AI. Only `modDocument` pages; one draft per page.
- Fenom (pdoTools): the graph, `modx_find_usages` and the audit read `{include}`, `{insert}`,
  `{extends}`, `| chunk`, `| snippet`, `$_modx->getChunk/parseChunk/runSnippet`, `tpl` arrays and
  `makeUrl` / `| url` links; Cyrillic element names are recognised. Chunks and templates that
  pdoTools would compile are compiled with the site's own Fenom before saving (`lint_failed` with
  the line), and the audit has a `fenom_syntax` check. No check when pdoTools or Fenom is off.
- Ready-made scenarios as MCP prompts, defined on the site and offered per token like tools:
  `study_site`, `audit`, `change_page` (through a draft), `new_page_type`, `fix_errors`. In
  Claude Code they are `/mcp__modx__<name>`. Arguments are passed to the model as quoted data;
  every scenario ends with the same safety rules.

- MCP over HTTP straight from the site, without Node: `api.php` answers JSON-RPC POSTs as a
  stateless Streamable HTTP server (handshake versions 2024-11-05 … 2025-11-25 and revision
  2026-07-28), same tokens (header `X-MCP-Token` or `Authorization: Bearer`), tools, prompts, help
  resources, journal and limits; the bridge protocol keeps working on the same URL. The Tokens
  page gives ready settings for Claude Code, Codex CLI, Gemini CLI, opencode, Cursor, VS Code,
  Cline, Zed and the Node bridge. Setting `modxmcp.allowed_origins`. Over HTTP the tool list
  refreshes on reconnect. OAuth (claude.ai / ChatGPT web) is not supported.

Changes in the `2.0.0-alpha2` transport:

- Static files are limited by `modxmcp.static_roots` (the site and core paths by default).
  Credential files and protected directories are excluded, and MODX core code cannot be written
  through a static element. The site audit reports static files outside the allowed paths.
- Removed the 1.x model and obsolete settings. The upgrade resolver cleans up the legacy files
  while preserving the 2.0 journal and request state. API operations no longer get recorded as
  manager edits through MODX save events.
- Added the `property_set` and `lexicon_entry` kinds, writable element properties and property
  set links, and editable media source properties with path checks.
- Preserve TV ranks when editing template relations, ignore comment tags in the dependency
  graph, and run both parser passes in `modx_run` text mode.

Changes in the `2.0.0-alpha3` transport (tasks 37–42):

- Protect modxMCP, MODX core and server configuration files from file-tool and static-element
  writes. Check moves, deletions and undo. Preserve the previous file when changing a static path.
- Deliver warnings through both MCP transports. Cap complete HTTP responses and keep legacy batch
  calls isolated. An oversized write response keeps its request ID for status checks.
- Decode stored properties safely and show them in history diffs, with media source credentials
  masked below `admin` on reads. Dry runs compare effective property values and history accepts
  a string key. Correct prompt access and unpublished-page preview guidance.
- Preserve full UTF-8 token labels up to 190 characters. Refuse raw queries of user attributes at
  every token scope. Document the verified uninstall-and-install path from 1.x.
- Authenticate POST requests before reading the body. Expire retained responses in bounded
  batches while keeping used request IDs reserved. Apply the `modx_query_db` row limit in SQL.
- Remember file revisions by media source and path. Limit memory use when clipping log and search
  excerpts. Apply native MODX path resolution checks to static elements.
- Use the manager language on the dependency graph. Include MIGX configuration and VirtualPage
  handler references in dependency and usage checks, and recognize Unicode TV chunk bindings.

Changes in the `2.0.0-alpha4` transport:

- Add the `draft_only` token scope. It can create unpublished page drafts and edit plain text in
  drafts it owns. A manager applies or discards the drafts through the existing workflow.
- Managers can share changed draft text via an HTTPS preview link valid for up to 30 minutes.
  The recipient can open it without signing in to MODX.
- Stage miniShop2 product descriptions and prices in drafts. Manager approval applies the
  selected product fields, and undo restores the product and the draft with its staged values.
- Add the administrator-only `clientconfig_setting` kind for reading and editing existing
  global and context values with ClientConfig's native processors and journal undo.
- Read miniShop2 galleries through `resource.list_gallery`. Restore product data in place
  during undo to preserve gallery files and the current cover. Reject undo when it would
  remove a product with gallery files, including through a parent resource.
- Upload JPEG and PNG photos and delete selected gallery images through miniShop2. Undo restores
  the original and thumbnail bytes, file modes, gallery rows and cover on supported local sources.
- Rename a published leaf page and create an exact Redirector 301 rule for its previous path
  in one changeset. Undo restores the prior alias and removes the generated rule.
- Files by lines: `modx_read_file` reads a numbered line window; `modx_edit_file` edits a text file
  by lines (expect, revision, dry-run diff, line endings kept, journaled and undoable, the same
  protected paths as `modx_write_file`); `modx_search_files` searches the text files of a media
  source or a component's code.
- `modx_read_log {dedupe: true}` folds repeated entries into one with a count and the first and
  last time.
- TVs: media sources per context (`relations.media_sources`, e.g. `{"web": 2}`) and
  `output_properties` are writable.
- Manager: "pause the API" on the main page; the changeset count of a token links to its history.
- `modx_check_page` renders a draft or an unpublished page: the site issues itself a one-time key
  (60 s, bound to the page, hashed on disk) sent in `X-MCP-Render`; the component's plugin serves
  that page once on `OnWebPageInit`, uncached and `noindex`. Anyone else still gets 404.
- miniShop2: kind `ms2_vendor` (journaled, delete refused while products use it), read-only kinds
  `ms2_delivery` and `ms2_payment` (their `properties` shown to admin tokens only); products and
  orders show `vendor_name`, `delivery_name`, `payment_name`.
- `rename` of a chunk, snippet or TV rewrites its references (tags, Fenom, PHP calls, template
  parameters, `@CHUNK`, default properties, MIGX fields, TV placeholders in linked elements) in one
  changeset, after a plan; references that cannot be rewritten safely are listed for manual work.

- Require an `admin` token for read-only SQL via `modx_query_db`, in addition to the site setting.
- Keep linked page drafts unpublished and unscheduled in resource updates, bulk operations
  and explicit undo. Use `apply_draft` to transfer approved edits to the original page.
- Preserve insertions at the start of a replaced range in `modx_edit_code` and `modx_edit_file`,
  keep same-position insertions in request order, and reject insertions inside a replaced range.
- Reject session and checkpoint undo when more than 500 changesets match. The MCP tool and
  manager report the limit before making changes.
- Require the exact planned revision keys when confirming `rename` and reject extra keys
  before locking objects or touching the journal.
- Preserve chunk references in TV input options when renaming a snippet with the same name.
- Allow creating and discarding drafts while the original page is open in the manager.
  Keep manager locks on the draft for discard and on both resources for apply.
- Skip protected static files in `modx_replace` plans and check write policy before applying
  any replacement in the batch.
- Keep `dry_run` and `plan_only` out of the change journal, including when an object or file
  was edited outside MCP. Actual writes still record external changes.
- Omit server paths, database settings, PHP version and user count from `modx_site_info`
  for draft-only tokens.
- Open and center the corresponding graph node when a broken link is selected in the manager.
- Align TV help and input-type hints with the supported API fields and media-source relation.
- Preserve archived draft links for every retained changeset, including journals with more
  than 500 archived changesets.
- Improve reference detection in `modx_find_usages` and delete previews with Unicode name
  boundaries, comment handling and references in element and add-on settings.
- Hide trashed drafts from the open list, allow replacement drafts, and keep the newest
  available draft selected when an older copy is restored.
- Resolve unpublished-page previews in additional MODX contexts by checking the exact
  resource and context link.
- Reject `modx_history` requests that supply an object ID without its kind.
- Apply the ten-second SQL timeout on MariaDB, honor stricter session limits and restore
  the prior timeout after the query.
- Refresh the native MODX cache once per confirmed resource batch, replacement or rename.
  Refresh after rollback when a batch has already attempted a cache-affecting save.
- Batch draft markers, tree child counts, and related labels in lists. Use narrow projections
  for resource trees, resource and package lists, and resource audits without link checks.
- Show more security settings in the manager, label draft links, and align optional integration
  defaults for new installations. Preserve existing administrator settings on upgrades.
- Include the last recorded author and available field differences in revision conflicts.
- Protect scheduled login blocks on sudo users. Explicit undo respects the service-user
  protection and preserves sudo accounts and their login state, including with `force`.
- Refuse deletion of resource branches containing live drafts or originals with open drafts
  in single and bulk operations, including previews.
- Use the configured MODX service account without attempting to set its sudo flag.
  The account's existing permissions apply to native processors.
- Fit bounded database and processor results to the Streamable HTTP response budget,
  including JSON escaping and both text and structured output.
- Preserve Unicode in inline MIGX dependency references and file byte windows, and
  compare equivalent datetime values in update previews.
- Localize MCP prompts and their argument descriptions in English and Russian, and
  label disabled groups and the read limit in MODX settings.
- Warn in the manager when the recorder plugin is missing, disabled or missing events.
  Synchronize its event bindings once during package installation or upgrade.
- Apply token visibility to journal metadata, including mixed changesets and recorded
  order-status changes. Keep journal metadata available in manager history.
- Lock and recheck all subjects before undo restores any of them. Ask for a fresh plan
  when a subject changes during confirmation, including when `force` is set.
- Reserve the packaged modxMCP recorder plugin's name and protect its code, metadata and
  event bindings from the API's element operations and explicit undo.
- Match pdoTools' chunk and page modes when checking Fenom syntax and references.
  Ordinary templates can contain inline JavaScript when page-wide Fenom is off.
- Align static write previews, preserve protected files and retain database storage
  when the automatic static path is outside the writable roots.
- Return reusable file root IDs, report the line-edit size limit and journal
  empty-directory operations as informational records.
- Support CORS for allowed browser origins, report unparsed tags in captured output,
  and refresh bridge revisions after scoped and batch operations.
- Track VirtualPage handler body references, protect ClientConfig tables and accept
  explicit projection aliases in read-only SQL.
- Show draft share eligibility, trusted proxies and pdoTools/Fenom status in the manager.
- Refuse line edits when an explicit range and its expected text cover different numbers
  of lines.
- Validate resource batches under locks before the first write, check manager locks
  on affected descendants, and recheck generic update and delete guards under lock.
- Apply the file read policy to directory listings. Hide excluded entries and show
  only the name and type of a permitted symbolic link.
- Require POST for manager token issuance and send `Cache-Control: no-store`.
  Run the transport builder only from the CLI and exclude the database process
  list from `modx_query_db`.
- Flag partial public draft previews and linked drafts that were published or
  scheduled in MODX. Add a visual badge for draft-only tokens.
- Bound journal pruning, index changesets by token, and fetch recent manager
  counts in aggregate. Resolve resource names using IDs and report the TV scan
  limit in rename plans.
- Verify graph orphan candidates against page content and saved TV values. Allow
  explicit Fenom chunk rendering in `modx_run` and describe when empty TV options
  preserve the stored map.
- Require POST for manager writes and reuse allowed CORS preflights for ten
  minutes. Record first after-only manager events and explicit lint overrides.
  Expose bounded log growth and visible recent manager activity in the API.

Stage 7 — manager:

- History page (Components > modxMCP > История): everything recorded in the journal with source,
  author, tool and objects; filters and text search; a changeset opens under its row with old and
  new values and coloured code diffs; undo of one changeset or back to a checkpoint with a plan,
  conflicts and an explicit forced variant. An undo made here is journaled as `manager` with the
  user. `modx_history` entries carry `author` (token label, manager username or `unknown`).
- Tokens page (Components > modxMCP > Токены): tokens with scope, author, last use, expiry and
  number of changesets; create with a ready `.mcp.json` for the site, copy buttons; change label,
  plan-only, expiry and denied groups (the scope never changes: create a new token); revoke.
- The component's main page is an overview: status, version, endpoint, active tokens, recent
  changes with 24-hour counts by source, links to the pages, capability groups, integrations and
  the state of the risky settings (read-only).
- Edits made in the manager are journaled when they are saved: the plugin `modxMCP` passes the
  save/delete events of elements, categories, resources (also publishing, sorting, the trash),
  users, media sources and contexts to a recorder that reuses the write transaction, so such a
  change has an author, a diff and an undo. It stays silent during API writes and undos, never
  breaks a manager action, and can be switched off with `modxmcp.history_track_manager`. Kinds
  without save events (settings, access rules) are still detected later as `external`.

- Offline tests (`npm test`): pure PHP logic, the real kernel behind PHP's built-in server with
  stubbed MODX classes, and the Node bridge end to end. CI runs them.

## 1.10.0 (2026-10-07)

- Split the PHP model into a small facade plus 16 operation traits, preserving existing
  method signatures and private shared scope. Move log reading to a dedicated reverse reader.
- Defer component cache refresh to the end of resource/reorder/static batches, including partial
  outcomes; use native resource cache flags inside batches while retaining validation/save events.
- Replace per-template/root/context overview counts with constrained grouped queries, reuse
  template/context data and join only visible TV attachments. Bound the root overview at 500 nodes.
- Read error/audit tails backwards with returned-byte/line limits, action filtering and explicit
  truncation metadata rather than materialising entire logs. Combine integration namespace probes
  into one query and avoid duplicate fingerprint probes for get_capabilities.
- Advertise MCP effect annotations and output schemas for every tool. Return structured
  results under result alongside compatible JSON text, validate successful output, and keep
  write request IDs in output-schema errors. Processor-specific payloads remain flexible.
- Remove the repeated CODE block from get_element; read effective local static files without
  DB synchronisation, return revisions and drop redundant code aliases only when identical.
- Add get_capabilities as a diagnostic MCP tool and filter discovery by supported/available
  actions, disabled groups, missing integration code/namespaces and the run_processor gate.
  Capability fingerprints detect installation/gate changes; report availability without loading
  add-on services. Installation alone never enables an explicitly disabled group.
- Restrict the development install.transport.php helper to CLI before MODX bootstrap.
  Add CLI signature/action options, derive the default signature from build.config.php,
  report failure exit codes, preserve enabled state and stop printing the full API token.
- HTTPS enforcement accepts forwarded protocol only from explicit trusted_proxies peers.
  Add strict shared IPv4/IPv6 IP/CIDR matching for proxy trust and allowed_ips; reject malformed
  masks and ambiguous protocol chains, and stop treating port 443 alone as TLS evidence.
- Harden the Node/PHP HTTP contract: validate tool arguments, request objects and JSON/UTF-8
  envelopes; catch PHP Throwable; buffer unsolicited PHP output; bound request/response sizes;
  add configurable client timeout and MCP cancellation, refuse redirects, and report errors
  as tool failures even when HTTP status is 200. Keep server details behind debug/error IDs.
- Add optional request_id and automatic IDs for write tools. Retained responses replay without
  executing the action again; mismatched arguments, pending/unknown results and expired IDs
  cannot run again. get_request_status inspects state/results; _request_id supplies a retry ID.
  Persistent private state lives outside cache/component files, with configurable response
  retention and expired-ID tombstones. Existing clients without IDs remain supported.
- Harden `delete_media_folder`: canonical local Media Source roots, strict descendant paths,
  no traversal/absolute/stream paths, no symlinks in ancestors or the inspected tree. Add
  dry-run counts/entry previews and optional expected_revision for reviewed tree metadata.
  Use core directory removal with explicit full-folder options, verify actual completion,
  report partial failures, and preserve the successful manager event/action and MCP audit.
- `make_static` / auto-static now leave existing static elements and their Media Source,
  paths and files intact. New files use the configured core_path, portable core-path tags,
  native source=0 and names including the element ID. Reserve filenames exclusively and add
  a suffix for occupied names instead of overwriting; attach storage metadata only after the
  new file is ready, checking the element did not change. Create responses include final storage.
- `edit_element_lines` / `replace_across`: stage static-file writes with a recovery copy,
  restore the file on failed saves/transactions, catch PHP errors during save, and move MCP
  cache refresh/success audit after commit. Resolve the actual static source through MODX.
- `view_element` returns a full-content `revision`; line edits accept `expected_revision`.
  Replacement previews return `revisions`, accepted as `expected_revisions` to limit the
  apply step to reviewed IDs. Recheck under per-element/file locks and a database row lock;
  reject non-transactional element tables instead of promising a rollback they cannot perform.
- Replacement batches preflight revisions, report previously committed IDs on failure and
  refresh cache after partial saves. Static code search no longer calls `getContent()`, which
  could synchronise source files into the DB during a read/preview.
- Require the MODX `settings` permission for both modxMCP manager pages and menu entries,
  matching the existing AJAX processors. Restricted manager users cannot open the token
  dashboard or dependency graph through a direct manager URL.

## 1.9.0 (2026-08-10)

- **`dependency_graph`** — a structural map of how the site's elements wire together: which
  template pulls which chunk/snippet/TV, which snippet renders which chunk, where each TV is
  attached. Returns `nodes` + `edges` (`[from, to, kind]`) and, for free, two things a text
  search cannot give: **`missing`** (tags pointing at a chunk/snippet that does not exist —
  genuinely broken references) and **`orphans`** (elements nothing references — dead code).
  References are detected in MODX tags, chunk-valued properties — inline `&tpl=`…`, an element's
  **default properties** and **named property sets** (miniShop2 wires `msProducts` →
  `tpl.msProducts.row` there, not in any content) — `$modx->getChunk()`/`runSnippet()` in PHP,
  MIGX `inputTV`/`renderchunktpl`, `@CHUNK` bindings and the template↔TV relation. Chunks used
  by something that isn't an element (a system setting, a miniShop2 order-status e-mail, which
  references chunks by id) get a `used_by` field and are never called orphans. `focus`/`depth`/`direction` return just the neighbourhood of one
  element — precise where `find_usages` is a substring match — and `format:"summary"` is a
  cheap site health check. Token-safe by the same rule as `project_overview`: it scales with
  the element count, never with content (resources are counts, not nodes). Orphan candidates
  are cross-checked against resource content so a chunk pasted into a page isn't falsely
  listed (auto-skipped above 5000 resources; `stats.orphans_verified` says which). Read-only:
  static elements are read via `getFileContent()`, avoiding the re-save `getContent()` can
  trigger. New `graph` help topic; `getting_started`/`index` updated to route to it.
- **Visual graph on its own manager screen** — Components → modxMCP → «Граф связей» (a second
  menu item and manager action, `?a=graph&namespace=modxmcp`; the settings page links to it and
  is otherwise unchanged). Three layouts, because one undifferentiated hairball is unreadable:
  **Слои** (default — each type gets its own horizontal row, in the manager's own tree order:
  resources, then templates, TVs, chunks, snippets, plugins, with tinted bands and sticky row
  headers), **Кластеры** (each type pulled into its own cloud) and **Свободно** (pure force).
  Full-height force-directed map with arrows showing direction of use,
  nodes sized by reference count, hover-to-highlight, drag/zoom/pan, type filters with counts,
  a search box with results, clickable sidebar lists of broken references and unused elements,
  and a details card (category, degrees, `used_by`, incoming/outgoing lists, edit link).
  Filters for the two kinds of noise that drown a real site: **hide vendor elements** (nodes
  carry a `vendor` flag — their category, or their name, matches an installed add-on namespace;
  on a stock install that is ~60% of the graph) and **hide unused**. Plus a density slider,
  since the useful spacing depends on how big the site is.
  The central interaction is **isolation**: double-click a node to show only its neighbourhood,
  with 1–3 hop depth and an uses / used-by switch — that is the "what breaks if I touch this"
  view. Broken references render as hollow red nodes, orphans get a dashed halo. Repulsion uses
  a uniform grid so large sites stay interactive. No external libraries (the manager ships none
  and the transport package stays self-contained). The screen and the MCP action share ONE
  builder, so what the owner sees and what the AI reasons over cannot drift apart.

## 1.8.20 (2026-06-25)

- Fix: `edit_element_lines` and `replace_across` now fire the core save events
  (`OnBefore/On{Type}FormSave`) like a normal element update, so **VersionX (and any other
  save-event plugin) creates a version on a line/replace edit** — previously these saved the
  content directly (`$el->save()` / file write) and bypassed the events, so no version was made
  (create and full `update_element` did version, line edits didn't). They now save the full
  field set through the element update processor (content field overridden), and still write the
  static file first for static elements (so the event sees the new content). Token efficiency is
  unchanged — the model still sends only the delta; the server reconstructs and saves properly.

## 1.8.19 (2026-06-23)

- Docs/steering: `getting_started` rewritten around a numbered **recommended workflow**
  (orient → locate → look-before-change/`describe_object` → cheap edits → dry-run destructive →
  verify) so a model that's weak at MODX follows the safe, token-efficient path; `index` help
  landing refreshed to surface `project_overview`, `suggest_tv_type`, `describe_object` and the
  current topics. Helps reduce "which of ~180 tools do I use?" load.

## 1.8.18 (2026-06-23)

- MIGX guide expanded (verified against the MIGX 3.0.2 source): documents `inputTV` — reuse an
  existing TV as a MIGX field's input (for resource pickers limited by parent/template, richtext,
  media, or nested MIGX) instead of hand-writing `@SELECT` — with the required `ForMigx` naming
  convention for those helper TVs (e.g. `listNewsForMigx`). Also clarifies that inline
  `input_properties` (formtabs/columns + optional contextmenus/actionbuttons/columnbuttons/
  filters/extended) is as capable as a named config for TV-stored MIGX, so the inline-only,
  all-JSON workflow is the recommended path (named configs only for cross-TV reuse / MIGXdb).

## 1.8.17 (2026-06-23)

- `suggest_tv_type` — describe a field need (English or Russian) and get ranked candidate TV
  `field_type`s with reasons + a ready-to-edit create_element skeleton (with the extra keys that
  type needs) for the top pick. Deterministic bilingual keyword rules; helps a model unsure about
  MODX pick the right TV type. (group: tv_inputs)
- `list_tv_input_types` now also reports a `colorpicker` custom type when its namespace is
  installed, even if the OnTVInputRenderList event was swallowed (e.g. a broken plugin on it).

## 1.8.16 (2026-06-23)

- MIGX authoring guide (`migx` help doc) rewritten to lead with a complete, copy-pasteable
  INLINE MIGX TV example (a gallery: fields + columns as JSON strings in `input_properties`,
  no separate config object) so a model can build a working MIGX TV on a fresh site without an
  existing config to copy. Field/column reference + the renderChunk gotchas (server-side render,
  `renderchunktpl` key, mandatory virtual `dataIndex`) kept. Verified live: the documented
  example creates a valid `field_type:"migx"` TV end-to-end.

## 1.8.15 (2026-06-23)

- TV authoring guidance (mission: help any model pick the right input type): `list_tv_input_types`
  now returns per-core-type `use` (when to pick it) + `requires` (extra create_element keys like
  elements/media_source); the `tv_input_types` help doc rewritten into a "task → type" decision
  guide with correct examples.
- Robustness: `list_tv_input_types` no longer 500s when a third-party plugin on the manager event
  `OnTVInputRenderList` fatals headlessly (e.g. Ace's `addLexiconTopic() on null`). The event
  invocation is now guarded (Exception + Throwable) — a misbehaving plugin's custom types are
  skipped instead of crashing the action.

## 1.8.14 (2026-06-22)

- `project_overview` — orient on a whole installed site in ONE compact, token-safe call:
  template↔TV map, resource/product COUNTS (overall + by template + by context), a shallow
  resource tree (roots + child counts, capped), element categories, content types, contexts,
  integrations. Scales with structure not content (a 100k-resource site returns the same small
  payload); per-item browsing stays in list_resources / list_elements. `sections` and
  `max_tree_nodes` params; documented as the "orient first" step in getting_started.

## 1.8.13 (baseline)

Capability baseline (history before this point intentionally collapsed). The server exposes a
broad MODX management surface via the MCP client; capability groups are toggled in the CMP
(Components → modxMCP) and enforced server-side.

- **Elements** (chunk/snippet/template/resource/tv/category/plugin): list/get/create/update/
  delete, `make_static`, line-based `view_element` / `edit_element_lines`, `duplicate_element`.
- **Resources**: `list_resources`, `bulk_resources` (publish/unpublish/set_template/move/delete,
  with dry-run), `duplicate_resource`, `reorder_resources`, trash `undelete_resource` /
  `empty_recycle_bin`, `get`/`update_resource_tvs`.
- **Code navigation**: `search_code` (returns match line + line_text), `find_usages`,
  `replace_across` (site-wide, dry-run preview).
- **Media sources**: source CRUD + file/folder ops (create/update/rename/delete file,
  create/delete folder).
- **System settings**, **TV input types**, **components introspection** (read add-on source),
  **describe_object** (xPDO schema).
- **Toggleable groups**: VersionX, VirtualPage, miniShop2, MIGX, Access Control, contexts,
  property sets, package management, namespaces, lexicon.
- **Ops/diagnostics**: `list_actions`, `get_capabilities`, `help` (RAG docs), `clear_cache`,
  `read_audit_log`, `read_error_log`, `refresh_uris`, `remove_locks`, `system_info`,
  `regenerate_token`, `run_processor` (gated).
- **Endpoint**: token auth, optional IP allowlist + HTTPS enforcement, health/version GET.

Versions are kept in sync across `_build/build.config.php`, `package.json`,
`package-lock.json` and `modxMCP::VERSION` (CI-enforced).
