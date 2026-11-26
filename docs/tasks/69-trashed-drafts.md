# 69 — Keep trashed drafts out of the open-draft workflow

Branch `task/69-trashed-drafts` from local `main` after task 68. Read spec section 10, task
31, `DraftStore`, `Drafts`, `ResourceKind`, `DraftPolicy` and scope-sensitive draft previews.

- Distinguish a stored link from an open draft. A draft and its original must both exist
  outside the trash to be open. Keep stored links through soft deletion, so native undelete
  and journal undo can restore the draft with the same owner and baseline. Keep the existing
  handling of physical removal and archive cleanup.
- A trashed draft must disappear from the open list and allow a replacement draft. If an old
  draft is restored alongside a newer one, keep the newest available link open, with a stable
  tie-break. Select the open link before filtering by token ownership. Only the open draft
  can be applied or used by a draft-only token to edit, check or stage prices. Allow explicit
  discard of an older restored link without changing the current draft.
- Continue recognizing stored links for publication, parent/creation and undo protection,
  including after a draft has been superseded. Never apply a trashed original or draft, even
  by direct ID or with force. Keep original/draft links and journal behavior on ordinary sites.
- Test soft delete and undo/restore, replacement and collision, owner filtering and the
  existing guard rules. Run `npm run check` and `npm test` on PHP 7.4.

The architect will verify native manager trash, restoration and journal undo on isolated MODX
and check the normal draft flow on fordev.

## Report

Based on `main` at `6c451c9`.

- `DraftStore.php` selects the newest link outside the trash by creation time and
  draft ID, then applies the owner filter. Stored links still identify a draft for
  tree provenance, audit, publication and creation guards, and undo.
- `Drafts.php` validates the selected link in the apply plan and after locking the
  original and draft for confirmation. Explicit discard still addresses a stored
  draft ID. `DraftPolicy.php`, `CheckPageAction.php` and `DraftPreview.php` use the
  open link for draft-only work and share links.
- `BulkResourcesAction.php` checks selected originals before any delete processor
  can cascade a parent deletion. Its existing per-item checks and execution order
  still apply.
- The fake MODX fixture exercises manager trash and undelete, recorded undo,
  replacement and ownership, discarded-link identity and the existing guards.
  The architect verified native MODX 2.8.8 trash, recorded undo, replacement,
  restored-copy discard and original restoration.
- `npm run check` and `npm test` passed in WSL on PHP 7.4.33 with 6325 PHP checks and
  43 Node tests.

## Review

- Native MODX 2.8.8 and MariaDB verified manager trash and undelete, undo of the recorded
  trash operation with the same link, replacement by another token, explicit discard of
  the old copy, and trash and restoration of the original.
- Deployed seven files from `3be3d1e` to fordev and verified their hashes. Originals are
  in `.local/fordev-before-3be3d1e/`. The MCP API created, discarded and restored a temporary
  draft with its link. Session undo removed both temporary resources.
