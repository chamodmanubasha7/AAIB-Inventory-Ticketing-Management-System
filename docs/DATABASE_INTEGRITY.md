# Database integrity report

30 December 2026, MySQL 8.4.13. The live database was only read during the inspection. Changes were made by a migration after a backup.

## 1. Structure

| Check | Result |
|---|---|
| Tables | 55, plus the list of migrations. All InnoDB, `utf8mb4` |
| Primary keys | Every table |
| Foreign keys | 148. Every column that names another record has one, except four on purpose (below) |
| Foreign key without an index | None |
| Same index twice | None |
| Same table twice | None |
| Unique references | Employee ID, e-mail, asset number, serial number, ticket, request, allocation, return, transfer, stock transaction, stock item, purchase, maintenance job, maintenance request, work order |
| Migrations | 11, all applied. Taking back and repeating them keeps older records (`MigrationTest`) |
| Rights of the application | Only its own database and the databases for tests. In production: only its own and the one for the restore test |

Columns without a foreign key: `active_asset_id`, `active_ticket_id`, `open_maintenance_id` are calculated by MySQL from a column that has one; `audit_logs.record_id` can name a record of any
table, and the entry has to survive whatever happens to the record.

## 2. Content

Checked with SQL on the live database and on seven databases that the tests had left behind:

| Rule | Broken by |
|---|---|
| Every foreign key points to an existing record (148 keys) | 0 records |
| Stock is not negative | 0 |
| Stock equals the quantity after its last movement | 0 |
| An allocated asset has a holder, an available one has none | 0 |
| An asset has at most one holder and one open transfer | 0 |
| A closed ticket has a date; every ticket has a history | 0 |
| Completed maintenance has somebody who verified it | 0 |

The live database held 8 accounts and the reference data, but no assets, tickets or maintenance yet.

## 3. Several people at the same moment

Eight signed-in sessions sent the same request at once:

| Action | Succeeded | Correct |
|---|---|---|
| Create a ticket (8 different ones) | 8, eight different numbers | yes |
| Issue the same asset | 1 | yes |
| Return, inspect the same allocation | 1 each | yes |
| Issue 3 from a stock of 10 | 3, one piece left | yes |
| **Request a transfer of the same asset** | **8** | **no, corrected: now 1** |
| Transfer the same stock item | 1 after the correction | yes |
| Review, approve, dispatch, receive the same transfer | 1 each | yes |
| Request the same equipment; assign the same ticket | 1 each | yes |
| Report the same problem; approve the request | 1 each | yes |

**Cause.** A transaction in MySQL normally keeps seeing the state of its first query (*repeatable read*). The program waited correctly for the lock on the asset, but its next
question, "is there an open transfer?", was answered from the state before the wait. Rules backed by a unique key or by the locked row itself were not affected.

**Correction.** All transactions of the services use *read committed*. The live database had no transfers, so no data had to be repaired.

## 4. Transactions

- A change of several tables is one transaction in the service; an error takes everything back.
- Stock changes lock the row of item and branch first, then check, then write quantity before and after.
- `CHECK (quantity >= 0)` in the database is the last safeguard.
- Parts and issues carry a reference, and unique keys prevent counting them twice.
- History tables have no page and no code to edit or delete.

## 5. Change of the schema in phase 7

Migration `2026-12-30-000011_IntegrateBranches`:

| Change | Reason |
|---|---|
| Permission `transfers.branch` for Super Admin and Branch Manager | Workflow E |
| Index `idx_th_status` on `ticket_history` (`event`, `to_status`, `ticket_id`, `created_at`) | Ticket reports |

No table and no record was removed. The migration can be taken back.

ER diagrams: [DATABASE.md](DATABASE.md) by area, [DATA_DICTIONARY.md](DATA_DICTIONARY.md#complete-er-diagram) complete, with every column.

## 6. Kept only by the application

One open transfer for each asset, location belonging to the branch, and a few similar rules are checked by the program, not by MySQL. **Never change records with phpMyAdmin or SQL.**
