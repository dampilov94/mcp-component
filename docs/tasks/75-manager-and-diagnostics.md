# 75 — Align manager hints, installer defaults and revision diagnostics

Complete the remaining manager and documentation findings. Show security settings with
their own meanings, label draft links, and use accurate renderer and draft-scope labels.
Keep administrator settings on upgrades and include ClientConfig and Redirector in
the optional integration list. Report the last recorded author and, when a retained
snapshot belongs to this object, show which field names differ from the expected revision.

The manager shows `allow_root_filesystem_read`, `debug`, `allowed_origins` and `static_roots`.
Empty IP, origin and root settings have distinct labels. Draft links have translated
tooltips and the icon-only link has an accessible name. Fresh package defaults make
ClientConfig and Redirector opt-in like the other add-ons. The build's existing
`UPDATE_OBJECT = false` keeps administrator-edited settings during upgrades.

Native MODX 2.8.8 verified the read-only manager settings and a stale update reporting
the recorded author and the changed field. A Chrome fixture verified both Russian tooltips
and the accessible name. Package installer changes are checked in source and by syntax checks.

fordev verified author and field names in an MCP update conflict and cleaned up the fixture.
The deployment verified all changed runtime hashes and saved the originals. See task 74
for the combined offline test results.
