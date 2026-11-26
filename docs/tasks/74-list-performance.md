# 74 — Bound resource and lookup work in list responses

Read only the columns needed by the resource and package lists and resource tree. Resolve
draft markers for a page of resources together. Count tree children in batches. Reuse
related rows for user profiles and miniShop2 order labels within each list request. Preserve
all existing output and access rules.

Resource and package queries project their declared output dependencies, including the
resource discriminator, draft properties and package version parts. Draft state is batched
from raw database rows so a missing add-on class cannot hide a draft marker. The tree keeps
its existing order, depth and count semantics. Related lookups on each list page are
preloaded and discarded after the response. Resource audit reads content only for link checks.

Native MODX 2.8.8 verified list projections, draft markers, tree child counts, package
version calculation and profile values with MariaDB.

The deployed fordev runtime from `a19ff91` returned the expected projected resource rows,
preserved both draft markers and passed session cleanup. The combined `npm run check` and
`npm test` run on PHP 7.4.33 passed 6352 PHP checks and 43 Node tests. The temporary runner
used a longer per-process timeout.
