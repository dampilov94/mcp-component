# Complete the remaining review corrections

Branch `task/85-audit-followups` from `main` at `f322f8b`.

## Static elements and files

- Enforce static write policy for actual and preview code edits and metadata saves.
  Keep repairs possible by changing the static path or switching off static mode.
  If the managed directory is outside allowed write roots, implicit auto-static
  falls back to database storage with a warning. Explicit `make_static` explains
  the refusal and must not create directories. Preserve managed file cleanup.
- Return a machine-readable root and separate label in file lists. Expose the
  effective line-edit byte limit in file reads so callers can plan edits.
- Report empty-directory moves/deletions as nonreversible, including the preview
  and a real informational journal entry. Explain that undo restores files and
  their parent paths, but empty directories are outside the file journal.

## Browser transport and other corrections

- Support CORS preflight on the API for configured origins, with a fixed list of
  supported headers, origin-specific response headers and `Vary`. Preserve bearer
  auth, HTTPS/IP gates and the endpoint's actual method support.
- Document `modx_run` output and echoed text separately and report unresolved MODX
  tags in both, with source information when the tag occurs in echoed text.
- Refresh or invalidate bridge revisions after bulk edits, draft application and
  rename. Preserve conditional writes and preview behavior.
- Incorporate dynamic VirtualPage handler content into graph, usages and rename.
- Protect ClientConfig and keep the SQL data boundary. Permit explicit projection
  aliases and bare column names where their position identifies them unambiguously.
- Use `rel=noopener`, show draft share eligibility from the same server rules as
  issuance, and display trusted proxies plus pdoTools/Fenom status.

Run PHP 7.4 and Node checks. Existing uncommitted cleanup is outside this brief.

## Report

- Static edits and previews use the same write checks. The default managed location
  remains `core/elements`; automatic conversion falls back to database code when the
  configured roots reject it. An explicit conversion reports the reason.
- File lists include the root ID and its label. Reads include the line-edit size limit.
  Empty-directory operations are informational. Mixed trees can recover files and
  their parent paths. Directory-only history follows the file group's visibility.
- HTTP handles POST preflight for allowed origins, and authenticated responses expose
  the session header. Bearer tokens still travel on the actual request.
- `modx_run` checks both returned and captured text. The bridge updates known batch
  revisions and forgets states invalidated by draft application and rename.
- The graph, usages and rename include references from dynamic handler bodies.
  SQL denies ClientConfig data tables while allowing clear projection aliases and
  bare columns. The manager shows proxy and Fenom status and eligible draft actions.
- `npm run check` passed on PHP 7.4.33 in WSL. `npm test` passed with 5854 PHP checks
  and 45 Node tests using a longer subprocess timeout in the disposable checkout.
  A rollout-compatibility change retained the journal constants with the same values
  and passed PHP 7.4 lint. The manager template compiled with MODX 2.8.8 Smarty.

## Review

The 41 server and manager files from `c440ab2` were deployed and verified by bytes
over FTPS on fordev. Originals are in `.local/fordev-before-task85/`. The stand
accepted a same-origin POST preflight and an authenticated request, rejected an
unlisted origin, and returned the reusable file root ID and updated guide. The
configured cross-origin, bridge, undo and write-policy scenarios were tested locally.
