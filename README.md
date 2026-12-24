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

Back up the database and pause application writes.
If the unique pending constraint from the previous release is already installed,
only rerun `sql/02_views_indexes_triggers_procedures.sql` for withdrawal support.
Otherwise follow the migration steps below. Do not rerun 01 or 03 on existing data.
Run the SELECT in `sql/migrations/001_pending.sql` first. If it returns duplicate pending
applications, review those rows and keep one pending application per person and pet.
Run the migration once, then run `sql/02_views_indexes_triggers_procedures.sql` to
refresh the routines and triggers before serving the updated PHP pages. Fresh installations
already include the constraint in 01 and can skip the migration.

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
