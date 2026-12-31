# Task 2 — catalog lifecycle

Apply after Task 1. Additive taxonomy tables, nullable legacy lifecycle fields, normalized slugs,
category parent graph validation (max nine levels, <5001 rows per mutation), bounded descendant
filter, unique pivot, archive instead of hard delete. Staff list/status APIs require edit_products
and verified session; public list/detail never returns draft/archive. Existing NULL status is
a temporary legacy visibility exception, not a historical publication claim. New API products
start draft; admin SPA staff list/publish/archive is updated. Taxonomy CRUD is API-only.
Existing product price and order IDs are unchanged. Archive taxonomy only when no children/products
reference it. Physical deletion and legacy status cutover are deferred; do not roll back after
catalog writes unless restoring a tested backup. Review and explicitly transition legacy items.
Run migration and Phase2CatalogTest on isolated SQLite and MySQL.
