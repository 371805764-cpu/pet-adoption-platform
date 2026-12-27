# PawHome — Pet Adoption Platform

Database System final assignment: a web-based pet adoption platform built with **PHP + MySQL (MariaDB) + Bootstrap 5**.

13 tables, 3 views, 4 triggers, 5 stored procedures, 3 stored functions and the 9 required SQL query categories are included.

## Repository layout

| Path | Purpose |
|---|---|
| `htdocs/` | Web application (PHP 8, Bootstrap 5). Copy this folder to `xampp/htdocs/pet_adoption/`. |
| `sql/01_create_database.sql` | Creates the `pet_adoption` database, 13 tables, constraints and indexes. |
| `sql/02_views_indexes_triggers_procedures.sql` | 3 views, 4 triggers, 5 stored procedures, 3 functions. |
| `sql/03_sample_data.sql` | Sample data (4 shelters, 6 users, 16 pets, 6 applications, ...). |
| `sql/04_nine_query_types.sql` | One query for each of the 9 required SQL categories. |
| `models/` | PowerDesigner 16.5 models: `PetAdoption.cdm`, `PetAdoption.ldm`, `PetAdoption.pdm`. |
| `report/` | Final report (docx) and the model diagram images. |

## Requirements

- Windows with **XAMPP** (Apache 2.4 + PHP 8.3 + MySQL/MariaDB on port 3306)
- Web browser
- Database: **MariaDB 10.11**, or **MySQL 8.0.31+** (the set-operation queries use `INTERSECT` / `EXCEPT`)

## Local setup (Windows + XAMPP)

1. Start **Apache** and **MySQL** in the XAMPP Control Panel (ports 80 and 3306).
2. Copy the `htdocs` folder to `C:\xampp\htdocs\pet_adoption`.
3. Create the database — import the SQL scripts **in order** via phpMyAdmin
   (`http://localhost/phpmyadmin` → Import) or the MySQL command line:

   ```bash
   mysql -h127.0.0.1 -P3306 -uroot --default-character-set=utf8mb4 < sql/01_create_database.sql
   mysql -h127.0.0.1 -P3306 -uroot --default-character-set=utf8mb4 < sql/02_views_indexes_triggers_procedures.sql
   mysql -h127.0.0.1 -P3306 -uroot --default-character-set=utf8mb4 < sql/03_sample_data.sql
   ```

4. Open **http://localhost/pet_adoption/index.php** in a browser.

The database connection settings are constants at the top of `htdocs/includes/db.php`
(`DB_HOST = 127.0.0.1`, `DB_PORT = 3306`, `DB_NAME = pet_adoption`, `DB_USER = root`, `DB_PASS = ''`).
Adjust them if your MySQL uses a password.

## Upgrading an existing database

Back up the database and pause application writes. **Do not rerun 01 or 03 on existing data.**
Use `SHOW CREATE TABLE adoption_applications` to identify the installed constraints.

1. If `uq_pending_application` is missing, check the SELECT in
   `sql/migrations/001_pending.sql` for duplicates. Keep one pending request per
   user and pet, then apply that migration once.
2. If the old cascading `fk_app_pet` exists, apply `sql/migrations/002_pet_history.sql`
   once. It switches the pet reference to RESTRICT and preserves existing records.
3. Run `sql/02_views_indexes_triggers_procedures.sql` to refresh the view, age
   function and follow-up validation before serving the updated PHP pages.

Fresh installations already include both constraints in 01. Skip the migrations.

## Managing pet records

- In Admin → Manage Pets, choose Add pet or Edit. Select or drop a JPG, PNG
  or WebP file up to 10 MB, preview it and save. The browser scales large images
  to a maximum long edge of 1600 px. HTTPS links and default illustrations also work.
- Enable PHP Fileinfo and file uploads. Allow PHP to create and write to
  `htdocs/uploads/pets/`. Set `upload_max_filesize` to at least 10M and
  `post_max_size` higher (e.g. 12M). The server accepts images up to 40 megapixels.
  The existing `pets.photo_url` stores the relative path. Uploaded photos are
  public and ignored by Git. Back up and transfer this directory with the database.
- New pets start as available. Editing a pet never sets its adoption status.
- Archive hides a linked pet and closes any pending requests with an explanation.
  Restore relists it without reopening old requests. Adopted pets stay on record.
  Permanent deletion is limited to unlinked pets.
- The directory, details and admin list calculate completed months from birth dates.
  Only enter an age estimate when the date is unknown. Weight is optional, from
  0.01 to 999.99 kg. Recorded visits must fall between adoption and today, inclusive.
- Run `python tests/pet_management.py` with the same database settings as
  `tests/workflow.py`, PHP CLI and Playwright for Python installed. Set
  `PHP_BIN` and `BROWSER_CHANNEL` if needed (for example, `msedge`).
  Tests use a temporary site copy and a separate, disposable database.

## Adoption decisions

- A user can have one pending application per pet. Rejected and withdrawn applications
  remain in the history and do not block a new request while the pet is available.
- In My Applications, applicants can withdraw their own pending requests. Withdrawal
  preserves history, releases the pending slot and reopens a reserved pet only when
  no other pending application remains. Admins can filter by Withdrawn.
- Submissions, withdrawals and reviews lock the same pet row first. An approval creates one adoption
  record and rejects every other pending request for that pet with an explanation.
  A failed write rolls back the decision, history, pet status and adoption record together.
- Run `python tests/workflow.py` against a local test server with the mysql CLI and a
  root account able to create and drop temporary databases. Set `MYSQL_BIN` for the client
  path and `PAWHOME_DB_PORT` for a non-default test port. Tests use a separate random database.

## Admin dashboard

Sign in as an administrator and open **Admin → Dashboard**. The shelter selector
filters the current counts, pet mix, monthly activity and the five oldest pending
requests. The comparison always shows every shelter. Select a row to focus on it.
The chart defaults to the busiest recorded year for the selected scope. Change the
year to compare monthly intakes, applications submitted and completed adoptions.
The chart uses intake, submission and adoption dates respectively. Year selection
only affects the chart. Hover or focus a month for its counts. No new tables or
external chart services are required.

## Demo accounts

| Role | Username | Password |
|---|---|---|
| Administrator | `admin` | `admin123` |
| Normal user | `linda_chen` | `123456` |

## Notes

- **Ports**: the app expects MySQL/MariaDB on `127.0.0.1:3306` and Apache on port 80.
- **Model diagrams**: open the PowerDesigner models with `pdlegacyshell16.exe`
  (under the PowerDesigner install directory) if `PdShell16.exe` fails to open CDM/LDM files.
- **SQL queries demo**: sign in as an administrator and select **Admin → SQL Queries**. The page runs one of 13 fixed examples at a time, covering
  single-table, join (inner/outer/self), aggregate + GROUP BY + ORDER BY, date functions,
  subquery, correlated subquery, set operations (UNION/INTERSECT/EXCEPT), multi-table join
  and division query.
- This repository is for a university course assignment; all sample data is fictional.
- The unused `pets.pet_name` column was removed; use `nickname`. `age_months` is kept only as the estimated age when `birth_date` is unknown; when a birth date exists, the application computes the age from it.
