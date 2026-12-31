# Task 3 — variants, media, localization
Migrate first. Run laracom:backfill-default-variants (preview), then --apply --confirm only on a reviewed
quiescent backup/restored database. Existing SKU/price drift blocks; rerun safely after reconciliation.
No stock inferred and no historical variant/ownership guessed. Newly created/edited simple products
obtain reserved LEGACY-P{id} variant; product endpoint synchronizes default price. Custom variants are
immutable SKU/combinations, update active/price only. Unique combination and one option per attribute
enforced via composite FK and PK. Product-based quote accepts one active empty combination; legacy
NULL-status product with no variant retains Phase 1 advisory quote until cutover. New variant checkout
and stock validation are implemented in Tasks 4–5. Public detail includes variants, option IDs, media;
locale en/hi/fr is independent of USD. Staff attributes/options, variants, translations and media APIs
are available; not full React management UI. Dedicated generated media namespace, bounded raster uploads,
scoped removal, job after commit; queue worker required for cleanup. Existing product.image is unchanged.
Tests: Phase2VariantsTest and prior suite. Keep old rows, never drop variant/history after use.
