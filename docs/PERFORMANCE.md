# Performance report

30 December 2026, measured on the development computer with Docker Desktop. A Linux server is usually faster, because files are not read from Windows.

## Data used

20,000 assets, 50,000 tickets with history, 10,000 maintenance jobs, 100,000 stock movements, 200,000 audit entries, 100,000 notifications. That is an assumption for several
years of work, not a figure from AAIB.

## Pages

Best of two calls, one user, time until the page was complete:

| Page | Time |
|---|---|
| Dashboard of the Super Admin, all branches | 1.0 s |
| Dashboard of a Branch Manager, a technician, an employee | 0.9 s, 0.3 s, 0.7 s |
| Ticket dashboard, analytics, inventory dashboard | 0.9 s, 0.4 s, 0.4 s |
| Lists of assets, tickets, stock movements, audit log | 0.2 to 0.5 s |
| Asset list, page 500 | 0.3 s |
| Search in all modules | 0.3 s |
| All 68 reports, first page with totals | 0.7 s or less, most below 0.3 s |
| Export of 50,000 tickets as CSV | 1.0 s |
| Excel with 20,000 of 50,000 tickets (the limit) | 3.6 s |
| PDF with the longest allowed list | 3 to 9 s with four people at once |

## Improved

**Reports with "Reopened".** For each ticket the program searched the ticket history. Now it reads the reopened tickets once.

| Query, 50,000 tickets, 5,000 of them reopened | Before | After |
|---|---|---|
| Tickets by category | 160 ms | 36 ms |
| Count for the ticket list | 140 ms | 19 ms |

The bigger gain is reliability. Right after loading the test data, MySQL's table statistics were out of date, it chose a bad plan, and the old query ran for more than three minutes.
The new form needs only one pass over the history. After a large import, `ANALYZE TABLE` brings the statistics up to date.

**Large PDF files.** With long lists, 33 of the 68 reports and the asset list failed as PDF: the program that writes the PDF needs memory for each cell, up to more than 700 MB, and
PHP allowed 256 MB. Now a PDF holds at most 6,000 cells, for example 1,000 rows with 6 columns or 500 with 12, and may use 512 MB. The largest needed 364 MB. All 68 reports were
exported again with the full data as PDF, Excel and print. The PDF says how many rows are missing; Excel and CSV hold more.

**Index** `idx_th_status` on `ticket_history` for this query. No other missing index was found; each foreign key and each usual filter has one.

**Production.** PHP does not look for changed files (`opcache`), browsers keep style sheets and scripts for a week, pages are sent compressed.

## Already good

- All long lists are divided into pages by the database, not by the browser.
- Dashboards count in the database and load only a few lines.
- CSV is written line by line. Excel stops at 20,000 rows and says so.
- Pictures are reduced when they are uploaded.

## Decided against

**Keeping dashboard figures in a cache.** They depend on role and branch, and an old number could mislead. At one second with this amount of data, the risk is not worth it.

## Limits

- Selection lists contain every asset. With 20,000 assets such a page is 1.4 MB (sent compressed) and choosing is inconvenient. Up to some thousand assets this is fine; beyond that, a search field should
  replace the list.
- Measured with one user at a time. A load test with the real number of users belongs on the real server.
