# Testing report

## Scope and status

The checks below use isolated, synthetic fixtures; they do not establish production or clinical readiness. No real-data deployment or Oracle MySQL server was tested. MariaDB was a separate, temporary local instance, not the user's database.

## Checks

| Check | Result and scope |
| --- | --- |
| PHP syntax | Current check: all 54 PHP files passed PHP 8.2 `-l`; zero failures. Syntax only. |
| JavaScript syntax | Current check: `assets/js/app.js` passed `node --check`. Syntax only. |
| Typecheck | No project-specific typecheck command was configured or supplied. |
| Main integration | Final isolated fresh MariaDB and PHP built-in server HTTP suite: **64 passed, 0 failed**. The latest combined migration and schema were applied once; synthetic users and vaccines were supplied. |
| Billing guards | Final isolated MariaDB/PHP targeted harness: **17 passed**. It invokes PHP through a CLI request harness, not HTTP. |
| Doctor review | Earlier isolated MariaDB/PHP targeted integration: **21 passed**. The available harness invokes PHP through CLI, not HTTP. |
| Slips and batches | Final isolated synthetic MariaDB module checks passed. The slip harness uses real local HTTP; the batch harness invokes PHP through CLI. |
| Layout | Homepage rendered at desktop 1440 px and mobile 390 px with project assets inlined in a browser preview; this was not a deployed-site test. |

No uploaded-image test is claimed. The homepage preview used inlined assets, so navigation and authenticated dashboards were not visually tested. The main HTTP suite used a single-worker server; it does not establish concurrency safety. Temporary harnesses and runtimes are not included in the archive.

## Exact commands run for the current syntax checks

From the project directory:

```sh
LD_LIBRARY_PATH="/tmp/bcode/php-runtime/usr/lib/aarch64-linux-gnu:/tmp/bcode/php-runtime/lib/aarch64-linux-gnu" python3 -c 'import pathlib,subprocess,sys; files=sorted(pathlib.Path(".").rglob("*.php")); results=[(str(p),subprocess.run(["/tmp/bcode/php-runtime/usr/bin/php8.2","-n","-l",str(p)],capture_output=True,text=True)) for p in files]; failures=[(p,r.stdout,r.stderr) for p,r in results if r.returncode]; print("PHP files checked:",len(files)); print("Failures:",len(failures)); [print(*f) for f in failures]; sys.exit(bool(failures))'
node --check assets/js/app.js
```

The final integration and billing checks were run using the following temporary harnesses. The other entries identify earlier targeted test harnesses. They depend on isolated runtimes and Python dependencies under `/tmp/bcode` and may disappear. The doctor harness drops databases inside its isolated server; never point it at a real database.

```sh
python3 /tmp/bcode/vax-integration-Bf93ll/integration.py
python3 /tmp/bcode/test_billing_guards.py
python3 /tmp/bcode/doctor-apt/integration_test.py
python3 /tmp/bcode/test_vaccination_slip.py
python3 /tmp/bcode/test_batch_module.py
```

## Preconditions and limitations

- Protected routes recheck an active user's role; hospitals must also be approved. An assigned doctor must be active and belong to the hospital; completion requires the current assignment's latest approval. Reassignment requires a new review. An unassigned appointment does not require doctor review; a partial assignment must be resolved.
- Back up and verify restoration of the database and uploads; stop writes. Use the combined migration exactly once only on the original, unmodified base schema with no prior doctor or billing migration. Do not import it blindly on customized, previously migrated or partially migrated databases. Schema changes may commit individually: **stop on partial failure; do not simply rerun**; restore or have a database professional reconcile it. For an already combined-migrated database, see README for the separate batch-table instruction.
- Fresh installs are seedless: an administrator and clinically validated vaccines and schedules must be supplied. Legacy schedule data is preserved but unverified, whole-month fields cannot represent fractional months, and there is no schedule-entry editor.
- No production security assurance: application-wide prepared statements and CSRF protection are absent. Security and clinical review are required before real use. Upload access controls need deployment-specific verification.
- Batch quantities are independent of aggregate inventory and are not automatically deducted on completion. Working hours are not enforced for unconfigured slots. Admin account management is limited; recovery is not automated.
- Payments are manually recorded, not processed online. PDF output relies on the browser's print/save-to-PDF function; no PDF generator is included.
