# Recheck the entire undo under its write locks

Branch `task/82-undo-locked-preflight` from local `main` at `fc0fbcc`. See sections
8.6 and 8.8 of the 2.0 specification.

- Confirmed undo first acquires its subject locks and captures current states for all
  planned items. Before any restoration, validate revisions, current manager locks and
  applicable transition/restorability guards. Then restore in the existing order. Keep
  the gallery resource lock dependency and Redirector rule lock.
- Compare every subject revision against the current revision observed in the plan,
  including files, absent subjects and galleries. A revision that changed between
  planning and the locked check returns `undo_conflict`, even with `force`. Preserve
  forced undo for conflicts already visible when the plan was built, including the
  saved overwrite state. Use the latest manager lock for refusal or the forced warning.
- A failure during checks must not execute any restore, including compensating restore
  of an unrelated change. Keep normal Writer recovery after mutations have begun and
  preserve existing journaling and cache behavior. Avoid changing other tools' lifecycle.
- Keep undo previews, visibility and the result shape. Test a late resource/file change,
  a lock or guard on a later subject with no prior restore events, and a successful
  retry or forced undo using the fake or temporary ordinary fixture data. Run PHP 7.4 checks.

## Report

Based on `main` at `fc0fbcc`.

- `UndoAction.php` collects locked snapshots for the entire selection and rechecks
  their current revisions, manager locks, file roots and restoration guards before
  entering the restore loop. A later revision conflict requires a fresh plan even
  with `force`. Forced confirmation of an already known conflict stays available.
- `Undo.php` shares the restoration guards and manager-lock lookup with the planner.
  The gallery batch guard also runs during confirmation.
- `Transaction.php` postpones write recovery and detection of external changes during
  the undo preflight. A failed preflight releases the locks without restoring or
  journaling any subjects. After it passes, the normal write transaction takes over.
- Offline fixtures cover late resource and file edits, a last-subject manager lock,
  absence of premature restore events or recovery, and forced undo and redo.
- `npm run check` and `npm test` passed in the isolated WSL checkout on PHP 7.4.33
  with 5729 PHP checks and 43 Node tests. The runner used a longer subprocess timeout
  in its temporary copy.

## Review

The three runtime files from `8220784` and the updated guide were deployed and verified
over FTPS on fordev. Originals are in `.local/fordev-before-task82/`. A single replace
changeset updated two temporary chunks. Undo restored both contents, and session undo
cleaned up the fixtures. Race and manager lock cases were exercised offline.
