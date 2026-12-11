# ZSBMS cancellation attribution

KreaFlow preserves `documents/getDocumentsHeaders` and `documents/getInstance` cancellation evidence in its company-owned synchronization row:

| Source field | Stored field | Meaning |
| --- | --- | --- |
| `empanulado` | `empanulado_zs` (nullable integer) | Source cancellation employee ID, retained even without a local account |
| `descanulado` | `descanulado_zs` (nullable text) | Source cancellation reason |
| `anulado` | Existing `anulado_zs` | Source cancellation status |

Missing or null attribution fields preserve earlier evidence. Explicit source values, including zero and an empty reason, remain distinct from unavailable fields. Existing cancelled rows receive metadata during subsequent header/detail reads. Employee resolution uses `user_extrafields.zs_employee_id` within the document's company; ambiguous matches remain unresolved. A resolved shared account records the account used, not the physical person. The salesperson, Dolibarr closing user and last modifier are never used as cancellation author. No dedicated source cancellation timestamp has been verified; `data_alteracao` is not a cancellation time.

## Upgrade and rollout

Back up the deployed runtime and database through the installation's existing private backup process. Deploy the helper and maintenance scripts first, run the schema migration, then deploy the importer and consumer runtime together. Existing installations must run the CLI migration; module reactivation is unnecessary. New installations include the same nullable columns in `sql/llx_dolizsynch.sql`.

Both CLI tools require an existing active internal administrator via `--user-id`. The schema upgrade requires a global administrator; the backfill accepts a global administrator or an administrator owned by the selected company. No administrator or permissions are created.

From the installed module directory:

```sh
php scripts/migrate_cancellation_metadata.php --user-id=ADMIN_ID
php scripts/migrate_cancellation_metadata.php --user-id=ADMIN_ID --apply
php scripts/migrate_cancellation_metadata.php --user-id=ADMIN_ID
```

The first command reports missing/present columns without writes. The apply command checks and adds each column independently, making reruns safe after partial nontransactional DDL. It does not update invoice data or reset permissions/settings. Retain the nullable columns on runtime rollback so captured evidence survives.

## Bounded metadata backfill

Use one active, synchronization-enabled company at a time, with its configured positive `ZS_API_STORE`. Prepare a writable private backup directory outside the web root. No credentials or raw source documents belong in Git, command arguments, or shared reports.

```sh
php scripts/backfill_cancellation_metadata.php --entity=ENTITY_ID --user-id=ADMIN_ID --limit=100
php scripts/backfill_cancellation_metadata.php --entity=ENTITY_ID --user-id=ADMIN_ID --limit=100 --through-id=MAX_ID --apply --backup-dir=/private/backup/path
```

Replace placeholders with verified installation values. The first run is read-only and returns `through_id`, a frozen upper row-ID bound. Keep that bound for the whole run. Continue each batch with `--after-id=NEXT_CURSOR`, using the returned `next_cursor`; the limit must be between 1 and 250. `range_complete` becomes true when fewer than the requested limit remain. A full final batch may require one additional empty batch to establish completion.

The script selects existing cancelled rows only, within the exact company and configured store. It calls the store-scoped read-only `getInstance` endpoint directly and validates document type, series, number, date, store and cancellation status. It never loads the invoice synchronization class, invokes cancellation handling, recreates invoices/payments/credit notes, or changes stock. A company advisory lock prevents overlapping backfills. Each metadata update is additionally restricted by the already-locked primary row ID, avoiding broad identity-range locks against normal synchronization. Each changed row has an exclusive private `0600` before snapshot, metadata-only transaction and full-row readback; only the two attribution columns and the table's automatic `tms` may change. The automatic `tms` is a database modification marker, not a cancellation timestamp.

The JSON report lists fetched, changed (or would-change in dry run), unchanged, unknown and failed rows, plus the continuation cursor. It omits source employee IDs and reason text. A failure stops the batch before advancing past that row. Investigate it and rerun explicitly; no automatic API retry or business cancellation replay occurs. Repeating an applied range should report unchanged rows, with absent/null fields preserving existing evidence. Private snapshots contain business evidence and must remain protected under the installation's retention policy.

After backfill, compare stored values with fresh source responses and inspect the existing Client Sales cancellation details. Unknown IDs/reasons and ambiguous local mappings must remain honest unknown states. Verify shared-account wording, output escaping, company isolation and narrow-screen layout before accepting rollout.

## Customer invoice details

The existing native customer invoice card displays **Anulado por** and **Motivo da anulação** only when the source or native invoice is cancelled. Ordinary invoices have no additional rows. The view requires native invoice read permission, an internal user and exact active-company ownership; it performs no source API requests or lifecycle writes. The display uses the resolved Dolibarr user ID and full account name. Unmatched or ambiguous mappings show an unknown account without a substitute ID; the ZSBMS employee ID remains stored as source evidence. Reasons are escaped and wrap within the existing details table.

The companion KreaReports **Anulações de faturas** report reads the same stored evidence. Deploy the KreaFlow schema/helper before that consumer; see its repository documentation for report registration and permissions.
