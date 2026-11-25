# 56 — Keep linked page drafts unpublished

Branch `task/56-draft-publication` from local `main` after task 55. Read section 10 of the
spec, `ResourceKind`, `ProductDraft`, `DraftStore` and the draft actions. An open page draft
must remain unpublished and unscheduled through the dedicated MCP resource tools.

- In the common resource update guard, resolve the link once by draft ID. Keep all product
  draft rules. For a linked page draft, validate the resulting `published`, `pub_date` and
  `unpub_date` values, using stored values for omitted fields. Allow clearing these values
  on an older draft. Return a validation error that points to `apply_draft`.
- Cover dry runs and real writes, including bulk publication. A refused bulk write must
  leave all selected resources unchanged. Publication and scheduling of originals and
  ordinary resources remain supported. Preserve draft editing, preview and apply.
- In the explicit undo flow, refuse to restore a published or scheduled linked draft,
  including a deleted draft whose link is archived for a changeset selected for undo.
  Match archived links to the selected changesets so unrelated historical resource IDs
  do not become drafts. Check both preview and confirmed undo, including `force`. Keep this
  rule out of snapshot rollback, which must restore the exact pre-transaction state on failure.
- Treat the opt-in admin escape hatches as out of scope. Add focused regression assertions for
  these cases and run `npm run check` and `npm test` on PHP 7.4.

The architect will review the patch, update the guide and changelog and verify ordinary draft
editing and apply on MODX 2.8 before merging.
