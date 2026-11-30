# Vaccination Management System (VaxCare)

**Demonstration only: not production-ready or clinically ready.** The application handles sensitive personal and health information but lacks application-wide PDO/prepared statements and CSRF protection. It needs a security review and clinical validation before any real use.

## What is included

- Parents register, manage child profiles, request appointments, and view schedules, records, notifications and invoices.
- Administrators manage users, hospitals, vaccines, appointments and doctors, and view reports and billing. Hospitals require admin approval.
- Hospitals manage appointments, inventory, vaccination records, doctors, invoices and manually recorded payments. Payments are not processed online.
- Doctors review assigned appointments. A doctor's review does not change the appointment status; when a doctor is assigned, their current approval is required for hospital completion.
- Invoice and report printing uses the browser's print dialog; use the browser's save-to-PDF option if needed. No PDF generator is included.

Approved, active hospitals can maintain vaccine batch numbers, expiry dates and quantities in Vaccine Batches. The page flags expired batches, batches expiring within 30 days, and batch quantities of 10 or less. Vaccine batches are the stock source of truth. Completing a vaccination deducts batch quantity and re-synchronizes aggregate inventory. Expired and zero-stock batches cannot be used. For a database that already received the combined migration, back it up and apply only the final `CREATE TABLE IF NOT EXISTS vaccine_batches` statement from `database/migration.sql`; do not rerun the full migration. Check any existing table's structure before relying on it.

## Requirements

- XAMPP with Apache, MariaDB/MySQL and PHP 8 or later.
- PHP `mysqli` and `fileinfo` extensions, plus `getimagesize` support for validating child images. Enable the extensions in the Apache and CLI PHP configurations as needed, then restart Apache.
- Database privileges to create tables and alter the schema, and an application database account with the required read/write privileges. Prefer a dedicated account over the XAMPP root default.
- A terminal for the interactive administrator setup. External CSS/JavaScript libraries are loaded from CDNs and require network access.

## XAMPP installation

1. Back up any existing database **and uploads**, and verify the backup can be restored. Copy the project into XAMPP's `htdocs/vaccination_management` directory. Start Apache and MariaDB/MySQL.
2. Choose **one** database path below. Do not import the fresh-install SQL over an existing database, even though its table creation is non-destructive.
3. Configure Apache and the CLI with the environment settings below. Ensure the application and CLI point to the same database. Restart Apache after changing its configuration.
4. Protect uploads as described below. Create the first administrator with the interactive CLI tool, then open the application at `http://localhost/vaccination_management/public/login.php` (adjust the path if configured differently).
5. Sign in and use Admin Settings to change the administrator password when needed. Add only clinically validated vaccines and schedules; fresh installs contain neither sample vaccines nor schedules.

### Blank, new database

`database/database.sql` creates and selects `vaccination_management` and creates the original base tables without dropping tables or inserting seed data. It is intended only for a blank installation, not for upgrading an existing database.

1. In phpMyAdmin, confirm that `vaccination_management` does not already contain application data. Import `database/database.sql` using an account permitted to create the database, or create an empty database with that name first and import it there.
2. Select `vaccination_management` in phpMyAdmin and import `database/migration.sql` **exactly once**. This adds doctor and billing features to the base schema.
3. Record that the migration was applied, and do not import either of the older separate migration files.

For a different database name, change the `CREATE DATABASE` and `USE` identifiers in a separate installation copy of `database/database.sql` before importing; select that same database for the migration and set `VAXCARE_DB_NAME` accordingly. Do not make this change against an existing database.

### Existing database

1. Take a full database and uploads backup and test restoration. Stop application writes during the upgrade.
2. Confirm the database has the original, unmodified base schema from the earlier `database.sql` and has **not** had `migration_doctors.sql`, `migration_billing.sql`, or the combined migration applied. Check the `users` role, `appointments` columns, and doctor and billing tables. A partial, customized or previously migrated database requires a database professional to compare and reconcile the schema; do not blindly import the combined migration.
3. Select the existing database in phpMyAdmin and import `database/migration.sql` **exactly once**. Record the successful application; do not also run the original separate migration scripts. Existing records and schedules are not deleted by the migration.
4. Check the import result and application access before resuming writes. MariaDB/MySQL schema changes can commit individually: if import fails or stops partway, do not simply rerun it. Stop, investigate the partially applied schema and restore the verified backup or have a database professional reconcile it.
5. Review existing admin accounts. The migration intentionally does not modify or delete them, so previously installed default credentials remain usable unless an administrator securely changes or disables the affected account.

The migration requires the base tables and their original relationships. It is not an idempotent migration or a general upgrade for arbitrary customized schemas. The billing table creation uses `IF NOT EXISTS`, which does not validate the structure of a pre-existing table.

## Configuration

`config/db.php` reads environment variables; set them in Apache's environment and separately in the terminal running the CLI tool. Apache `SetEnv` requires `mod_env`; restart Apache after configuration changes. Keep database secrets out of the project files and source control.

| Variable | Default | Purpose |
| --- | --- | --- |
| `VAXCARE_DB_HOST` | `localhost` | Database host |
| `VAXCARE_DB_PORT` | `3306` | Database port |
| `VAXCARE_DB_SOCKET` | none | Optional MySQL socket path |
| `VAXCARE_DB_USER` | `root` | Database account |
| `VAXCARE_DB_PASS` | empty | Database password |
| `VAXCARE_DB_NAME` | `vaccination_management` | Database name |
| `VAXCARE_BASE_URL` | `/vaccination_management` | URL path under the web root; no trailing slash |

The default root account and empty password are XAMPP development defaults, not recommended credentials. Application dates use `Asia/Karachi`; the base SQL session sets `+05:00`.

### Create an administrator

From the project directory, in a terminal with the same database environment, run:

```text
php database/create_admin.php
```

Use XAMPP's PHP executable or XAMPP Shell if `php` is not on your path. Enter an unused email and a new 12–72-byte password twice. The tool stores a `password_hash` hash, rejects duplicate emails and does not delete or reset users. It only runs interactively from the CLI. On terminals that support `stty`, password input is hidden; otherwise, including typical Windows terminals, the tool warns that input is visible. Run it privately. There is no supplied admin account or password.

## Protect uploads

Give the Apache/PHP process write access to `uploads/children/` and keep `uploads/children/.htaccess` in place. In Apache, enable `.htaccess` authorization overrides (`AllowOverride AuthConfig` or an equivalent applicable configuration) and the authorization modules. For additional protection deny direct web access to the entire uploads directory in the Apache site configuration, for example on Windows:

```apache
<Directory "C:/xampp/htdocs/vaccination_management/uploads">
    Require all denied
</Directory>
```

Adjust the path for your installation and restart Apache. Verify that a direct request to a known file under `uploads/children/` returns HTTP 403, while an authorized parent can view their own image through the application. Do not rely on `.htaccess` with servers that ignore it; configure an equivalent server-level deny rule. Protect backups and filesystem access as well.

## Clinical and security limitations

- Fresh installs have no preloaded schedule. The old example used fractional months in integer fields and was not clinically verified. Existing schedule data is preserved, not endorsed: have a qualified clinician validate it against current local guidance. The schema stores recommended ages in whole months and cannot precisely represent fractional-month schedules. The admin vaccine form manages vaccine details but does not provide a schedule-entry editor.
- Application queries use MySQLi string construction and escaping rather than PDO or prepared statements. CSRF protection is missing.
- Password recovery is a contact-the-administrator message, not an automated reset flow.
- Notifications shown by the application are database notifications, not a substitute for a clinical reminder service. Validate all records, appointment decisions and vaccination timing independently.
