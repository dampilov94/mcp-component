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
- Protect ClientConfig and keep the SQL data boundary. Permit an explicit quoted
  or bare alias where its projection position unambiguously identifies it as an alias.
- Use `rel=noopener`, show draft share eligibility from the same server rules as
  issuance, and display trusted proxies plus pdoTools/Fenom status.

Run PHP 7.4 and Node checks. Existing uncommitted cleanup is outside this brief.
