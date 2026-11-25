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

## Report

Based on `main` at `ffdd908`.

- `ResourceKind` looks up the link once and validates the resulting publication fields with
  `Drafts`. The existing `ProductDraft` restrictions use that same link.
- `BulkResourcesAction` validates all selected resources before it calls any publish
  processor. It preserves the ordering of the other bulk operations.
- `Undo` and `UndoAction` check the planned target again under the resource lock.
  `DraftStore` matches archived links to selected changesets and handles a recorded
  deletion whose link still awaits reconciliation. Writer rollback retains its original
  snapshot restoration behavior.
- The fake MODX fixtures cover direct and bulk refusal, legacy cleanup, explicit and
  automatic undo paths, and a reused resource ID with an unrelated archive row. Native
  resource processors and the regular draft approval flow are part of the architect's
  verification.
- `npm run check` and `npm test` passed in WSL on PHP 7.4.33 with 6176 PHP checks and
  43 Node tests.

## Review

- On disposable MODX 2.8.8 and PHP 7.4, direct edits refused publication and both
  schedule fields. A mixed bulk publish left all resources as they were. Normal draft
  editing and manager approval worked, and undo restored the original text and the linked
  unpublished draft. Unsafe historical and pending-link undo cases passed offline.
- Deployed eight files from `7b7ef22` to fordev and verified their hashes. Backups are in
  `.local/fordev-before-7b7ef22/`. The stand served the updated guide and draft tools.
