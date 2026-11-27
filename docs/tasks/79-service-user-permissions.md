# Use the service user's stored MODX permissions

Branch `task/79-service-user-permissions` from local `main` at `9cb27ce`.
See section 6 of the 2.0 specification and `Kernel::actAsServiceUser()`.

- Assign the active, configured MODX account without changing any of its fields.
  Native MODX 2.8.8 rejects `modUser::set('sudo', ...)` outside setup. Remove the
  attempted override outright. Keep support for active non-sudo accounts that already
  have the required MODX privileges through their access policies.
- Keep refusal for missing or inactive users, the existing tool scope checks and both
  transports' shared setup. Do not synthesize an account or require the sudo flag.
- Describe the account requirements in both setting lexicons. Add a focused offline
  regression using an active non-sudo fixture. Verify its permissions flag remains
  unchanged during and after handoff, and verify existing sudo and misconfiguration cases.
  Run the repository checks on PHP 7.4.

## Report

Based on `main` at `9cb27ce`.

- `Kernel.php` assigns the configured active user as read from MODX. The MODX 2.8.8
  source confirms its ordinary setter rejects writes to the sudo field.
- Both setting lexicons explain the account requirements and permission assignment.
- In the offline dispatch fixture, a read action sees the exact stored account for
  both sudo and non-sudo users. Account state is checked again after dispatch. A missing
  or inactive account is rejected before the action runs. The fixture uses fake MODX
  and local accounts.
- `npm run check` and `npm test` passed in WSL on PHP 7.4.33 with 6439 PHP checks and
  43 Node tests.

## Review

Native MODX 2.8.8 source confirms that `modUser::set()` refuses changes to `sudo`
outside setup. The kernel and both setting lexicons from `674f8cf` were deployed and
verified over FTPS on fordev. Protocol 2 capabilities and direct MCP HTTP `tools/list`
passed before and after deployment with the same account. The account cases in the
offline suite use synthetic users.
