# Make draft preview omissions and unexpected publication visible

Branch `task/90-draft-preview-warnings` from `main`.

- Preserve the public preview's plain-text policy and revision-bound token. When a
  currently shareable draft also contains omitted changes in its public text fields,
  indicate that the preview is partial. Never expose omitted values. Keep older
  tokens valid for unchanged drafts where feasible.
- Keep manually published or scheduled linked drafts visible and flag them in the
  manager list and `list_drafts`. Preserve sharing and draft write guards.
- Add the missing `draft_only` badge style. Update the English and Russian text.
- Add focused offline coverage in a dedicated `tests/php/DraftPreviewWarnings.php`
  file and add its require to the main runner if needed. Run the required checks.

## Report

- The public preview endpoint returns a `partial` boolean alongside the existing
  field map. Only changed plain-text fields are returned. Both public languages
  show a notice when changed fields could not be shown. The original digest and
  token format remain in use, so grants for unchanged revisions still work.
- `DraftStore` projects publication state with its existing batched draft-list
  read. `list_drafts` and the manager list expose `published_or_scheduled` while
  retaining their existing selection and ownership. The manager shows a bilingual
  publication warning and a dedicated token badge for `draft_only`.
- The dedicated offline fixture uses fake MODX records to check legacy grants,
  omitted fields, scheduled and published drafts, and unchanged sharing and edit
  guards. Browser rendering can be verified on an isolated stand.

## Review

The standalone task snapshot passed 5896 PHP checks and 45 Node tests. Its public
preview tests use a fixture and cover the existing token digest, plain-text
policy and the absence of omitted values in the response.
