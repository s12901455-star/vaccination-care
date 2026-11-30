# VAXCARE — Upgrade Notes (Complete Remaining-Issues Pass)

## Technology constraints (unchanged, verified by scan)
- PHP 8.2+ with **MySQLi only**
- **PDO: NOT USED**
- **Prepared Statements: NOT USED**
- **CSRF: NOT USED**
- Bootstrap 5, Font Awesome, Chart.js, SweetAlert2
- XAMPP / Apache compatible

## Migration order (fresh install)

1. `database/database.sql`
2. `database/migration.sql` (doctors, billing, vaccine_batches)
3. `database/migration_v2_upgrade.sql` (**fully executable**, idempotent)

Do **not** run `migration_doctors.sql` or `migration_billing.sql` separately after the combined `migration.sql`.

## What migration_v2_upgrade.sql applies
- `audit_logs`, `rate_limits`, `password_resets`
- `vaccination_records.batch_id`
- UNIQUE `uniq_child_vaccine_dose` (child + vaccine + dose)
- UNIQUE `uniq_vr_appointment` (appointment_id)
- `vaccine_batches.manufacturer`, `received_date`, `status`
- `vaccine_schedules.is_active` + UNIQUE vaccine+dose
- `billing_payments.recorded_by_user_id`
- `doctors.status`
- Performance indexes
- Batch status refresh

## Major fixes in this pass
- Executable migration (no “apply manually” comments)
- DB-level duplicate vaccination protection
- Low-stock uses `vaccine_inventory.low_stock_threshold` (not hard-coded 10 alone)
- Inventory `is_available` synced from usable batch stock
- Unified appointment datetime helpers (consistent start-of-slot semantics)
- Next due date uses schedule rows + vaccine interval + optional child DOB
- Admin schedule CRUD (add/edit/activate/deactivate) with validation
- Working hours enforced at booking (`hospital_accepts_booking`)
- Atomic rate limiting with row lock + periodic cleanup
- Audit log does not silently `@`-suppress failures
- Payment records `recorded_by_user_id` + audit
- Forgot password: token table, anti-enumeration, optional SMTP, reset page
- Registration/login transactions, validation, rate limits (from prior pass)
- Vaccination completion: batch ownership/expiry/stock, stock deduct, inventory sync, future-date block

## First admin
```bash
php database/create_admin.php
```
No default admin is seeded by SQL imports.

## Remaining limitations
- SMTP must be configured via environment for automated reset emails
- No online payment gateway
- Clinical schedules must be validated by healthcare professionals
- Production HTTPS and dedicated DB credentials are deployment responsibilities
