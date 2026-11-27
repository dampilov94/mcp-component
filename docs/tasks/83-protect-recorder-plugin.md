# Protect the packaged recorder plugin from API changes

Branch `task/83-protect-recorder-plugin` from local `main` at `fe633a0`. See sections
7 and 8.6 of the 2.0 specification.

- Reserve the `Recorder::PLUGIN_NAME` identity case-insensitively, including create or
  rename to that name. Refuse generic updates (including relation-only updates),
  code edits, deletion, duplication and conversion to static for that plugin. Apply
  the checks to plans, and recheck the current identity on confirmed writes.
- Omit the plugin from automatic `replace` candidates and refuse it in a supplied
  revision map before any batch mutation. In rename plans, show references in its
  code or properties as manual work. Keep the shared save path as the final guard.
- Explicit undo must protect both the current and target identity of the plugin.
  Preserve normal transaction recovery. Keep the installer, recorder maintenance,
  native manager actions and API reads working.
- Cover reverse property-set changes that attach, detach or remove the plugin's link,
  including historical relation restores. Route core plugin and property-set mutations
  through the dedicated tools by refusing their mutating raw processors. Keep ordinary
  plugin writes and read-only processors available. Arbitrary PHP from installed code
  and trusted packages is outside this guard.
- Use focused isolated fixtures. Cover at least direct writes, replace previews and
  batch refusal, both sides of explicit undo, relations, and permitted ordinary plugin
  operations. Run syntax and offline tests on PHP 7.4. Never change the real recorder
  on the stand during verification.

## Report

- `PluginKind`, `Objects` and the direct write actions protect the trimmed recorder
  name case-insensitively. `StaticFiles` checks the current identity before creating a file.
- `ReplaceAction` skips protected matches in preview and refuses an explicit selection
  before any save. `Rename` includes code and stored properties in manual results.
- `PropertySetKind` and `PropertySets` validate reverse link changes in plans and writes.
  Unrelated link edits can keep an existing recorder link. `Undo` refuses saved property
  set states containing the recorder link because snapshot restore rewrites that relation
  even when the logical list is unchanged. Ordinary transaction recovery is unchanged.
- `RunProcessorAction` refuses raw plugin, property-set and element-sort writes and
  allows the MODX 2.8.8 read processors in the plugin and property-set directories.
- Direct write, preview, history and relation checks use isolated fake MODX records.
  The native processor inventory was checked against the MODX 2.8.8 distribution.
  On the stand, verify API reads and ordinary plugin writes without changing the recorder.
- `npm run check` and `npm test` passed on PHP 7.4.33 in WSL, with 5801 PHP checks and
  43 Node tests. The test runner timeout was extended only in the disposable copy.

## Review

The 14 runtime files from `8793930` and the updated guide were deployed and verified
over FTPS on fordev. The originals are in `.local/fordev-before-task83/`. The recorder
remained readable, its update preview was refused and its revision stayed the same.
A temporary disabled plugin was created, updated and removed through session undo.
Other guarded paths were exercised offline.
