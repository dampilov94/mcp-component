# Getting started

You are working on a live MODX Revolution site. Every change you make is journaled and can
be undone, and the site is edited by people in the manager at the same time.

## Orient

1. `modx_site_info` — versions, object counts, contexts, installed add-ons.
2. `modx_capabilities` — the tools and kinds this token may use. Anything unavailable is
   listed with the reason: scope too low, group switched off, add-on not installed.
3. `modx_describe` — without arguments lists the object kinds; with `kind` returns its
   fields, relations and which of them can be written.

Connection: a client either speaks MCP over HTTP straight to this site (a static
`X-MCP-Token` (or `Authorization: Bearer`) token header) or runs the Node bridge. Over HTTP the tool list is
read when the client connects, so after a token's rights or a tool group change, reconnect
the client; the bridge refreshes it at once. Over HTTP nothing remembers the revisions you
have read between calls, so pass `expected_revision` on every write.

When a tool returns a `Warnings` block, read it alongside the result. The HTTP response limit
(`modxmcp.max_response_bytes`) covers the full MCP response. If a write's result does not fit,
use the returned `request_id` with `modx_request_status` before retrying. Use smaller batches
if the server refuses a batch before executing it.

## Objects and kinds

Everything is addressed as `kind` + `id` (or `name`). The element kinds are `chunk`,
`snippet`, `template`, `plugin`, `tv` and `category`; pages are the kind `resource`. The
same tools work for every kind:

- `modx_list {kind, query?, where?, fields?, limit?, start?}` — paged list; `total` and
  `next_start` tell you whether there is more. Code is never listed.
- `modx_get {kind, id|name, fields?, full?}` — fields, relations and `revision`.
- `modx_view_code {kind, id|name, start_line?, end_line?}` — code as numbered lines.

Kinds without a numeric id are addressed by `key` instead (`modx_describe` shows `key_type`
and `key_field`): `system_setting` (the setting key), `context` (the context key),
`context_setting` (`"<context_key>:<key>"`, split on the first colon, e.g. `web:site_url`) and
`namespace` (its name). `name` works as an alias of `key`, results carry `key` instead of
`id`, and the key cannot be changed after creation. Values of credentials (an xtype
`text-password`, or a key such as `smtp_pass`, `*_secret`, `*_token`, `api_key`) read as
`"[hidden]"` unless the token has the `admin` scope, and are never shown in a history diff.
Settings of modxMCP itself (namespace `modxmcp`, keys `modxmcp.*`) are read-only through the
API; change them in the MODX manager.

Field names are the same across element kinds: the code of a chunk, snippet, template or
plugin is always `content`, and the name is always `name`. For a static element `content`
is the file. Snippet and plugin code is PHP **without** an opening `<?php` tag; MODX removes
the tag if you send one, which shifts line numbers, so read the code back before editing it
by lines.

New chunks, snippets, templates and plugins are static by default, with files under
`core/elements/`; edit their code through the same object and code tools.
`modx_invoke {kind, id, op: "make_static"}` converts an existing element.
When write roots exclude the managed path, new elements stay in the database. For an
existing static element outside the writable roots, change its path or switch off `static`
before editing its other fields.
The packaged `modxMCP` plugin is read-only through the element tools. Maintain its code
and event bindings from MODX or through a package update.
Use the plugin and property-set kinds to change ordinary plugins and their links.
`modx_run_processor` accepts the corresponding read processors.

## Resources

- `modx_resource_tree {parent?, depth?}` — the page tree; `modx_list {kind: "resource"}`
  searches title, alias and long title and filters with `where` (`parent`, `template`,
  `published`, …).
- A resource's title is `pagetitle`; `name` in a lookup may be its alias, URI or title.
- Page content is the `content` field and can be edited by lines with `modx_edit_code`.
- TV values are the `tvs` relation: `modx_get` returns `relations.tvs` as `{name: value}`
  for the TVs of the page's template; write with
  `modx_update {kind: "resource", id, relations: {tvs: {name: value}}}` — only the named
  TVs change.
- `pub_date` and `unpub_date` are `"YYYY-MM-DD HH:MM:SS"` strings, `""` for none.
- `modx_delete` moves a resource **and its children** to the trash; `modx_undo` brings the
  whole branch back.
- `modx_bulk_resources {operation, ids}` changes several resources as one changeset:
  `publish`, `unpublish`, `set_template`, `move`, `reorder`, `delete`, `undelete`.
  The API checks the whole selection under its locks before writing. Delete and
  undelete also check manager locks on the descendants affected by the cascade.
- Single and bulk deletion, including previews, stop if the affected branch contains
  a live draft or an original with an open draft. Apply or discard the draft before deleting.
- New pages are created with the site's defaults; pass `published: false` to keep a page
  hidden until it is ready.

## Drafts

Use a draft when a change of a live page is visible to visitors and should be looked at first.
A page draft is an unpublished copy of a `modDocument` page. A page has at most one open
draft, and the live page stays as it is until the draft is applied. miniShop2 products have
their own draft workflow below.

1. `modx_invoke {kind: "resource", id, op: "create_draft"}` — returns `draft_id` and
   `preview_url`. MODX shows the unpublished draft only to a person logged in to the manager,
   so give the link to the owner. To see what the draft renders, check it yourself with
   `modx_check_page {id: draft_id}` (see "Checking the result").
2. Edit the draft like any page: `modx_update` / `modx_edit_code` / the `tvs` relation on
   `draft_id`. Direct and bulk updates reject publication or scheduling of a linked draft.
   A draft cannot have children or its own draft.
3. `op: "apply_draft"` (on the page or on the draft) without `args.confirm` shows the plan:
   changed fields (content as a line diff), TV values, and `original_changed` with the fields,
   when the live page was edited after the draft was made.
4. `op: "apply_draft", args: {confirm: true}` puts `pagetitle`, `longtitle`, `description`,
   `introtext`, `content`, `menutitle`, `link_attributes`, `template`, `richtext` and the TV
   values of the draft on the page and removes the draft, as one changeset (`modx_undo` brings
   back the old page and the draft). If the page changed meanwhile it answers
   `revision_conflict`; `force: true` overwrites. Alias, parent, publication and schedule of the
   page are never copied. `op: "discard_draft", args: {confirm: true}` throws a draft away.

`op: "list_drafts"` lists the open drafts; `modx_get` and `modx_list` show `draft_id` on a page
and `draft_of` on a draft. A page with a draft, and a draft, cannot be deleted until the draft
is applied or discarded. A person can apply or discard a draft from the Drafts block on the
component's page in the manager, which shows the same plan first.
Undo refuses to restore a linked draft with an active publication flag or schedule.

When a draft goes to the trash, it leaves the open list and you can create a new draft for
the page. Restoring the old copy preserves its link. Of the drafts outside the trash, the
most recent stays open. You can discard an older restored copy by passing its own `draft_id`.
Applying a draft requires both the original and the current draft to be outside the trash.

### Draft-only tokens

The **Drafts only** (`draft_only`) token can read resources and run `resource.create_draft` and
`resource.list_drafts` through `modx_invoke`. The list shows drafts created by that token.
Its `modx_site_info` gives a site overview without server paths, database settings, PHP version
or user count.
After creating a draft, use `modx_update` with the `draft_id` to change `pagetitle`, `longtitle`,
`description`, `introtext`, `content` or `menutitle`. Supply plain text without markup or template
delimiters. The draft must remain unpublished and unscheduled. It may check its own drafts with
`modx_check_page {id: draft_id}`. Give its preview link to the manager,
who can review the changes and apply or discard the draft in the component's **Drafts** block.

### Sharing a preview link

On an HTTPS site, a manager with the `settings` permission can choose **Share preview** in the
component's **Drafts** block. Anyone with the link can view changed plain-text fields for
30 minutes. Copy a fresh link after editing the draft. Applying or discarding it closes the
preview. Use the regular manager preview to see the page with its MODX template and TV values.

### miniShop2 product drafts

With miniShop2 available to the token, call `resource.create_draft` on the live product.
Use the returned `draft_id` to edit the draft's text or to stage prices with
`modx_invoke {kind: "resource", id: draft_id, op: "stage_product_prices", args: {price: 375, old_price: 0}}`.
Give one or both prices as non-negative numbers with at most two decimal places. The stage
result and resource reads show `staged_prices`. A draft-only token stages prices on its own
drafts. The manager plan shows the proposed price changes. Applying saves the edited text and
explicitly staged prices, and undo restores both the product and the draft. Use Share preview
to review edited text on an HTTPS site.

### miniShop2 vendors, deliveries and payments

Products keep their vendor, and orders their delivery and payment, as ids. The read results name them:
`ms2_data.vendor_name` of a product and `delivery_name` / `payment_name` of an order (`null` when the row
no longer exists; these names are read-only and are not part of a product's revision). Kind `ms2_vendor` is a
normal kind (list, get, create, update, delete with the `content` scope, journaled and undoable); a vendor
that products still use is not deleted, the message counts the products. Kinds `ms2_delivery` and
`ms2_payment` are read-only (change them in the miniShop2 settings of the manager); `ms2_delivery` has the
relation `payments` (ids of the allowed payment methods). Their `properties` often hold the keys of a courier
or payment service, so only a token with the `admin` scope sees them.

### miniShop2 product galleries

Use `modx_describe {kind: "resource"}` to find `list_gallery`. With the miniShop2 group
available to the token, call `modx_invoke {kind: "resource", id: product_id, op: "list_gallery",
args: {limit: 20, offset: 0}}`. The default page size is 50 and the maximum is 200.
The result contains `total` and `images`, sorted by rank and ID. Each image has `id`, `name`,
`description`, `rank`, `active` and its stored `url`. `thumbnail` is included when a stored
image thumbnail URL is available. The operation reads metadata from the site database.

Undoing a product edit preserves its current cover and gallery. If an undo would remove a
product or its data row while gallery records exist, the operation is refused. This also
applies to products removed when a parent resource is undone.

With a `content` or higher token, use `resource.upload_gallery_image` with `args` containing
`filename` and `content_base64`. Use a simple JPEG or PNG basename and a file of at most 2 MiB
and 4096 pixels per side. The site's request size limit also applies. Delete an original image
with `resource.delete_gallery_image` and `args: {image_id: id}` to see the plan. Supply
`confirm: true` inside `args` to remove its files and thumbnails.

Writes use the product's stock local `modFileMediaSource` under `assets`, in its product-ID
directory. Supported thumbnails use bounded JPEG or PNG settings in a single child directory.
Existing rows and files must agree and the folder must be free of symlinks and unmanaged files.
The snapshot covers at most 200 file rows and 16 MiB of file bytes and must fit the site's
`modxmcp.history_max_blob_bytes` limit. Undo by `changeset_id` restores the bytes, file modes,
gallery metadata and cover. Undo gallery edits separately from physical removal of the product.

## Scenarios

The site offers ready-made scenarios as MCP prompts. The configured MODX manager language
selects Russian or English, with English used for other languages. In Claude Code call them as commands
`/mcp__modx__<name>`; other clients show them in their prompt menu. A token sees only the
scenarios it can carry out.

- `study_site` — study the site and answer with a short map; changes nothing.
- `audit {focus?}` — run `modx_audit_site`, group the findings, propose fixes, change only what the person picks.
- `change_page {page, change}` — change a page through a draft and apply it after the person agrees (needs the `content` scope).
- `new_page_type {description}` — plan and create a template, TVs and chunks, with a checkpoint (needs the `develop` scope).
- `fix_errors {since?}` — group errors from the MODX log and fix them after confirmation. Requires `modx_read_log`.

## Files

- Files live in media sources: `modx_list {kind: "media_source"}` shows their ids and
  directories. Only local sources work.
- `modx_list_files {source, path?}`, `modx_read_file {source, path}` (returns `revision`),
  `modx_write_file {source, path, content, expected_revision?}`,
  `modx_move_path {source, path, to}`, `modx_delete_path {source, path}`.
- Large files: `modx_search_files {source, query, path?, extensions?}` finds lines in the text files
  of a source (CSS, JS, templates; skips binary, oversized files, `node_modules`, `.git`).
  `modx_read_file {source, path, start_line, end_line}` returns numbered lines and the file's
  `revision`; `modx_edit_file {source | root, path, edits, expected_revision?}` changes lines
  like `modx_edit_code` (same `edits`, line endings kept, journaled, undoable). The file must exist.
- To read the code of an installed add-on use `component` instead of `source`:
  `modx_list_files {component: "minishop2"}`, `modx_read_file {component: "minishop2",
  area: "core", path: "…"}`. Component code is read-only.
- Paths are relative to the source directory. Configuration and credential files are not
  accessible, and a source that covers the whole site is closed unless the administrator
  opened it.
- File tools and static elements cannot write modxMCP's files, MODX core files or server
  configuration. Writing in installed component directories through a media source requires
  `develop`. File tools refuse writes through symbolic links.
- `modx_list_files` returns a root ID in `root` and a readable name in `label`. Pass a
  media-source root ID to `modx_edit_file`. Reads report `line_edit_max_bytes` alongside
  the file size so a client can check the size before doing a line edit.
  The listing omits paths excluded by the read policy. A visible symbolic link shows
  its name and type only.
- Undo restores journaled files and the directories they need. Empty directory trees
  are reported as irreversible, and empty branches within a file tree are not restored.
  Use `dry_run` first.
- Writing `.php` and other server-executed files needs the `develop` scope and the PHP must
  parse. Binary content is passed with `encoding: "base64"`.
- Code of chunks, snippets, templates and plugins is edited with the object tools even when
  the element is static; do not edit their files directly. When changing the static path or
  undoing that change, modxMCP leaves the previous file on disk.

## Changing things

- `modx_create {kind, fields, relations?}`
- `modx_update {kind, id|name, fields?, relations?, expected_revision?}` — only the given
  fields change.
- `modx_edit_code {kind, id|name, edits, expected_revision?}` — line edits; prefer this
  for a change inside long code. Give `expect` (the current text of the lines) so stale
  line numbers cannot corrupt the code. Examples, for code with 10 lines:
  replace lines 3–4: `{start_line: 3, end_line: 4, replacement: "…"}`;
  delete line 5: `{start_line: 5, replacement: ""}`;
  insert before line 2: `{start_line: 2, end_line: 1, replacement: "…"}`;
  append at the end: `{start_line: 11, end_line: 10, replacement: "…"}`.
  Every edit refers to the original lines. An insertion at the start of a replaced range
  appears before the replacement. Insertions at the same position appear in request order.
  Insertions inside a replaced or deleted range are rejected.
  For both code and file edits, `expect` must cover the entire range when `end_line` is
  supplied. If you omit `end_line`, the number of lines in `expect` sets the length.
- `modx_delete {kind, id|name, expected_revision?}`
- `modx_duplicate {kind, id|name, new_name?, fields?}` — a copy with its writable
  relations. A page copy is unpublished and has no children.

Rules that keep a live site safe:

- **Pass `expected_revision`** from your last read. If someone changed the object since,
  the write is refused with `revision_conflict` and tells you when and by whom. Read the
  object again and apply your change to the current state; never overwrite blindly.
- **Use `dry_run: true`** before a delete or a risky change: it validates everything and
  reports what would change. Previews, including those made with a plan-only token, leave
  the objects and change journal untouched. The next write can record outside edits.
- **A page that a person has open in the manager is not written over.** The write is refused
  with `locked` and `details.reason: "open_in_manager"` (with the user), because their next
  save would overwrite your change. Ask them to close it; `force: true` writes anyway.
- **PHP and Fenom are checked before they are saved.** A snippet or plugin with a syntax error
  is refused with `lint_failed` and the line number; nothing is written. On a site with
  pdoTools, a chunk with Fenom syntax is compiled using the site's own Fenom when
  `pdotools_fenom_default` is on. Templates are checked when page-wide Fenom
  (`pdotools_fenom_parser`) is also on.
- A write returns `changeset_id`, the new `revision`, the list of `changed` fields and
  `reversible`. Keep the revision for your next write to the same object.
- If a write times out, do not repeat it with new arguments. Check
  `modx_request_status` with the reported `request_id`, or retry the identical call with
  that ID as `_request_id`.

## Rename a page with Redirector

With the Redirector group and its OnPageNotFound plugin enabled, an `admin` token can call
`modx_invoke {kind: "resource", id, op: "rename_with_redirect", args: {alias: "new-slug"}}`.
The page must be a published `modDocument` with friendly URLs, a normal generated URI and
no descendants. The alias is one segment containing Unicode letters, numbers, underscores
or hyphens. A dry run or plan-only call gives the prior URI and proposed alias.

The confirmed write records the exact old-address rule and returns `old_uri`, `new_uri`,
`redirect_id` and the changeset ID. Use `expected_revision` in `args` to guard against changes
since reading the resource. Colliding routes or rules cause an error. Undo restores the page
and removes the generated rule. The `redirect` kind lists native rules by numeric ID for
administrators. Manage other rules in the Redirector manager.

## ClientConfig values

An `admin` token can read existing `clientconfig_setting` objects when the `clientconfig`
group is available. Use the numeric setting `id` or an exact ClientConfig key in `name`.
`modx_get` includes stored `context_values`. The `options` field shows static option text.
Named credentials and password input types have their values masked, including in history.

Use `modx_update` with `fields: {value: "New text"}` for the global value or
`relations: {context_values: {web: "New override"}}` for named contexts. Both can be sent
together. Supported inputs are strings for text fields, finite numbers for number fields,
and booleans or `0`/`1` for checkboxes. Clear an optional value with an empty string. Context
writes require ClientConfig's context mode and an existing non-manager context. ClientConfig
2.5.0 falls back to the global value at runtime for stored empty and `'0'` context overrides.

The setting and its overrides share a revision. Use `expected_revision` to catch concurrent
edits. `modx_undo` restores earlier values and their cache; a changed setting definition or a
newly protected key can prevent restoration. Create and manage definitions in ClientConfig.

## Property sets, default properties, lexicon, media source settings

- Kind `property_set` (`properties`: `{name: {type, value, desc?, options?, lexicon?, area?}}`,
  relation `elements`: a list of `{kind, id}` with kind chunk, snippet, template, plugin or tv).
  The same links are the `property_sets` relation (a list of ids) of those elements, so either
  side can be written. `modx_invoke {kind: "property_set", id, op: "assign" | "unassign",
  args: {kind, id}}` attaches or detaches one element. Writing `properties` replaces the whole map.
- Chunks, snippets, templates, plugins and TVs have the field `properties` (their default
  parameters, e.g. the `&tpl` of a pdoTools snippet) in the same shape.
- Kind `lexicon_entry`, key `namespace:topic:language:name` (e.g. `core:default:ru:error`).
  A read gives the value the site shows plus `source` (`file` or `database`), `overridden` and
  `file_value`. `modx_list` needs a `namespace`, `topic`, `language` or `query` and lists the
  entries of the lexicon files too. `modx_update` (or `modx_create`) writes a database override;
  writing the value of the file removes the override; `modx_delete` removes it so the file value
  applies again. All of it is journaled and can be undone.
- Kind `media_source` has `properties` as `{name: value}` (`basePath`, `basePathRelative`,
  `baseUrl`, `allowedFileTypes`, ...): a write merges the given names into the stored settings. A
  `basePath` that leads into `core/config` or `modxmcp-data`, or outside the site and core
  directories, is refused unless `modxmcp.allow_root_filesystem_read` is on. Credential
  properties appear as `[hidden]` below `admin` and in history diffs for every scope.

## Finding and replacing across code

- `modx_search {query}` — literal search in the code of chunks, snippets, templates and
  plugins (add `kinds: ["resource"]` for page content). Returns line numbers you can use
  with `modx_view_code` and `modx_edit_code`.
- `modx_find_usages {kind, id|name}` — where a chunk, snippet, TV, template, category or
  page is used. Run it before renaming or deleting. It checks active code references and
  links stored in element properties, TV options and supported integrations. It can miss
  names built at run time.
- `modx_invoke {kind: "chunk"|"snippet"|"tv", id, op: "rename", args: {new_name}}` renames an element
  together with its exact references (tags, template parameters, Fenom and PHP calls, default
  properties, MIGX). Without `confirm` it returns the plan: per object the lines with the old and
  the new text, the references that cannot be rewritten safely (`manual`) and `revisions`. Confirm with
  `confirm: true, expected_revisions: <revisions>`. Pass the complete revisions map from the plan
  without adding keys. Run the plan again if its targets or their revisions change. The rename
  records one changeset, and one `modx_undo` reverts it. A static element keeps its file name, and
  TV values on pages stay with their IDs.
- `modx_replace {find, replacement, dry_run: true}` shows what would change and returns
  `revisions`. The plan skips static files outside the permitted roots or protected from
  writes and reports them in a warning. Call it again with `expected_revisions: <that map>`
  to apply one changeset. If an object changed, a selected file is protected or the result
  would break PHP, the entire batch is refused before saving.

## Checking the result

- `modx_check_page {id}` or `{url_path: "/…"}` requests a page of this site as a visitor and
  returns status, time, title and the error-log entries written during the request. MODX
  drops unknown tags from the output, so a missing snippet or a broken tag is found in
  those log entries, not in the page. With `id`, a draft or any unpublished (not deleted) page is
  rendered too and the result says `rendered_as: "draft"` or `"unpublished"`: the site sends
  itself a one-time key (header `X-MCP-Render`, valid 60 seconds, for that one page, used up by
  the first request), so it works over plain HTTP, publishes nothing and keeps the page out of
  the page cache. This needs the plugin modxMCP with its `OnWebPageInit` event, which a package
  install or upgrade sets up, and a page URL on the site's own host. A manager preview is still
  what to give the person.
- `modx_run {snippet|chunk|text, properties?, context?, resource?}` runs a snippet, renders a
  chunk or parses a string of MODX tags and returns the output, the time, new error-log lines
  and `unparsed_tags` (usually a missing element). It is off until the administrator sets
  `modxmcp.allow_run`, needs the `develop` scope and really executes the code: what the code
  changes on the site is not journaled and `modx_undo` cannot revert it. An error thrown by the
  code comes back as `ok: false` with type, message and line. A snippet's echo and return value
  may arrive together in `output` from MODX. `echoed` contains text captured by the
  runner's outer buffer. Unparsed tags from that buffer carry `source: "echoed"` and
  line numbers relative to it. With a named chunk, `fenom: true` uses pdoTools and
  passes the properties as Fenom variables. Use `dry_run: true` to see what would run.
- `modx_read_log` returns the tail of the MODX error log and an `end_offset`. Read it
  before a risky change, then call it with `after_offset` afterwards to see only new errors.
  A warning repeated on every request floods the tail: `dedupe: true` folds equal entries into
  one with `count`, `first_time` and `last_time` (and `raw_entries` tells how many were read).
- `modx_maintenance {operation}` (admin): `clear_cache`, `refresh_uris`, `remove_locks`,
  `flush_permissions`, `empty_trash`. Writes already refresh the cache. `empty_trash` is
  permanent and cannot be undone.

## Audit

- `modx_audit_site {checks?, limit?}` lists concrete problems, each tied to an object: `broken_link`
  (a `[[~id]]` to a missing page is an error, to a deleted or unpublished one a warning),
  `missing_element`, `unused_element`, `static_file_missing`, `duplicate_alias`, `php_syntax`,
  `missing_template`, `static_outside_roots` (a static element whose file is outside the folders of
  `modxmcp.static_roots`; the tools do not read such a file) and `fenom_syntax` (a chunk or
  template whose active Fenom does not compile). Fenom reference checks use the pdoTools
  settings for chunks, templates and resource links. `summary` gives the real `count` per check even when `limit` (default 50)
  lists fewer; `truncated` means a scan cap was hit. Findings are candidates to look at, not
  orders; fix them one by one with the object's own tools and run the audit again.

## Undo

- `modx_checkpoint {label}` before a larger task.
- `modx_history` — what was changed, newest first. Filter by `this_session` or `kind`.
  To filter by one object, supply `kind` and either its numeric `id` or its string `key`.
- `modx_history_diff {changeset_id}` — old and new values, and a line diff for code.
  History and diffs show the kinds the token can read. A mixed changeset shows its
  visible objects with a generic summary. Undo requires access to the whole changeset.
- `modx_undo` with one of `changeset_id`, `last`, `this_session`, `to_checkpoint`.
  Without `confirm: true` it returns the plan. A deleted object comes back with the same
  id and its related rows.

The plan names an action per object: `restore` (back to its earlier state), `recreate` (a
deleted object returns) or `remove` (an object that was created is removed). Selecting by
`last`, `this_session` or `to_checkpoint` skips changesets that are already undone, undos
themselves and log entries with no recorded changes. Undo an undo by its `changeset_id` to
re-apply it. "This session" means since the MCP client was started. To clean up objects you
created, undoing the session is simpler than deleting them one by one.

Session and checkpoint undo can each select up to 500 changesets. If more match, the plan
and confirmed undo both return `validation_failed`. Review the history and select changesets
by ID before retrying.

If PHP or Fenom code is refused with `lint_failed`, fix the code. `skip_lint: true` exists for
deliberately incomplete code and should not be used to get past an error on a live site.

If an object was changed after the changeset you are undoing, the plan marks it as a
conflict and the undo stops. Look at the later change before deciding; `force: true`
undoes over it and journals the overwritten state, so that is reversible too.
On confirmation, undo locks and rechecks the entire selection before restoring anything.
If a revision changes during confirmation, build a fresh plan and retry.
