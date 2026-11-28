# Finish validation before resource writes

Branch `task/87-resource-write-preflight` from local `main` at `8d66b32`. See
sections 7.2 and 8.10 and tasks 78 and 82.

- Run batch preflight for every operation before the first native save. Use the
  existing `Transaction::preflight` for confirmed batches so rejected plans have
  no restorative writes or unsolicited external journal records. Check original
  selection and resource cascades with locks, then execute in the existing order.
- Check current manager locks after MCP locks, including descendants actually
  changed by delete and undelete. Keep force warnings and report preview locks.
  Preserve native processor validation, cache handling, draft guards and the
  existing journal behavior for successful batches. Prevalidate straightforward
  structural input without duplicating native ACL or plugin logic.
- Recheck generic update and delete guards against fresh locked state for all
  kinds, including immutable fields, secrets, relation applicability and static
  policy for update. Retain no new `instanceof` allowlist for these generic checks.
  Move state-dependent checks under the lock and avoid preparing a payload twice.
- Focused synthetic tests cover a later batch rejection without processor calls,
  descendant manager locks and locked object revalidation without a revision.

## Report

Every batch computes its plan under MCP locks before the native processors run.
Delete and undelete preflight matches the branches visited by MODX 2.8.8. Previews
include affected manager locks. `force` allows the request to proceed and MODX still
enforces its own processor rules. Generic update and delete perform their policy
checks after locking the current object.

`npm run check` and `npm test` passed in WSL on PHP 7.4.33 with 5880 PHP checks and
45 Node tests across tasks 87 and 88. An isolated subprocess timeout was used.
Legacy fixtures now distinguish rejection before mutation from a native failure
after mutation and explicitly pass `force` when exercising foreign lock retention.

## Review

The task 87 and 88 runtime from `22d882c` was deployed and verified over FTPS on
fordev. Originals are in `.local/fordev-before-task87-88/`. A batch reordered two
temporary pages and undo restored their positions. Session undo removed both pages.
Lock refusal and policy revalidation used synthetic data in the offline suite.
