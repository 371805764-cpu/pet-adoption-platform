# PawHome — Pet Adoption Platform

Database System final assignment: a web-based pet adoption platform built with **PHP + MySQL (MariaDB) + Bootstrap 5**.

13 tables, 3 views, 4 triggers, 3 stored procedures, 3 stored functions and the 9 required SQL query categories are included.

## Repository layout

| Path | Purpose |
|---|---|
| `htdocs/` | Web application (PHP 8, Bootstrap 5). Copy this folder to `xampp/htdocs/pet_adoption/`. |
| `sql/01_create_database.sql` | Creates the `pet_adoption` database, 13 tables, constraints and indexes. |
| `sql/02_views_indexes_triggers_procedures.sql` | 3 views, 4 triggers, 3 stored procedures, 3 functions, extra indexes. |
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

## Demo accounts

| Role | Username | Password |
|---|---|---|
| Administrator | `admin` | `admin123` |
| Normal user | `linda_chen` | `123456` |

## Notes

- **Ports**: the app expects MySQL/MariaDB on `127.0.0.1:3306` and Apache on port 80.
- **Model diagrams**: open the PowerDesigner models with `pdlegacyshell16.exe`
  (under the PowerDesigner install directory) if `PdShell16.exe` fails to open CDM/LDM files.
- **SQL queries demo**: the page `sql_queries.php` runs the 13 queries covering
  single-table, join (inner/outer/self), aggregate + GROUP BY + ORDER BY, date functions,
  subquery, correlated subquery, set operations (UNION/INTERSECT/EXCEPT), multi-table join
  and division query.
- This repository is for a university course assignment; all sample data is fictional.
