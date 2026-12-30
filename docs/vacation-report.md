# Vacation calendar

## Usage

Open **Férias → Mapa de férias** on the annual vacation page, or `leaves/month_report.php`. Select a year and optionally a month. The annual summary always covers the full year. Excel exports contain the summary and selected monthly calendars. Browser printing uses landscape pages and repeated table headers. Monthly Excel sheets mark configured public holidays with an asterisk and amber shading, include the name in the date cell comment, and show a dated holiday key above the calendar. The key repeats on printed Excel pages; booked leave stays numeric and green, with an amber border when it overlaps a holiday.

Native presentation follows the installed Dolibarr 24 UI documentation (`admin/tools/ui/index.php`) and core `holiday/month_report.php`; scoped CSS reflows grids into cards below 1100px. Employee names and numbers are live module data, never copied from the reference workbook.

Access requires the enabled synchronization provider, an internal user and `dolizsynch.shift.schedule_vacations_view`, before source reads or downloads. The active company and the existing global/null leave-sharing contract remain authoritative. There is no cross-company aggregation or data import. Employees from the native company/year roster and historical users with scoped leave remain visible. Employee overrides in the interactive planner are not report filters.

The read-only projection uses `dolizsynch_leave` and configured vacation types, including inactive historical types. Calendar-day counts include covered weekends and public holidays. Overlapping marks are capped at one day per employee/date. Partial leave uses the configured working-day minutes, with hours allocated by interval intersection. The summary's elapsed figure is scheduled leave before today in Europe/Lisbon, not confirmation of actual leave taken. Entitlement uses configured user/type/year quotas, with year-zero fallback; missing quotas remain unavailable and no carryover is invented.

Planner intervals use stored operational cutoffs and half-open ends with calendar arithmetic across DST. The standalone card's date-only inclusive records are recognized when their cutoff is positive, plus equal midnight endpoints. Multi-day midnight records at cutoff zero cannot identify their writer convention; retain the planner half-open convention. Invalid records produce an explicit exclusion warning on screen and in Excel.

## Year selection and overlaps

Both period lists always offer the current and next Lisbon calendar years, the selected year and the range covered by company-visible vacations (2000–2100). An empty year stays empty. The annual screen and its PDF share the monthly list’s active-type source query and require annual access. The calendar retains historical inactive types. The lists and map use the same operational dates, with the last covered day shown inclusively and each employee’s daily total capped at one. Where bookings exceed that cap, the map lists the contributing references and their dates within the selected year. Correct the source record after verification. Never infer that the latest reference supersedes another.

Deploy the two report classes before the annual page and PDF, and deploy both monthly language files with the map endpoint, template and stylesheet. No schema or permission change is needed.

## Verification

`DOLIBARR_TEST_ROOT=/path/to/dolibarr/html php tests/run_vacation_report_tests.php` covers both DST transitions, leap day, cross-year clipping, all partial modes, hourly allocation, legacy cards, overlap, invalid rows, missing quota and access denial. PHP 8.2 lint/regressions and Dolibarr's bundled PhpSpreadsheet fixture export passed. Synthetic browser rendering passed at 1280px and 320px, with document width exactly 320px at the narrow breakpoint. Review by the Integration & ERP specialist found no remaining blockers after fixes.

## Deployment

Deploy only the nine runtime files associated with this report, preserving independent production translation additions. No migration, module reactivation, financial writes or scheduled jobs are needed. The existing provider version remains 3.6.2; this is an additive report patch. Back up replaced files and retain absent-file identities, then PHP-lint before replacement and verify every deployed SHA-256. Rollback restores the backed-up files and removes only newly introduced report files listed in the deployment manifest.

## Monthly period report

`leaves/zsvacations_monthly.php` (**Férias por mês**) shows only months with scheduled vacation, in calendar order. Each month lists only employees whose vacation overlaps it. It retains the annual period report's reference, start/end, weekday and calendar-day columns. Period dates and counts are clipped to each month. The existing operational-date projection handles DST, partial days and year boundaries. Employee totals cap overlapping dates at one day; individual source records remain separately visible. Weekdays mean Monday–Friday, including public holidays, as in the annual report.

The report matches the annual page's active vacation types and company/global/null leave-sharing rules. Historical employees with scoped leave remain included. It reads no quotas, public-holiday dictionary, financial records or planner visibility overrides. Query errors show an error instead of an empty report. When the year has no bookings, the list and PDF show one message. The year selector and Print / PDF action remain available. Narrow screens display each source row as labelled fields.

Access accepts existing `schedule_vacations_view` readers or the new `dolizsynch.vacations_monthly.read` right (1565581415). The new right grants only this report. External users and disabled providers are denied before SQL. New installs declare the right and DeGema/HR menus in the provider descriptor. Existing installs must register this exact right, grant it to the authorized groups in the intended enabled companies, and add the two menu rows while preserving existing menu positions and rights; do not reactivate the module. Back up the affected rights/menu rows and runtime files first. Rollback restores those exact rows/files and removes newly added files/rows only.

Run `DOLIBARR_TEST_ROOT=/path/to/dolibarr/html php tests/run_vacation_monthly_tests.php` for month boundaries, cross-year clipping, both DST transitions, leap day, partial modes, overlap, source references, empty months, denial-before-SQL and scoped source queries. UI reference: the existing `leaves/zsvacations.php`, installed Dolibarr 24 UI components and core `holiday/month_report.php`.

The existing-install upgrade helper is CLI-only and defaults to a read-only plan:

```sh
php scripts/install_vacation_monthly_report.php --user-id=ADMIN_ID --groups=GROUP_ID,GROUP_ID
php scripts/install_vacation_monthly_report.php --user-id=ADMIN_ID --groups=GROUP_ID,GROUP_ID --apply --backup-dir=/private/backup-directory
```

Choose the authorized group IDs for this installation; the helper does not create memberships or grant access to disabled companies. It requires an active internal global administrator, backs up affected metadata outside the web root, uses the native group/menu APIs, applies the report-only permission in a transaction and verifies grants and menu creation. Repeating the operation should report zero changes. Preserve independent deployed descriptor settings when applying the additive descriptor patch.

Monthly report references open the native holiday editor only when both native `shift.write` and the new `vacations_monthly.write` permission (1565581516) are present. Report-only readers see plain references. The report itself has no business-data write action. Existing native scheduling/card permissions outside this report remain unchanged. The installer accepts optional `--edit-groups=GROUP_ID,GROUP_ID` for explicitly authorized report editors; these IDs must also be in `--groups`, and must already have native shift-write rights. It adds only the monthly-report editing right and its inherited monthly-report read right; it does not change native annual-edit or quota permissions. Keep director groups outside `--edit-groups`.

The monthly **Print / PDF** link opens `leaves/zsvacations_monthly_print.php` in a new tab for the selected year. The endpoint repeats the screen's read permission and scoped query; Director read-only access includes exporting. `KreaFlowMonthlyVacationPdf` renders the same projection using Dolibarr's bundled TCPDF, with company/year, only months with scheduled vacation, employee names, source periods, repeated table headers and page numbers. Navigation, filters and editing actions are excluded. PDF bytes are generated before response headers; source/render failures return an error, and responses are private/non-cacheable. No browser `window.print()` is used. Deploy the PDF endpoint and renderer together with the template and JavaScript; no permissions, schema or module reactivation change is needed.

### Report navigation and empty rows

The monthly period report uses a single year list with month dividers, a year selector and native Dolibarr actions. Its PDF omits the explanatory method paragraph. The vacation calendar and Excel workbook omit employees with no scheduled leave, and monthly grids/sheets contain only employees with positive leave in that month. Fractional leave remains visible; the annual summary retains the complete selected year even when a single month is selected.

`Mapa de férias` links to `leaves/month_report.php` under both existing leave menus and retains `shift.schedule_vacations_view`. Re-run the metadata installer in dry-run mode before applying it to an existing installation; creating menu rows does not require module reactivation. Existing monthly permissions and grants remain unchanged when already installed.

Run `DOLIBARR_TEST_ROOT=/path/to/dolibarr/html php tests/run_vacation_report_xlsx_tests.php` with the installed Dolibarr PHP extensions (including mbstring and zip) for holiday/weekend styling, fractional leave, unchanged totals, literal holiday text, month filtering and a real XLSX save/reload check.

## Saving and correcting periods

The leave card checks the visible native date against its submitted day, month and year. A mismatch requires reselection. On new cards an untouched end follows the start. The popup picker requests confirmation for periods longer than 31 calendar days. There is no new duration limit. From the monthly editor, Cancel returns to the saved card and Delete requires a separate confirmation of the saved reference and dates.

Card and planner saves lock the employee row before checking the vacation ledger, including shared rows and legacy inclusive midnight dates. Only the active company can change its own records. A single edit excludes its own ID. Adjacent periods and distinct timed slots are valid. Untimed partial leave reserves its date because no time slot distinguishes a repeated submission. Existing reports retain historical overlaps. Never delete or combine records automatically. Shift conversion and the new absence commit together.

Run the card and report tests with `DOLIBARR_TEST_ROOT` pointing to Dolibarr's document root. The **Concurrent vacation saves** CI job uses a dedicated temporary MariaDB and two PHP processes for contention, company boundaries and rollback. Deploy the new writer and language files before their callers, then the scheduler script. No schema or permission migration is required.
