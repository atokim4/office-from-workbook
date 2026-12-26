# Office app: a small firm's workbook becomes a web app, every row accounted for

A personal project in Laravel 13, MySQL (or SQLite) and Vue 3. The firm in it (Larkmoor Electrical) and everyone in the workbooks are made up.

Many small firms run on one Excel workbook. Moving it into an app usually means a script that skips the rows it can't read. Here every
filled row ends as **imported**, **merged** (into what, and why) or **needs you** (why, and what the choices are), and the page adds up:
rows in the file against rows in the app, and each money column to the penny. What isn't a record, such as totals, notes, comments or
unknown columns, is listed word for word.

![The import page: 126 rows in the workbook, 94 imported, 1 merged, 31 need an answer, and the first questions](pictures/import-done-1280.png)

- When something can be read two ways (`03/04/2026`, two customers called J Smith, a formula whose stored value is stale) it asks. It doesn't guess.
- One transaction for the whole import. The stored amounts are added up again before it may finish.
- The same file twice changes nothing, also after "Save as". Undo removes exactly that import, and refuses if something was edited since.
- The rules, column by column, are [below](#the-import-rules).

## Try it

Needs PHP 8.4 with the usual Laravel extensions, `zip` and `gd`, Composer, and Node 22.12 or newer. It starts on SQLite, so no database server is needed.

```sh
composer setup            # packages, .env, an empty database, the Vue build
php artisan db:seed       # imports the demo workbook and makes three logins
php artisan serve         # http://localhost:8000
```

| Email, first part | Sees |
|---|---|
| `maeve` | owner: everything |
| `fern` | office: everything except pay, workbooks and logins |
| `tomasz` | field worker: own jobs and hours, no prices |

Each email ends in the made-up domain `larkmoor.example`, and the password is `larkmoor-demo` for all three. Open *Workbooks* as Maeve to answer the questions the demo workbook left. To upload a workbook into an
empty app instead: `php artisan migrate:fresh --seed --seeder=OwnerSeeder`; there are some in `practice/books`, `sealed` and `database/demo`.

The demo workbook's dates are around 28 December 2026. For one around today: `(cd practice && python3 demo.py /tmp/office.xlsx "$(date +%F)")`,
then `DEMO_WORKBOOK=/tmp/office.xlsx php artisan migrate:fresh --seed`.

For MySQL 8.4 fill in the `DB_` lines in `.env`. PHP accepts uploads up to 2 MB unless `upload_max_filesize` and `post_max_size` say otherwise; the app's own limit is 10 MB.

### As a public demo

`DEMO=1` makes it safe to leave open to strangers. Every visitor gets a copy of the database, chosen by a signed cookie before session and login start;
there are no uploads, passwords or changes to logins, only three made-up workbooks to bring in; old copies make room for new ones, and it is always 28 December 2026.

```sh
echo DEMO=1 >> .env        # artisan serve doesn't pass it on from the shell
php artisan demo:prepare  # the starting copy
php artisan serve
```

The `Dockerfile` does the same with FrankenPHP and needs `APP_KEY` and `PORT`. The image itself hasn't been built yet: its steps and its `deploy/Caddyfile` were
run by hand, with 10 visitors importing at once it used 158 MB. Someone who opens 200 copies on purpose can keep others out for ten minutes.
`node front/build.mjs https://ADDRESS` makes a static front page that wakes a sleeping host.

## What is in it

- **The import page:** what would happen to every row before anything is added, the questions grouped so that one answer settles all rows that ask
  the same, money per sheet and column, everything that isn't a record, and each source row next to the record it became. Questions can wait until after the import.
- **Quote, job, invoice:** an accepted quote becomes one job, a job is invoiced from its own price (and it asks when an old price doesn't say whether VAT
  is inside). A draft has no number; issuing takes the next one, without gaps or repeats when many people issue at once. Issued invoices don't change, a credit note takes them back.
- **Three roles**, decided in the database query and not by hiding buttons. The same rule covers lists, search, history and the export.
- **Export** of everything a person may see to `.xlsx`. Text that starts with `=`, `+`, `-` or `@` stays text.

Money is whole pence everywhere. VAT is worked out once per rate on the sum of its lines, half a penny up.

| Field worker, on a phone | Invoice |
|---|---|
| <img src="pictures/worker-390.png" width="260" alt="Today's job, the next jobs with a button to add hours, and the hours of this week"> | <img src="pictures/invoice-1280.png" width="620" alt="An issued invoice with two lines, VAT, and who changed what"> |

## Checks

| What | How |
|---|---|
| 111 tests, on SQLite and on MySQL 8.4 | `bench/test.sh`, `bench/test.sh mysql` |
| Each of 98 protections is taken out in a copy; a named test must fail | `bench/protections.sh` (MySQL) |
| Three walks in a real browser, also for page errors and pages wider than the screen | `bench/walk.sh` |
| The 8 workbooks of the blind test | `bench/sealed.sh` |

They need bash, Python 3 and, for the walks, Chrome. For MySQL set `DB_USERNAME`, `DB_PASSWORD` and `DB_HOST` or `DB_SOCKET`; the scripts make databases called `oap_...`.

### The blind test

The app was built with an AI coding agent. Once the import code was frozen, a separate AI agent that had the import rules and one tidy practice workbook, but not
the code, made 8 workbooks for made-up trade firms and wrote down where each row must end. They were scored once:

| 334 rows in 8 workbooks | |
|---|---|
| rows lost without a word | 0 |
| rows with a wrong amount, date or customer | 0 |
| wrong merges | 0 |
| clear rows that went in without a question | 228 of 228 |
| all rows: imported / merged / waiting for an answer | 235 / 7 / 92 |

The workbooks, their keys and the script that made them are in [sealed/](sealed). The code in `app/Import` hasn't changed since; the rules were worded more
precisely afterwards, where the maker of the workbooks had found them unclear.

**What this doesn't show:** the workbooks were written from the app's own rules, and cases those rules left open were avoided. No real firm's workbook has been tried.

## Limits

- It knows six kinds of table (customers, staff, jobs, quotes, hours, invoices), English headings and UK dates, phones and VAT. It is not an importer for
  any spreadsheet. Meaning that is only in a cell's colour isn't seen.
- A workbook just under the size limits takes 450 to 600 MB of memory to open.
- Comparing 2,000 customer names takes about 7 seconds.
- Staff can't be added or edited in the app, and hours can't be edited.

## The import rules

What the app does with a small firm's workbook, column by column. If the code and these rules disagree, the code is wrong. A comment such as `RULES 4` in the code means section 4 here.
Everything below is for `.xlsx`. The firm is in the UK: pounds, VAT, day-first dates when a person writes them. The app
still never assumes day-first by itself.

### 1. Where every row ends

A **source row** is one row of one recognised table (two tables side by side give two source rows on the same line).
After an import every non-empty source row is exactly one of:

| Ends as | Means |
|---|---|
| **imported** | a new record exists and keeps the sheet name and row number |
| **merged** | no new record; it says into which record and why |
| **needs you** | nothing was stored as a record; it says why and what the choices are |
| **left out by you** | only after a person chose that; it keeps their choice |

Anything non-empty that is not a source row is **listed** word for word with its place: titles, heading rows, totals rows,
notes, cells outside tables, unknown sheets, comments, text boxes. Every non-empty cell belongs to exactly one source row
or one listed item. If that count fails, the import stops.

The page adds up: source rows = imported + merged + needs you + left out. For each money column on each sheet the same sum
holds in pence. What was written to the database is added up again before the import is final; a difference cancels it.

A row is never half imported. If one recognised cell in it is unclear, the whole row needs you.
A row that points to a row that needs you (an hours row for an unclear job) waits with it and also needs you.

### 2. Finding tables

A heading row is a row of text cells that covers the required headings of one table type. Sheet names don't matter.
Capitals, spaces, punctuation, line breaks and anything in brackets are ignored in headings (`Job No.` = `job no`; `#` = `no`).

| Table | Required | Also recognised |
|---|---|---|
| **Customers** | name: `customer, customer name, client, client name, name, company, company name, account name`, and one of phone, mobile, email, address, postcode, contact | contact: `contact, contact name, contact person, main contact` · phone: `phone, phone no, phone number, tel, tel no, telephone, telephone no, contact number, landline` · mobile: `mobile, mobile no, mobile number, mob, cell` · email: `email, e mail, email address` · address (several columns are joined with a comma and a space): `address, address 1..3, address line 1..3, street, town, city, county` · postcode: `postcode, post code` · notes: `notes, note, comments, remarks` |
| **Staff** | name: `staff, staff name, worker, engineer, employee, electrician, name`, and role or rate | role: `role, position, trade` · rate (money): `rate, hourly rate, pay rate, rate per hour` · phone, mobile, email, notes |
| **Jobs** | number: `job no, job number, job, job ref, job id`; customer: `customer, customer name, client, client name`; and one of description, status, price, start | description: `description, job description, work, details, work required` · site: `site, site address, address, location` · start: `start, start date, date, date booked, booked` · end: `end, end date, finish, finish date, completed, date completed` · status · worker: `engineer, assigned to, electrician, worker, staff` · price (money): `price, job price, value, job value, quoted, price ex vat, price inc vat` · notes |
| **Quotes** | number: `quote no, quote number, quote, quote ref, estimate no`; customer | date: `date, quote date` · description · net, VAT, gross · status · job number · notes |
| **Hours** | worker: `staff, staff name, worker, engineer, employee, electrician, name`; date: `date, day, work date, date worked`; hours: `hours, hrs, hours worked, time` | job number · notes: `notes, note, comments, work, description, details` |
| **Invoices** | number: `invoice no, invoice number, invoice, inv no, inv, invoice ref`; customer | date: `date, invoice date, date issued` · due: `due, due date, payment due` · net, VAT, gross · status · paid: `paid, paid on, date paid, paid date` · job number · notes |

Net: `net, net amount, ex vat, amount ex vat, total ex vat, subtotal`. VAT: `vat, vat amount`. Gross: `gross, gross amount, inc vat, amount inc vat, total inc vat, invoice total`.
`amount` or `total` alone does not say whether VAT is inside: with a VAT column **and** a net column it is the gross, with a VAT
and a gross column it is the net, otherwise the column is one question for the owner and its rows need you.

- When headings fit two types, the type with more recognised headings wins; on a tie: invoices, quotes, hours, jobs, staff, customers.
- A table runs down to the next heading row in its columns, or to the end of the sheet. Blank rows don't end it.
- An empty column in the heading row separates two tables if each side is a table by itself.
- Merged headings: a heading merged downwards counts on the last heading line. A heading merged across several columns names all of them. A group heading above ("Contact" over phone and email) is listed.
- A heading the app doesn't know, or a column without one: the value is kept on the record under "other columns" and the column is listed. The same field twice: the second column is treated as unknown.
- A cell merged down over several data rows counts for each of them. An amount merged that way needs you: it could be one amount for all rows.
- **Totals rows:** the first text in the row is `total`, `totals`, `subtotal`, `sub total`, `grand total`, optionally followed by a colon or by `for/net/gross/hours/due/to date …`. Never a record. Its numbers are compared with the rows above it; a difference is listed.
- **Notes rows:** the row has at most two filled cells and starts with `note:`, `nb:`, `n.b.:`, `key:` or `*`; or it has one filled cell that starts with `note`, `nb`, `n.b.`, `updated`, `last updated`, `printed`; or it has one text cell of two or more words and the table isn't Customers. Listed, not a record. In Customers a row with only a name needs you, because a note looks the same.
- **Hidden** rows (by hand or by a filter), rows on hidden sheets, and crossed-out rows need you; one answer per sheet is enough. Hidden sheets without a known table are listed.
- Text and comments are kept in full. A comment never changes a value.

### 3. Values

**Formulas.** The app works each formula out again. One that shows nothing (`=IF(A2="","",…)`) is an empty cell. Same as the value stored in the file: used. No stored value: the
calculated one is used and this is noted. Different (stale), an error value, a link to another workbook, a function that changes by itself
(`TODAY, NOW, RAND, RANDBETWEEN, OFFSET, INDIRECT`) or a formula the app can't work out: needs you.

**Dates.**
- A real date cell is taken as it is. A plain number in a date column is an Excel day number if it gives a year from 2015 to two years from now; `20260403` is also read. The workbook's own 1900/1904 setting is used.
- Text with a month name (`3 Apr 2026`, `3rd April 26`, `Fri 3 April 2026`, `April 3, 2026`) or year first (`2026-04-03`) has one meaning.
- `25/04/2026` and `04/25/2026` have one possible reading. `04/04/2026` too. `03/04/2026` has two: the column is one question (day first or month first?) and those rows need you. A heading that says `dd/mm` or `mm/dd` answers it.
- Two-digit years mean 20xx. With hyphens or dots, `25-04-26` could also be year first: if both readings are possible it needs you. A year-first reading outside the allowed years (below) doesn't count as possible.
- **Swapped by Excel:** if a column has 4 or more real dates, none after the 12th of a month, and also text dates that only work day first, Excel has probably turned the real ones round. All its real dates need you, one question for the column (a date like 4 April is the same either way and is fine).
- No year, a year before 2015 or more than two years ahead, an impossible date, words: needs you. A time of day is dropped from the date and listed.

**Money.** Whole pence, never a floating number.
- Number cells, and text such as `1200.50`, `1,200.50`, `£1,200.50`, `GBP 1,200.50`, `1,200`, `£85`, `£1,200.5`.
- More than two decimals: if the cell is formatted to show two decimals, what it shows is used (half a penny rounds up) and this is noted; otherwise needs you.
- Needs you: negative or bracketed amounts, another currency in the text or in the cell format, a percent format, `1.200,50`, `1,20`, `1.2k`, `+ VAT`, `TBC`, `-`.
- If net, VAT and gross are all there, net + VAT must equal gross to the penny, otherwise the row needs you.

**Hours** are kept in whole seconds. `7.5`, `7.5 hrs`, `7h30`, `7:30`, `7h`, a time cell of 7:30. Under a quarter of an hour, over 16 hours, zero or
negative: needs you.

**Phones** (UK). Spaces, brackets and dashes don't matter. `+44`/`0044` becomes `0`. A number of 10 digits starting 1, 2, 3, 7 or 8 lost its
leading 0 in Excel: it is put back and noted. 11 digits starting with 0 is fine. Another country's number starting with `+` is kept, without its spaces, brackets and dashes.
Anything else (9 digits, two numbers in one cell, extensions) needs you.

**Numbers of jobs, quotes, invoices** are text: `1042` and a number cell 1042 are the same, capitals and spaces don't matter,
`0042` from a `0000` format keeps its zeros. Missing: needs you. `J-1042` is not `1042`: a job reference that fits no job, or only nearly fits one, needs you.

**Status words.** The word before the colon is what is stored.

- Jobs: `quoted` · `booked`: booked, scheduled · `in progress`: in progress, started, ongoing · `done`: done, complete, completed, finished · `invoiced` · `cancelled`: cancelled, canceled
- Quotes: `draft` · `sent` · `accepted`: accepted, won · `declined`: declined, lost, rejected
- Invoices: `draft` · `sent` · `issued` · `unpaid`: unpaid, outstanding, overdue, no · `paid`: paid, yes · `void`: void, cancelled, canceled

An unknown word is one question for all rows with it. A `paid` column may hold yes/no or a date; an amount there needs you. A paid date without a status column is kept as the date, and the status stays empty.

**Email:** one address, otherwise needs you.

### 4. Same customer or not

Names are compared in two steps. **Same name:** equal after ignoring capitals, spaces, punctuation, `&` = `and`, `Ltd` = `Limited`,
`Co` = `Company`, `St` = `Saint/Street`. **Close name:** a slip in a word of four or more letters (one letter different, missing or extra, two swapped, two different in a word of nine or more), accents, one name inside the other, `J Smith` / `John Smith`, a title
(`Mrs`), or only `Ltd`/`LLP`/`PLC` missing. Names with different numbers in them (`Flat 1`, `Flat 2`) are never close.

Two rows of a customer list:
- Same or close name **and** the same phone, mobile, email, or address with postcode, **and** nothing among phone, mobile, email, postcode that differs: **merged**. Empty fields of the kept record are filled from the merged row and this is noted. Texts that differ stay readable on the merged row. From then on that row's spelling is one of this customer's names.
- Every recognised field equal, and at least one besides the name: merged.
- Same name otherwise: the later one needs you. Never merged on a name alone.
- Close name: the later one needs you, unless both phone and postcode are there on both and both differ; then they are two customers.
- Different names but the same phone or email: the later one needs you.

A customer written on a job, quote or invoice:
- The same name as exactly one customer: that customer. The same name as two, or as a row that needs you: needs you.
- Only a close name: needs you, one question for that spelling, with the candidates.
- No customer like it: a new customer with only that name is made, and listed. If later rows write the same name with other capitals or punctuation, the first spelling read is the one on the record (jobs are read first, then quotes, then invoices).

Staff names work the same way, without merging in the list: a repeated name there needs you.

### 5. Repeats

- Two jobs, quotes or invoices with the same number and all recognised fields equal: the later one is merged. Anything different: **all** of them need you.
- The same number is already in the app: equal means merged ("already here"), different needs you and shows both.
- Two equal hours rows in one file (worker, date, job, hours): the first is imported, the others need you. Equal to one from an earlier import: merged.
- The very same file again: nothing is imported, the app points to the first import. The same content saved again as a new file: every row that was imported or merged is now merged, no record is added or changed.

### 6. All or nothing, and undo

An import is one database transaction. It is refused if the app's records changed since the preview so that the preview is no longer true.
Undo removes exactly the records that import made and empties the fields it filled. It is refused, with the list, if one of those records was
edited since, or if something newer points to one.

### 7. Refused files

Over 10 MB, over 100 MB unpacked, over 2,000 parts, over 200,000 filled cells, over 2.5 million tags and attributes (empty formatted cells mostly), macros, passwords, not a real `.xlsx`, or XML with a document type.
Links to other workbooks are never followed.

### 8. Not read

Cell colours and pictures. A row that means something only by its colour is imported like any other. If a workbook has pictures or
charts, their number is listed.

## License

MIT, see [LICENSE](LICENSE).
