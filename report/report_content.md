# Abstract

PawHome is a web-based pet adoption platform for a network of animal shelters. It combines a public pet directory, applicant accounts, adoption workflows, post-adoption follow-up records, and an administrative dashboard. This report documents the requirements, database design, SQL implementation, web architecture, and verification of the final system. The logical model contains 12 entities and 17 relationships: 3 one-to-one relationships, 13 one-to-many relationships, and 1 many-to-many relationship. The physical model contains 13 tables; the many-to-many volunteer relationship is resolved by the bridge table `pet_volunteer_assignments`. The database defines 3 views, 4 triggers, 5 stored procedures, 3 stored functions, and 3 CHECK constraints. A PHP 8.3 application, built with PDO and Bootstrap 5, uses these objects to manage pet listings, applications, review decisions, withdrawals, adoption records, follow-up visits, users, and a 13-example SQL query gallery. The main concurrency paths were verified by a seven-group automated workflow test, and the web pages were checked by an HTTP regression suite and real browser screenshots.

# 1. Requirements Analysis

## 1.1 Case and Background

A city animal-shelter network needs a single place to publish animals that are available for adoption, accept and review applications, and keep a reliable history after an adoption takes place. Paper registration and spreadsheets make it difficult to detect duplicate applications, prevent two people from adopting the same animal, or follow up with adopters. PawHome addresses these needs with a normalized relational database and a server-rendered web application.

The project satisfies the six mandatory features of the assignment: user registration and login; pet Create/Read/Update/Delete management; online adoption applications with applicant profile data; administrator review of applications; post-adoption follow-up records; and administrator control of user accounts. The final version also adds an administrator dashboard, a searchable adoption directory, a follow-up timeline, pet photo uploads, withdrawal of pending applications, and a SQL query gallery.

## 1.2 Roles and Functional Requirements

Table 1-1. Roles and functional requirements

| Role | Functional requirements |
|---|---|
| Visitor | Browse the public pet directory; search by name, breed, or personality; filter by species and availability; view pet details and shelter information; register or log in. |
| Adopter (registered user) | Apply for an available pet with a motivation and living area; view the status of all own applications; withdraw a pending application; edit a validated personal profile; see the reason for a rejection or closure. |
| Administrator | View shelter statistics, the review queue, and a monthly activity chart; create and edit pets; upload or replace photos; archive, restore, or delete eligible listings; approve or reject applications; manage adoption records and follow-up visits; freeze, unfreeze, or delete eligible users; run the SQL query gallery. |
| System (database rules) | Preserve application history; enforce at most one pending application per user and pet; serialize competing decisions for the same pet; roll back failed approval transactions; record audit entries; keep historical adoption data. |

The user profile stores name, email, password hash, role, account status, and the optional profile fields gender, birth date, province, city, district, phone, occupation, housing type, and other-pet information. The profile form allows the optional ENUM fields to remain unselected; those values are stored as `NULL`, not as invalid empty strings.

## 1.3 Non-functional Requirements

- **Security.** Every database write uses a PDO prepared statement. Output is escaped before it is written into HTML. Passwords are stored with `password_hash()` and checked with `password_verify()`. Every POST form is protected by a CSRF token: the common forms use a per-session token, while pet, user, and withdrawal actions retain their own action-specific tokens. Session cookies are `HttpOnly` and `SameSite=Lax`; the `secure` flag is set when HTTPS is active. Authorization is checked before an administrator page or write action runs.
- **Integrity and concurrency.** Foreign keys, CHECK constraints, unique indexes, transactions, and row locks protect the adoption workflow. Submissions, withdrawals, and reviews lock the same pet row first. A unique `pending_slot` generated column prevents two pending applications for the same user and pet while still allowing closed history.
- **Usability.** The interface is responsive, uses progressive disclosure for long application records, shows status badges and review comments, confirms destructive actions, and provides keyboard-focusable charts and tables. The dashboard uses only the application's own database; it does not call an external chart service.
- **Maintainability.** Database objects are split into numbered SQL scripts. Repeated database upgrades are supported by `02` re-execution and explicit migration files for older installations.
- **Portability.** The verified environment is MariaDB 10.11.20 and PHP 8.3.38. The SQL targets MariaDB 10.11 or MySQL 8.0.31+; the requirement for MySQL 8.0.31+ is caused by the `INTERSECT` and `EXCEPT` examples. The PowerDesigner PDM file keeps its original MySQL 5.0 target. CHECK constraints are therefore enforced in the SQL script, which is the executable schema, while the PDM cannot represent those checks.

# 2. Database Design

## 2.1 Conceptual Design (CDM)

The conceptual model has **12 entities**. The original 13th entity, `pet_volunteer_assignments`, was the bridge that represented the many-to-many volunteer relationship. It was removed from the CDM and LDM and replaced by the direct M:N relationship `rel_pet_volunteers` between `pets` and `volunteers`. The PDM still contains the bridge as the 13th physical table.

Table 2-1. Entities in the CDM and LDM

| # | Entity | Description |
|---|---|---|
| 1 | users | Registered accounts; role is `admin` or `user`; status is `active` or `frozen`. |
| 2 | user_profiles | One profile per user; optional personal and housing information. |
| 3 | shelters | Shelters that house pets and publish listings. |
| 4 | pet_categories | Species categories such as dog, cat, bird, rabbit, and turtle. |
| 5 | breeds | Breeds belonging to a category. |
| 6 | pets | Animal profiles, health and adoption status, photos, and shelter/breed references. |
| 7 | adoption_applications | A user's request to adopt a pet, its motivation and review history. |
| 8 | adoption_records | The completed adoption created from an approved application. |
| 9 | application_status_history | One row for each recorded application status transition. |
| 10 | follow_up_visits | Post-adoption visit records with date, method, condition, and remark. |
| 11 | volunteers | Volunteers associated with a shelter. |
| 12 | audit_logs | Application-level audit entries for important security actions. |

![Figure 2-1. Conceptual data model (CDM). The 12 entities, their primary identifiers, and the 17 relationships.](figures/fig_model_cdm.png)

## 2.2 Logical Data Model (LDM)

The LDM keeps the same 12 entities but adds the full attribute lists and primary identifiers. It contains **17 relationships**: 3 one-to-one, 13 one-to-many, and 1 many-to-many. A one-to-many relationship from its parent side is a many-to-one relationship from its child side; for example, one breed can classify many pets, and many pets can belong to one breed. This covers the required one-to-one, one-to-many, many-to-one, and many-to-many relationship types.

Table 2-2. Relationships in the LDM

| Relationship | Entities | Cardinality |
|---|---|---|
| fk_profile_user | users → user_profiles | 1:1 |
| fk_breed_category | pet_categories → breeds | 1:N |
| fk_pet_shelter | shelters → pets | 1:N |
| fk_pet_breed | breeds → pets | 1:N |
| fk_app_user | users → adoption_applications | 1:N |
| fk_app_pet_history | pets → adoption_applications | 1:N |
| fk_app_reviewer | users → adoption_applications | 1:N |
| fk_record_app | adoption_applications → adoption_records | 1:1 |
| fk_record_pet | pets → adoption_records | 1:1 |
| fk_record_adopter | users → adoption_records | 1:N |
| fk_hist_app | adoption_applications → application_status_history | 1:N |
| fk_hist_changer | users → application_status_history | 1:N |
| fk_visit_record | adoption_records → follow_up_visits | 1:N |
| fk_visit_recorder | users → follow_up_visits | 1:N |
| fk_vol_shelter | shelters → volunteers | 1:N |
| fk_log_user | users → audit_logs | 1:N |
| rel_pet_volunteers | pets ↔ volunteers | M:N |

The three one-to-one relationships are: one user has zero or one profile; one adoption record corresponds to one application; and one adoption record corresponds to one pet. The last two are enforced by the unique indexes `uq_record_application` and `uq_record_pet`. The M:N relationship is the logical volunteer care relationship; the PDM resolves it to the bridge table `pet_volunteer_assignments`, which records a role and an assignment date.

![Figure 2-2. Logical data model (LDM). All entities, attributes, primary identifiers, and the 17 relationships; this model includes the direct M:N relationship.](figures/fig_model_ldm.png)

## 2.3 Physical Data Model (PDM) and Normalization

The PDM contains **13 tables** and 18 references. Twelve tables correspond to the logical entities. The thirteenth table, `pet_volunteer_assignments`, resolves the M:N relationship and has a composite primary key `(pet_id, volunteer_id)`, plus the descriptive columns `role` and `assigned_at`.

The physical design includes these important rules:

- `uq_profile_user` enforces one profile per user.
- `uq_record_application` and `uq_record_pet` enforce the two adoption-record one-to-one relationships.
- `pending_slot` is a generated column: it is `1` when the application status is `pending`, and `NULL` otherwise. `uq_pending_application (user_id, pet_id, pending_slot)` therefore allows one pending request per user and pet but unlimited closed history. This is a physical uniqueness mechanism, not an extra business attribute.
- `fk_app_pet_history` is a RESTRICT reference from applications to pets. A pet with application history cannot be permanently deleted; the application must archive it instead.
- `fn_age_months(birth_date)` is used when a birth date is known. The stored `age_months` value is only an estimate for a pet whose birth date is unknown. `pet_name` was removed; the single display name is `nickname`.
- `adoption_records` deliberately stores `pet_id` and `adopter_id` as a historical snapshot of the approved application. The application also remains available through `application_id`. This controlled redundancy makes historical reporting and follow-up records stable.

The schema is in third normal form for its operational data: categories, breeds, shelters, users, and pets are separated; the bridge table removes the many-to-many redundancy. The two documented exceptions are the age estimate for unknown birth dates and the adoption snapshot, both intentional and limited.

Table 2-3. Selected indexes and uniqueness constraints

| Index | Table | Columns | Purpose |
|---|---|---|---|
| idx_users_role_status | users | role, status | Find active administrators and frozen users. |
| idx_users_created | users | created_at | Registration-time reporting. |
| idx_pets_status | pets | status | Availability filtering. |
| idx_pets_shelter | pets | shelter_id, status | Shelter pet lists. |
| idx_pets_breed | pets | breed_id | Breed filtering. |
| idx_pets_gender_status | pets | gender, status | Directory filters. |
| idx_pets_nickname | pets | nickname | Name search. |
| idx_pets_intake | pets | intake_date | Intake-time reporting. |
| idx_app_status | adoption_applications | status | Review-queue filtering. |
| idx_app_pet | adoption_applications | pet_id, status | Find competing applications for a pet. |
| idx_app_user | adoption_applications | user_id, submitted_at | A user's application history. |
| idx_app_submitted | adoption_applications | submitted_at | Submission ordering. |
| idx_hist_app | application_status_history | application_id, changed_at | Application timeline queries. |
| idx_visits_date | follow_up_visits | visit_date | Visit-date queries. |
| idx_visit_record | follow_up_visits | record_id, visit_date | Follow-up history per record. |
| idx_log_created | audit_logs | created_at | Audit-log time queries. |
| idx_log_user | audit_logs | user_id, created_at | Audit history per user. |
| uq_profile_user | user_profiles | user_id | One profile per user. |
| uq_pending_application | adoption_applications | user_id, pet_id, pending_slot | One pending application per user and pet. |
| uq_record_application | adoption_records | application_id | One record per approved application. |
| uq_record_pet | adoption_records | pet_id | One adoption record per pet. |

The schema also has the primary-key and foreign-key support indexes created by MySQL/MariaDB. `information_schema.STATISTICS` reports 45 index entries in total in the verified database. The table above lists the indexes selected for the application's main access paths and the integrity-related unique constraints.

The SQL has **3 CHECK constraints**: `capacity > 0`, `age_months IS NULL OR age_months < 600`, and `weight_kg IS NULL OR weight_kg > 0`. They are defined in the SQL script. The original PDM target is MySQL 5.0, which cannot represent these checks as model objects; this is an explained difference between the PDM and the executable MariaDB/MySQL 8.0.31+ script.

![Figure 2-3. Physical data model (PDM). Twelve logical entities plus the bridge table; all tables, columns, key markers, and 18 references are shown.](figures/fig_model_pdm.png)

## 2.4 Views, Triggers, Stored Procedures, and Functions

**Views (3).** `v_pet_details` joins pets with breeds, categories, and shelters and calculates the age from a birth date when one exists. `v_application_summary` joins applications with applicants, pets, and reviewers. `v_adoption_statistics` summarizes each shelter's total, available, and adopted pets and its application counts. The dashboard uses `v_adoption_statistics`.

**Triggers (4).**

- `trg_app_approved_set_pet_pending` runs after an application status change. When an application becomes approved it writes a status-history row and reserves the pet. When it becomes rejected it writes a history row with the rejection reason. The review procedure then completes the approval by inserting an adoption record.
- `trg_record_inserted_mark_adopted` marks the pet as `adopted` after an adoption record is inserted.
- `trg_user_freeze_timestamp` sets `frozen_at` when a user becomes frozen and clears `frozen_at` and `frozen_reason` when the user is reactivated.
- `trg_app_review_timestamp` sets `reviewed_at` when an application changes to approved or rejected and no timestamp is already present.

**Stored procedures (5).**

- `sp_submit_application(user_id, pet_id, motivation, living_area, OUT new_id)` starts a transaction, locks the pet and then the user, checks that the user is active, the pet is available, and no adoption record already exists, and inserts a pending application. A duplicate-key handler turns a second pending request into a clear error.
- `sp_review_application(application_id, reviewer_id, decision, comment)` locks the pet before the application, validates that the application is still pending and the reviewer is an active administrator, and supports only `approve` or `reject`. An approval checks the applicant and pet, updates the application, creates exactly one adoption record, and closes every other pending application for that pet with an explanation. A rejection reopens a reserved pet only when no other pending application remains. Any SQL exception rolls the whole decision back.
- `sp_approve_application(application_id, reviewer_id, comment)` is a compatibility wrapper around the approval path of `sp_review_application`.
- `sp_withdraw_application(application_id, user_id)` uses the same lock order, updates only the owner's pending application, writes a withdrawn history row, and reopens a reserved pet only if no other pending request remains.
- `sp_add_follow_up(record_id, visit_date, method, condition, remark, recorded_by)` validates that the visit date lies between the adoption date and today, then inserts the visit.

**Stored functions (3).** `fn_shelter_available_pets(shelter_id)` counts available pets in a shelter; `fn_age_months(birth_date)` returns completed months since a birth date; and `fn_pet_is_adoptable(pet_id)` returns 1 only when the pet is available. The SQL also defines 4 triggers, 3 views, and the procedures above.

# 3. SQL Implementation

## 3.1 DDL: Tables, ALTER Constraints, and Indexes

`sql/01_create_database.sql` creates the database and tables. Primary keys and UNIQUE constraints are declared inline; foreign keys and CHECK constraints are added later with `ALTER TABLE`, after all referenced tables exist. Indexes are created at the end. The script also adds `pending_slot` and `uq_pending_application` with an `ALTER TABLE` statement, matching the existing-database migration. The following is a shortened excerpt from the current script:

```sql
CREATE TABLE pets (
    pet_id          INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
    shelter_id      INT UNSIGNED    NOT NULL,
    breed_id        INT UNSIGNED    NULL,
    nickname        VARCHAR(80)     NOT NULL,
    birth_date      DATE            NULL,
    age_months      INT UNSIGNED    NULL,
    gender          ENUM('male','female','unknown') NOT NULL DEFAULT 'unknown',
    color           VARCHAR(60)     NULL,
    personality     VARCHAR(255)    NULL,
    weight_kg       DECIMAL(5,2)    NULL,
    health_status   ENUM('healthy','treatment','special_care') NOT NULL DEFAULT 'healthy',
    status          ENUM('available','pending','adopted','removed') NOT NULL DEFAULT 'available',
    intake_date     DATE            NOT NULL,
    description     TEXT            NULL,
    photo_url       VARCHAR(255)    NULL,
    created_at      DATETIME        NOT NULL DEFAULT CURRENT_TIMESTAMP,
    updated_at      DATETIME        NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP
) ENGINE=InnoDB;

-- Added after all tables:
ALTER TABLE pets ADD CONSTRAINT fk_pet_shelter FOREIGN KEY (shelter_id)
    REFERENCES shelters (shelter_id) ON DELETE RESTRICT ON UPDATE CASCADE;
ALTER TABLE pets ADD CONSTRAINT fk_pet_breed FOREIGN KEY (breed_id)
    REFERENCES breeds (breed_id) ON DELETE SET NULL ON UPDATE CASCADE;
ALTER TABLE pets ADD CONSTRAINT chk_pet_age CHECK (age_months IS NULL OR age_months < 600);
ALTER TABLE pets ADD CONSTRAINT chk_pet_weight CHECK (weight_kg IS NULL OR weight_kg > 0);
```

In total the schema contains 18 foreign keys and 3 CHECK constraints, all added with `ALTER TABLE`. The 13 tables, 3 views, 4 triggers, 5 procedures, and 3 functions are created by `01` and `02`. Running `01`, then `02`, then `03` from an empty database succeeds. `02` can be re-executed without dropping data because it drops and recreates only its views, triggers, procedures, and functions. Older databases use the two migration scripts in `sql/migrations/`.

## 3.2 DML and the Nine Query Categories

`sql/04_nine_query_types.sql` and the administrator-only web page `sql_queries.php` contain **13 examples** covering all nine required categories. The web page executes a selected example and shows its SQL, row count, and results. All 13 examples were executed during verification with zero query errors.

Table 3-1. SQL query categories and examples

| # | Type | Example |
|---|---|---|
| 1 | Single-table query | List all available female pets. |
| 2a | Join query (INNER) | Available pets with breed, category, and shelter. |
| 2b | Join query (OUTER) | Every pet with its adoption record, including NULL rows. |
| 2c | Join query (SELF) | Pairs of available pets sharing a breed. |
| 3 | Aggregate + GROUP BY + ORDER BY | Pet counts and weight statistics per shelter. |
| 4 | Date and time functions | Age in months, days in shelter, intake month, birth year. |
| 5 | Subquery (non-correlated) | Pets that have never received an application. |
| 6 | Correlated subquery | The longest-waiting pet in each shelter. |
| 7a | Set operation UNION | Adopted pets plus frozen users. |
| 7b | Set operation INTERSECT | Breeds that have both available and adopted pets. |
| 7c | Set operation EXCEPT | Breeds with available pets but no adopted pet. |
| 8 | Multi-table join (5 tables) | Application + applicant + pet + shelter + reviewer. |
| 9 | Division query | Volunteers who have cared for every pet in shelter 1 (double NOT EXISTS). |

The division query uses the bridge table and a nested `NOT EXISTS` pattern:

```sql
SELECT v.full_name AS volunteer
FROM volunteers v
WHERE NOT EXISTS (
    SELECT p.pet_id FROM pets p
    WHERE p.shelter_id = 1
      AND NOT EXISTS (
          SELECT 1 FROM pet_volunteer_assignments a
          WHERE a.pet_id = p.pet_id AND a.volunteer_id = v.volunteer_id
      )
)
ORDER BY v.full_name;
```

# 4. Web Application Implementation

## 4.1 Architecture and Technology Stack

Table 4-1. Technology stack

| Layer | Technology |
|---|---|
| Front end | HTML5, CSS3, JavaScript, Bootstrap 5, Bootstrap Icons. |
| Server | PHP 8.3, PDO with prepared statements, server-rendered pages. |
| Database | MariaDB 10.11 (verified 10.11.20); SQL also supports MySQL 8.0.31+ for the required set operations. |
| Web server | Apache 2.4 in XAMPP; the verification runtime also used PHP's built-in development server. |
| Models | PowerDesigner 16.5 CDM/LDM/PDM files; diagrams in this report were rendered from the current model XML with Graphviz. |

## 4.2 Directory Structure

```text
pet_adoption/
├── index.php                  Pet directory, search, and filters
├── login.php / register.php / logout.php
├── pet_detail.php             Pet details and application form
├── my_applications.php        Own applications, withdrawal, profile
├── sql_queries.php            13 SQL examples with live results
├── admin/
│   ├── dashboard.php          Shelter KPIs, activity chart, review queue
│   ├── pets.php               Pet CRUD, photos, archive/restore
│   ├── applications.php       Application review
│   ├── records.php            Searchable adoption directory
│   ├── followups.php           Follow-up timeline and new visits
│   └── users.php              User administration and freeze/unfreeze
├── includes/
│   ├── db.php                  Connection, session, CSRF, audit helpers
│   ├── account-form.php       Shared login/register form
│   ├── adoption-directory.php Adoption record directory
│   ├── pet-filters.php        Persistent directory filters
│   ├── pet-photos.php         Safe photo upload/cleanup
│   └── portrait.php           Pet/default illustration rendering
└── assets/
    ├── css/                   Page-specific styles and global style
    ├── js/                    Pet manager and user interaction scripts
    └── art/                   Illustrations and pet artwork
```

## 4.3 Key Implementation Details

**Accounts and profiles.** `register.php` validates username, email, full name, password length, and password confirmation; it stores a password hash and creates the user's profile row in the same request. `login.php` verifies the hash, blocks frozen accounts, updates `last_login_at`, and writes an audit entry. The profile form validates lengths, birth date, and the optional `gender` and `housing_type` values. Empty optional ENUM values are converted to `NULL`, so a new user can save a profile without choosing them.

**Pet management.** Administrators can add, edit, view, archive, restore, and delete eligible pets. A pet has one `nickname`; there is no duplicate display name. When a birth date exists, age is derived from it; the numeric `age_months` input is accepted only as an estimate when the birth date is absent. Pet photos are validated as JPG, PNG, or WebP (up to 10 MB and 40 megapixels), stored under `htdocs/uploads/pets/` with random filenames, and represented by `photo_url`. A photo update checks the original photo value so a stale editing form cannot overwrite a newer photo. Archived pets become `removed` and their pending applications are closed with an explanation. The database reference `fk_app_pet_history` prevents deleting a pet that has application history; the application enforces a history-aware delete path.

**Adoption workflow.** The five stored procedures implement the lifecycle. Submission and review use the same lock order and a transaction. A unique partial-style index on the generated `pending_slot` enforces one pending application per user and pet. Approval inserts exactly one adoption record through `sp_review_application`; the application trigger records history and the record trigger marks the pet adopted. Other pending applications are rejected with a shared explanation. Rejection and withdrawal reopen a reserved pet only when no pending application remains. This design survives stale pages and concurrent approvals: the losing reviewer receives a state error instead of creating corrupt data.

**Records and follow-up visits.** `admin/records.php` provides a searchable directory of completed adoptions, including adopter name, date, visit count, and last visit. `admin/followups.php` shows a follow-up timeline and allows a new visit with date, method, condition, and remark. The visit date is constrained to the range from the adoption date to today. These pages use the snapshot fields `pet_id` and `adopter_id` in `adoption_records`, so historical records remain stable.

**Administrator dashboard.** `admin/dashboard.php` aggregates data from the existing tables and the `v_adoption_statistics` view. The shelter selector scopes the KPIs, pet mix, activity events, and the oldest pending applications. The activity chart counts intakes, applications submitted, and completed adoptions on their respective dates; it avoids multiplying counts by joining unrelated event sets. The dashboard has no new tables and no external chart service.

**Security controls.** PDO prepared statements prevent SQL injection. Output escaping uses the shared `e()` helper. CSRF tokens are present on every POST form. The common per-session token is rejected with HTTP 400 when missing or wrong; the action-specific pet, user, and withdrawal tokens are checked with `hash_equals()` and rejected with a message and redirect. Administrator pages use `require_admin()`; applicant pages use the current session user. `audit_logs` records login, registration, profile changes, application submission/withdrawal, review decisions, pet changes, user administration, and follow-up additions. Photo paths are restricted to the application-generated filename pattern before a file is served or deleted.

## 4.4 Challenges and Solutions

- **Relationship modeling.** The original 18 relationships were all one-to-many. The final models add three one-to-one relationships and a direct M:N relationship between pets and volunteers. The bridge entity appears only in the PDM, where it is needed for implementation. The LDM's copied relationship details were removed so the M:N ends do not carry stale join references.
- **Duplicate and competing applications.** A PHP-only check is not safe under concurrency. The final design uses the generated `pending_slot` plus `uq_pending_application`, with the pet row locked first in the submit, review, and withdraw procedures. All state changes happen in one transaction.
- **History versus deletion.** Deleting a pet must not erase the meaning of past applications or adoption records. `fk_app_pet_history` uses RESTRICT, and the application archives, restores, or only deletes unlinked pets. `adoption_records` keeps a pet/adopter snapshot for the follow-up history.
- **Photos and stale forms.** Photo uploads use MIME checks, pixel limits, random names, and cleanup of unused files. A stale pet-edit form carries the original photo value and is rejected if the photo changed while the form was open.
- **Age and duplicate names.** The original `pet_name` duplicated `nickname` and is removed. `age_months` is retained only as the estimate when a birth date is unknown; the interface calculates age from the birth date whenever possible.
- **DBMS differences.** `INTERSECT` and `EXCEPT` require MySQL 8.0.31+ or MariaDB 10.11. The report, README, SQL header, and docs now use those minimum versions. The original PDM target is MySQL 5.0, which lacks model-level CHECK support; CHECK constraints are therefore documented as SQL-only, with the actual count and purpose stated in Section 2.3.
- **Security hardening.** The original forms did not have a common CSRF token. The final application adds a per-session token for the common forms, keeps the action-specific tokens for pet/user/withdraw actions, and adds session cookie flags. Registration and profile updates also write audit entries.

# 5. System Testing and Deployment

## 5.1 Starting the System

1. Start Apache (port 80) and MySQL/MariaDB (port 3306) in XAMPP.
2. Copy `htdocs/` to `C:\xampp\htdocs\pet_adoption\`.
3. Import `sql/01_create_database.sql`, then `02_views_indexes_triggers_procedures.sql`, then `03_sample_data.sql` with phpMyAdmin or the `mysql` client.
4. Open `http://localhost/pet_adoption/index.php`.
5. Use the demo accounts: administrator `admin / admin123`; adopter `linda_chen / 123456`.

Photo uploads also require PHP Fileinfo and a writable `htdocs/uploads/pets/` directory. The README documents the upload and upgrade steps. The database used for verification was started from a portable MariaDB 10.11.20 instance and the application ran with PHP 8.3.38.

## 5.2 Verification Results

Table 5-1. Verification performed on the final system

| Check | What was run | Result |
|---|---|---|
| SQL build | Import 01 → 02 → 03 into a fresh database, then re-run 02 | Pass |
| PHP syntax | `php -l` on every PHP file | Pass |
| Adoption concurrency | `tests/workflow.py`: duplicate submissions, competing approvals, withdrawal/approval races, retries, rollback, frozen applicants, last-rejection reopening | 7/7 groups pass |
| HTTP regression | Public pages; admin pages; CSRF rejection; product create/delete; profile save with empty ENUM fields; application creation; withdrawal token; registration and audit records | 31/31 checks pass |
| SQL gallery | All 13 query examples executed as administrator | 13/13 with results and 0 query errors |
| Sample data | After reset: 16 pets, 6 users, 6 applications | Ready for demo |

The concurrency test uses a disposable random database and two parallel clients. Its seven groups are: ownership/double withdrawal/history; retry and withdrawal racing approval; duplicate submission/retry/multiple applicants; concurrent approval and automatic closure; rollback after a failed record insert; frozen applicant and last-rejection reopening; and submission racing approval. The HTTP regression used the live application and the same PDO/SQL schema; it verified that a request without a CSRF token receives 400 and that a valid token completes the action.

The repository also includes `tests/pet_management.py` and `tests/adopter_journey.py`, which exercise the browser UI with Playwright. They were not executed on this verification host because Playwright was not installed; the SQL/workflow test and the HTTP/screenshot checks above were executed. The browser screenshots in Section 5.3 were captured from the running application.

## 5.3 Screenshots

![Figure 5-1. Home page: pet directory with search, species filters, availability filter, and pet cards.](figures/fig_ui_home.png)

![Figure 5-2. Pet detail and application form for an available pet, shown as a signed-in adopter.](figures/fig_ui_pet_detail.png)

![Figure 5-3. My Applications: status history, review comments, and application details.](figures/fig_ui_my_applications.png)

![Figure 5-4. Administrator dashboard: shelter KPIs, monthly activity, pet mix, review queue, and shelter comparison.](figures/fig_ui_dashboard.png)

![Figure 5-5. Pet management: listing filters, status, age, and administrator actions.](figures/fig_ui_admin_pets.png)

![Figure 5-6. Adoption review queue with applicant profile information and approve/reject actions.](figures/fig_ui_admin_applications.png)

![Figure 5-7. SQL query gallery showing the date/time example and live result rows.](figures/fig_ui_sql_query.png)

# 6. Conclusion and Future Work

The final PawHome database and application satisfy the assignment's main requirements. The data model has 12 logical entities, 13 physical tables, all four requested relationship types, 3 one-to-one relationships, a direct M:N relationship in the LDM, and a bridge table in the PDM. The SQL provides 3 views, 4 triggers, 5 stored procedures, 3 functions, 3 CHECK constraints, and a large index set. The web application supports user management, CRUD for pets, the full application-review-adoption-follow-up lifecycle, a dashboard, a searchable adoption directory, a SQL query gallery, and the required security and audit controls.

The verification shows that the database builds cleanly, the application pages operate, all 13 SQL examples execute, and the concurrency tests pass. The final report also documents the design decisions that were not fully represented before: the corrected 1:1/M:N relationships, the `pending_slot` uniqueness mechanism, the `fk_app_pet_history` deletion policy, the age-estimate rule, and the SQL-versus-PDM CHECK ownership.

Future work could add email or in-app notifications for review results and follow-up reminders, a richer analytics export, an accessible data-export API, scheduled backups, and additional browser-automation coverage. The Playwright suites are already present and can be added to continuous integration once the browser runtime is available.

# Appendix A. SQL Script Inventory

Table A-1. Database scripts and migration files

| File | Contents |
|---|---|
| sql/01_create_database.sql | Database, 13 tables, primary keys, UNIQUE constraints, ALTER-added foreign keys and CHECK constraints, indexes, and pending_slot/uniqueness. |
| sql/02_views_indexes_triggers_procedures.sql | 3 views, 4 triggers, 5 stored procedures, 3 stored functions. |
| sql/03_sample_data.sql | Sample data: 4 shelters, 6 users, 16 pets, 6 applications, and related history/records. |
| sql/04_nine_query_types.sql | The nine query categories with 13 examples. |
| sql/migrations/001_pending.sql | Upgrade an older database with pending_slot and uq_pending_application. |
| sql/migrations/002_pet_history.sql | Replace the old cascading pet reference with fk_app_pet_history RESTRICT. |

# Appendix B. PowerDesigner Models

The source models are `models/PetAdoption.cdm`, `models/PetAdoption.ldm`, and `models/PetAdoption.pdm`, authored in PowerDesigner format. The CDM and LDM contain 12 entities and 17 relationships; the PDM contains 13 tables and 18 references. The PDM's original target DBMS is MySQL 5.0. The executable SQL targets MariaDB 10.11 or MySQL 8.0.31+, which is required for `INTERSECT` and `EXCEPT`.

The three model figures in this report were rendered from the current XML using Graphviz, not copied from an older PowerDesigner screenshot. When opening the LDM in PowerDesigner, enable `Allow n-n relationships` under Model Options if the M:N relationship is not visible; this option is required for displaying many-to-many relationships in an LDM. The PDM retains the resolved bridge table and the physical uniqueness constraints. The report uses the same model state as the scripts: `pet_name` is removed, `age_months` is retained as the birth-date-unknown estimate, and the pending/record constraints are present.
