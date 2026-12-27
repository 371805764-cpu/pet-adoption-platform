-- =====================================================================
-- Pet Adoption Platform  -  Database Creation Script
-- Database System Final Assignment
-- Target DBMS : MySQL 8.0.31+ / MariaDB 10.11 (INTERSECT/EXCEPT need MySQL 8.0.31+)
-- Encoding    : UTF-8
-- =====================================================================

DROP DATABASE IF EXISTS pet_adoption;
CREATE DATABASE pet_adoption
    DEFAULT CHARACTER SET utf8mb4
    DEFAULT COLLATE utf8mb4_general_ci;

USE pet_adoption;

-- Primary keys and UNIQUE constraints are declared inline in CREATE TABLE.
-- Foreign keys and CHECK constraints are added with ALTER TABLE after all tables.

-- =====================================================================
-- 1. shelters  (Shelters / rescue organisations)   -- 1 : N -> pets, volunteers
-- =====================================================================
CREATE TABLE shelters (
    shelter_id      INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
    name            VARCHAR(120)    NOT NULL,
    address         VARCHAR(255)    NOT NULL,
    city            VARCHAR(80)     NOT NULL,
    province        VARCHAR(80)     NOT NULL,
    contact_phone   VARCHAR(30)     NOT NULL,
    contact_email   VARCHAR(120)    NOT NULL,
    capacity        INT UNSIGNED    NOT NULL DEFAULT 50,
    established_at  DATE            NULL,
    created_at      DATETIME        NOT NULL DEFAULT CURRENT_TIMESTAMP,
    CONSTRAINT uq_shelter_name UNIQUE (name)
) ENGINE=InnoDB;

-- =====================================================================
-- 2. users  (All system users - admin / normal)     -- 1 : 1 -> user_profiles
-- =====================================================================
CREATE TABLE users (
    user_id         INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
    username        VARCHAR(50)     NOT NULL,
    password_hash   VARCHAR(255)    NOT NULL,
    email           VARCHAR(120)    NOT NULL,
    full_name       VARCHAR(100)    NOT NULL,
    role            ENUM('admin','user') NOT NULL DEFAULT 'user',
    status          ENUM('active','frozen') NOT NULL DEFAULT 'active',
    frozen_reason   VARCHAR(255)    NULL,
    frozen_at       DATETIME        NULL,
    last_login_at   DATETIME        NULL,
    created_at      DATETIME        NOT NULL DEFAULT CURRENT_TIMESTAMP,
    CONSTRAINT uq_username UNIQUE (username),
    CONSTRAINT uq_email    UNIQUE (email)
) ENGINE=InnoDB;

CREATE INDEX idx_users_role_status ON users (role, status);

-- =====================================================================
-- 3. user_profiles  (Applicant personal details)    -- 1 : 1 -> users
-- =====================================================================
CREATE TABLE user_profiles (
    profile_id      INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
    user_id         INT UNSIGNED    NOT NULL,
    gender          ENUM('male','female','other') NULL,
    birth_date      DATE            NULL,
    province        VARCHAR(80)     NULL,
    city            VARCHAR(80)     NULL,
    district        VARCHAR(80)     NULL,
    phone           VARCHAR(30)     NULL,
    occupation      VARCHAR(80)     NULL,
    housing_type    ENUM('apartment','house','dormitory','other') NULL,
    has_other_pets  TINYINT(1)      NOT NULL DEFAULT 0,
    update_time     DATETIME        NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
    CONSTRAINT uq_profile_user UNIQUE (user_id)
) ENGINE=InnoDB;

-- =====================================================================
-- 4. pet_categories  (High level categories)        -- 1 : N -> breeds
-- =====================================================================
CREATE TABLE pet_categories (
    category_id     INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
    category_name   VARCHAR(60)     NOT NULL,
    description     VARCHAR(255)    NULL,
    CONSTRAINT uq_category_name UNIQUE (category_name)
) ENGINE=InnoDB;

-- =====================================================================
-- 5. breeds  (Specific breeds under a category)     -- N : 1 -> pet_categories
-- =====================================================================
CREATE TABLE breeds (
    breed_id        INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
    category_id     INT UNSIGNED    NOT NULL,
    breed_name      VARCHAR(80)     NOT NULL,
    size_class      ENUM('small','medium','large') NULL,
    CONSTRAINT uq_breed UNIQUE (category_id, breed_name)
) ENGINE=InnoDB;

-- =====================================================================
-- 6. pets  (Core entity)                            -- N : 1 -> shelters, breeds
-- =====================================================================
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

CREATE INDEX idx_pets_status        ON pets (status);
CREATE INDEX idx_pets_shelter       ON pets (shelter_id, status);
CREATE INDEX idx_pets_breed         ON pets (breed_id);
CREATE INDEX idx_pets_gender_status ON pets (gender, status);

-- =====================================================================
-- 7. adoption_applications  (A user applies to adopt a pet)  -- N:1 users, N:1 pets
-- =====================================================================
CREATE TABLE adoption_applications (
    application_id  INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
    user_id         INT UNSIGNED    NOT NULL,
    pet_id          INT UNSIGNED    NOT NULL,
    motivation      TEXT            NOT NULL,
    living_area     VARCHAR(80)     NULL,
    status          ENUM('pending','approved','rejected','withdrawn') NOT NULL DEFAULT 'pending',
    reviewed_by     INT UNSIGNED    NULL,
    review_comment  VARCHAR(500)    NULL,
    reviewed_at     DATETIME        NULL,
    submitted_at    DATETIME        NOT NULL DEFAULT CURRENT_TIMESTAMP
) ENGINE=InnoDB;

CREATE INDEX idx_app_status        ON adoption_applications (status);
CREATE INDEX idx_app_pet           ON adoption_applications (pet_id, status);
CREATE INDEX idx_app_user          ON adoption_applications (user_id, submitted_at);
CREATE INDEX idx_app_submitted     ON adoption_applications (submitted_at);

-- =====================================================================
-- 8. application_status_history  (Status change audit trail for an application)
-- =====================================================================
CREATE TABLE application_status_history (
    history_id      INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
    application_id  INT UNSIGNED    NOT NULL,
    old_status      VARCHAR(20)     NULL,
    new_status      VARCHAR(20)     NOT NULL,
    changed_by      INT UNSIGNED    NULL,
    change_note     VARCHAR(255)    NULL,
    changed_at      DATETIME        NOT NULL DEFAULT CURRENT_TIMESTAMP
) ENGINE=InnoDB;

CREATE INDEX idx_hist_app ON application_status_history (application_id, changed_at);

-- =====================================================================
-- 9. adoption_records  (Finalised adoption, 1 : 1 with an approved application)
--    pet_id and adopter_id are intentionally kept as a snapshot of the approved application.
-- =====================================================================
CREATE TABLE adoption_records (
    record_id       INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
    application_id  INT UNSIGNED    NOT NULL,
    pet_id          INT UNSIGNED    NOT NULL,
    adopter_id      INT UNSIGNED    NOT NULL,
    adoption_date   DATE            NOT NULL,
    agreement_file  VARCHAR(255)    NULL,
    notes           VARCHAR(500)    NULL,
    created_at      DATETIME        NOT NULL DEFAULT CURRENT_TIMESTAMP,
    CONSTRAINT uq_record_application UNIQUE (application_id),
    CONSTRAINT uq_record_pet UNIQUE (pet_id)
) ENGINE=InnoDB;

-- =====================================================================
-- 10. follow_up_visits  (Post-adoption follow-up records)  -- N : 1 -> adoption_records
-- =====================================================================
CREATE TABLE follow_up_visits (
    visit_id        INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
    record_id       INT UNSIGNED    NOT NULL,
    visit_date      DATE            NOT NULL,
    visit_method    ENUM('phone','home','video','other') NOT NULL DEFAULT 'phone',
    pet_condition   ENUM('excellent','good','fair','poor') NOT NULL,
    remark          TEXT            NULL,
    recorded_by     INT UNSIGNED    NULL,
    created_at      DATETIME        NOT NULL DEFAULT CURRENT_TIMESTAMP
) ENGINE=InnoDB;

CREATE INDEX idx_visit_record ON follow_up_visits (record_id, visit_date);

-- =====================================================================
-- 11. volunteers  (People who help at shelters)     -- N : 1 -> shelters
-- =====================================================================
CREATE TABLE volunteers (
    volunteer_id    INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
    shelter_id      INT UNSIGNED    NULL,
    full_name       VARCHAR(100)    NOT NULL,
    phone           VARCHAR(30)     NOT NULL,
    email           VARCHAR(120)    NULL,
    joined_at       DATE            NOT NULL,
    status          ENUM('active','inactive') NOT NULL DEFAULT 'active'
) ENGINE=InnoDB;

-- =====================================================================
-- 12. pet_volunteer_assignments  (M : N junction between pets and volunteers)
-- =====================================================================
CREATE TABLE pet_volunteer_assignments (
    pet_id          INT UNSIGNED    NOT NULL,
    volunteer_id    INT UNSIGNED    NOT NULL,
    role            VARCHAR(60)     NOT NULL DEFAULT 'caretaker',
    assigned_at     DATE            NOT NULL,
    PRIMARY KEY (pet_id, volunteer_id)
) ENGINE=InnoDB;

-- =====================================================================
-- 13. audit_logs  (Generic activity log)
-- =====================================================================
CREATE TABLE audit_logs (
    log_id          INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
    user_id         INT UNSIGNED    NULL,
    action          VARCHAR(80)     NOT NULL,
    entity_type     VARCHAR(60)     NULL,
    entity_id       INT UNSIGNED    NULL,
    detail          VARCHAR(500)    NULL,
    ip_address      VARCHAR(45)     NULL,
    created_at      DATETIME        NOT NULL DEFAULT CURRENT_TIMESTAMP
) ENGINE=InnoDB;

CREATE INDEX idx_log_created ON audit_logs (created_at);
CREATE INDEX idx_log_user    ON audit_logs (user_id, created_at);

-- 2. INDEXES (on non-PK / non-FK columns where useful)
-- ---------------------------------------------------------------------
CREATE INDEX idx_users_created      ON users (created_at);
CREATE INDEX idx_pets_intake        ON pets (intake_date);
CREATE INDEX idx_pets_nickname      ON pets (nickname);
CREATE INDEX idx_visits_date        ON follow_up_visits (visit_date);

-- Only pending rows occupy a unique slot. NULL permits unlimited closed history.
ALTER TABLE adoption_applications
    ADD COLUMN pending_slot TINYINT GENERATED ALWAYS AS
        (CASE WHEN status = 'pending' THEN 1 ELSE NULL END) VIRTUAL,
    ADD CONSTRAINT uq_pending_application UNIQUE (user_id, pet_id, pending_slot);

-- =====================================================================
-- 15. FOREIGN KEYS AND CHECK CONSTRAINTS ADDED WITH ALTER TABLE
-- =====================================================================
ALTER TABLE shelters ADD CONSTRAINT chk_shelter_capacity CHECK (capacity > 0);
ALTER TABLE user_profiles ADD CONSTRAINT fk_profile_user FOREIGN KEY (user_id) REFERENCES users (user_id) ON DELETE CASCADE ON UPDATE CASCADE;
ALTER TABLE breeds ADD CONSTRAINT fk_breed_category FOREIGN KEY (category_id) REFERENCES pet_categories (category_id) ON DELETE RESTRICT ON UPDATE CASCADE;
ALTER TABLE pets ADD CONSTRAINT fk_pet_shelter FOREIGN KEY (shelter_id) REFERENCES shelters (shelter_id) ON DELETE RESTRICT ON UPDATE CASCADE;
ALTER TABLE pets ADD CONSTRAINT fk_pet_breed FOREIGN KEY (breed_id) REFERENCES breeds (breed_id) ON DELETE SET NULL ON UPDATE CASCADE;
ALTER TABLE pets ADD CONSTRAINT chk_pet_age CHECK (age_months IS NULL OR age_months < 600);
ALTER TABLE pets ADD CONSTRAINT chk_pet_weight CHECK (weight_kg IS NULL OR weight_kg > 0);
ALTER TABLE adoption_applications ADD CONSTRAINT fk_app_user FOREIGN KEY (user_id) REFERENCES users (user_id) ON DELETE CASCADE ON UPDATE CASCADE;
ALTER TABLE adoption_applications ADD CONSTRAINT fk_app_pet_history FOREIGN KEY (pet_id) REFERENCES pets (pet_id) ON DELETE RESTRICT ON UPDATE CASCADE;
ALTER TABLE adoption_applications ADD CONSTRAINT fk_app_reviewer FOREIGN KEY (reviewed_by) REFERENCES users (user_id) ON DELETE SET NULL ON UPDATE CASCADE;
ALTER TABLE application_status_history ADD CONSTRAINT fk_hist_app FOREIGN KEY (application_id) REFERENCES adoption_applications (application_id) ON DELETE CASCADE ON UPDATE CASCADE;
ALTER TABLE application_status_history ADD CONSTRAINT fk_hist_changer FOREIGN KEY (changed_by) REFERENCES users (user_id) ON DELETE SET NULL ON UPDATE CASCADE;
ALTER TABLE adoption_records ADD CONSTRAINT fk_record_app FOREIGN KEY (application_id) REFERENCES adoption_applications (application_id) ON DELETE RESTRICT ON UPDATE CASCADE;
ALTER TABLE adoption_records ADD CONSTRAINT fk_record_pet FOREIGN KEY (pet_id) REFERENCES pets (pet_id) ON DELETE RESTRICT ON UPDATE CASCADE;
ALTER TABLE adoption_records ADD CONSTRAINT fk_record_adopter FOREIGN KEY (adopter_id) REFERENCES users (user_id) ON DELETE RESTRICT ON UPDATE CASCADE;
ALTER TABLE follow_up_visits ADD CONSTRAINT fk_visit_record FOREIGN KEY (record_id) REFERENCES adoption_records (record_id) ON DELETE CASCADE ON UPDATE CASCADE;
ALTER TABLE follow_up_visits ADD CONSTRAINT fk_visit_recorder FOREIGN KEY (recorded_by) REFERENCES users (user_id) ON DELETE SET NULL ON UPDATE CASCADE;
ALTER TABLE volunteers ADD CONSTRAINT fk_vol_shelter FOREIGN KEY (shelter_id) REFERENCES shelters (shelter_id) ON DELETE SET NULL ON UPDATE CASCADE;
ALTER TABLE pet_volunteer_assignments ADD CONSTRAINT fk_pva_pet FOREIGN KEY (pet_id) REFERENCES pets (pet_id) ON DELETE CASCADE ON UPDATE CASCADE;
ALTER TABLE pet_volunteer_assignments ADD CONSTRAINT fk_pva_vol FOREIGN KEY (volunteer_id) REFERENCES volunteers (volunteer_id) ON DELETE CASCADE ON UPDATE CASCADE;
ALTER TABLE audit_logs ADD CONSTRAINT fk_log_user FOREIGN KEY (user_id) REFERENCES users (user_id) ON DELETE SET NULL ON UPDATE CASCADE;
