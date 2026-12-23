-- =====================================================================
-- Pet Adoption Platform - Views, Indexes, Triggers, Procedures, Functions
-- =====================================================================
USE pet_adoption;

-- ---------------------------------------------------------------------
-- 1. VIEWS
-- ---------------------------------------------------------------------

-- v_pet_details : everything a visitor needs to see about an available pet
DROP VIEW IF EXISTS v_pet_details;
CREATE VIEW v_pet_details AS
SELECT
    p.pet_id,
    p.nickname,
    p.gender,
    p.color,
    p.personality,
    p.health_status,
    p.status,
    p.intake_date,
    p.description,
    p.photo_url,
    c.category_name,
    b.breed_name,
    s.name AS shelter_name,
    s.city AS shelter_city,
    TIMESTAMPDIFF(MONTH, p.birth_date, CURDATE()) AS age_months_calc
FROM pets p
LEFT JOIN breeds b          ON b.breed_id = p.breed_id
LEFT JOIN pet_categories c  ON c.category_id = b.category_id
LEFT JOIN shelters s        ON s.shelter_id = p.shelter_id;

-- v_application_summary : application joined with user / pet / reviewer
DROP VIEW IF EXISTS v_application_summary;
CREATE VIEW v_application_summary AS
SELECT
    a.application_id,
    a.status,
    a.motivation,
    a.submitted_at,
    a.reviewed_at,
    a.review_comment,
    u.user_id,
    u.username,
    u.full_name AS applicant_name,
    p.pet_id,
    p.nickname AS pet_nickname,
    r.username AS reviewer_name
FROM adoption_applications a
JOIN users u ON u.user_id = a.user_id
JOIN pets p  ON p.pet_id = a.pet_id
LEFT JOIN users r ON r.user_id = a.reviewed_by;

-- ---------------------------------------------------------------------
-- 2. INDEXES (on non-PK / non-FK columns where useful)
-- ---------------------------------------------------------------------
CREATE INDEX idx_users_created      ON users (created_at);
CREATE INDEX idx_pets_intake        ON pets (intake_date);
CREATE INDEX idx_pets_nickname      ON pets (nickname);
CREATE INDEX idx_visits_date        ON follow_up_visits (visit_date);

-- ---------------------------------------------------------------------
-- 3. TRIGGERS
-- ---------------------------------------------------------------------

-- 3.1 When an application is approved -> pet becomes "pending"
DROP TRIGGER IF EXISTS trg_app_approved_set_pet_pending;
DELIMITER //
CREATE TRIGGER trg_app_approved_set_pet_pending
AFTER UPDATE ON adoption_applications
FOR EACH ROW
BEGIN
    IF NEW.status = 'approved' AND OLD.status <> 'approved' THEN
        UPDATE pets
           SET status = 'pending'
         WHERE pet_id = NEW.pet_id;
        INSERT INTO application_status_history
            (application_id, old_status, new_status, changed_by, change_note)
        VALUES
            (NEW.application_id, OLD.status, NEW.status, NEW.reviewed_by, 'Application approved');
    ELSEIF NEW.status = 'rejected' AND OLD.status <> 'rejected' THEN
        UPDATE pets
           SET status = 'available'
         WHERE pet_id = NEW.pet_id
           AND status = 'pending';
        INSERT INTO application_status_history
            (application_id, old_status, new_status, changed_by, change_note)
        VALUES
            (NEW.application_id, OLD.status, NEW.status, NEW.reviewed_by, 'Application rejected');
    END IF;
END//
DELIMITER ;

-- 3.2 When an adoption_record is inserted -> pet becomes "adopted"
DROP TRIGGER IF EXISTS trg_record_inserted_mark_adopted;
DELIMITER //
CREATE TRIGGER trg_record_inserted_mark_adopted
AFTER INSERT ON adoption_records
FOR EACH ROW
BEGIN
    UPDATE pets
       SET status = 'adopted'
     WHERE pet_id = NEW.pet_id;
END//
DELIMITER ;

-- 3.3 Before update on users: record freeze timestamp when status -> frozen
DROP TRIGGER IF EXISTS trg_user_freeze_timestamp;
DELIMITER //
CREATE TRIGGER trg_user_freeze_timestamp
BEFORE UPDATE ON users
FOR EACH ROW
BEGIN
    IF NEW.status = 'frozen' AND OLD.status <> 'frozen' THEN
        SET NEW.frozen_at = NOW();
    END IF;
    IF NEW.status = 'active' AND OLD.status = 'frozen' THEN
        SET NEW.frozen_at = NULL;
        SET NEW.frozen_reason = NULL;
    END IF;
END//
DELIMITER ;

-- 3.4 Before update on adoption_applications: record reviewer + reviewed_at
DROP TRIGGER IF EXISTS trg_app_review_timestamp;
DELIMITER //
CREATE TRIGGER trg_app_review_timestamp
BEFORE UPDATE ON adoption_applications
FOR EACH ROW
BEGIN
    IF NEW.status <> OLD.status
       AND NEW.status IN ('approved','rejected')
       AND NEW.reviewed_at IS NULL THEN
        SET NEW.reviewed_at = NOW();
    END IF;
END//
DELIMITER ;

-- ---------------------------------------------------------------------
-- 4. STORED FUNCTIONS
-- ---------------------------------------------------------------------

-- 4.1 Number of adoptable pets currently in a shelter
DROP FUNCTION IF EXISTS fn_shelter_available_pets;
DELIMITER //
CREATE FUNCTION fn_shelter_available_pets(p_shelter_id INT UNSIGNED)
RETURNS INT
DETERMINISTIC
READS SQL DATA
BEGIN
    DECLARE c INT DEFAULT 0;
    SELECT COUNT(*) INTO c
      FROM pets
     WHERE shelter_id = p_shelter_id
       AND status = 'available';
    RETURN c;
END//
DELIMITER ;

-- 4.2 Age in months given a birth date
DROP FUNCTION IF EXISTS fn_age_months;
DELIMITER //
CREATE FUNCTION fn_age_months(p_birth_date DATE)
RETURNS INT
DETERMINISTIC
BEGIN
    RETURN TIMESTAMPDIFF(MONTH, p_birth_date, CURDATE());
END//
DELIMITER ;

-- 4.3 Is a pet currently adoptable? (1 / 0)
DROP FUNCTION IF EXISTS fn_pet_is_adoptable;
DELIMITER //
CREATE FUNCTION fn_pet_is_adoptable(p_pet_id INT UNSIGNED)
RETURNS TINYINT(1)
DETERMINISTIC
READS SQL DATA
BEGIN
    DECLARE st VARCHAR(20);
    SELECT status INTO st FROM pets WHERE pet_id = p_pet_id;
    RETURN (st = 'available');
END//
DELIMITER ;

-- ---------------------------------------------------------------------
-- 5. STORED PROCEDURES
-- ---------------------------------------------------------------------

-- 5.1 Submit an adoption application (validates user/pet status)
DROP PROCEDURE IF EXISTS sp_submit_application;
DELIMITER //
CREATE PROCEDURE sp_submit_application(
    IN  p_user_id     INT UNSIGNED,
    IN  p_pet_id       INT UNSIGNED,
    IN  p_motivation   TEXT,
    IN  p_living_area  VARCHAR(80),
    OUT p_new_app_id   INT UNSIGNED
)
BEGIN
    DECLARE v_user_status VARCHAR(20);
    DECLARE v_pet_status  VARCHAR(20);

    SELECT status INTO v_user_status FROM users WHERE user_id = p_user_id;
    SELECT status INTO v_pet_status  FROM pets  WHERE pet_id  = p_pet_id;

    IF v_user_status IS NULL THEN
        SIGNAL SQLSTATE '45000' SET MESSAGE_TEXT = 'User does not exist';
    ELSEIF v_user_status = 'frozen' THEN
        SIGNAL SQLSTATE '45000' SET MESSAGE_TEXT = 'Your account is frozen';
    ELSEIF v_pet_status IS NULL THEN
        SIGNAL SQLSTATE '45000' SET MESSAGE_TEXT = 'Pet does not exist';
    ELSEIF v_pet_status <> 'available' THEN
        SIGNAL SQLSTATE '45000' SET MESSAGE_TEXT = 'Pet is not available for adoption';
    ELSE
        INSERT INTO adoption_applications
            (user_id, pet_id, motivation, living_area, status)
        VALUES
            (p_user_id, p_pet_id, p_motivation, p_living_area, 'pending');
        SET p_new_app_id = LAST_INSERT_ID();
    END IF;
END//
DELIMITER ;

-- 5.2 Approve an application -> creates the adoption record
DROP PROCEDURE IF EXISTS sp_approve_application;
DELIMITER //
CREATE PROCEDURE sp_approve_application(
    IN p_application_id INT UNSIGNED,
    IN p_reviewer_id     INT UNSIGNED,
    IN p_comment         VARCHAR(500)
)
BEGIN
    DECLARE v_pet_id   INT UNSIGNED;
    DECLARE v_user_id  INT UNSIGNED;

    SELECT pet_id, user_id INTO v_pet_id, v_user_id
      FROM adoption_applications
     WHERE application_id = p_application_id;

    UPDATE adoption_applications
       SET status = 'approved',
           reviewed_by = p_reviewer_id,
           review_comment = p_comment,
           reviewed_at = NOW()
     WHERE application_id = p_application_id;

    INSERT INTO adoption_records
        (application_id, pet_id, adopter_id, adoption_date, notes)
    VALUES
        (p_application_id, v_pet_id, v_user_id, CURDATE(), p_comment);
END//
DELIMITER ;

-- 5.3 Add a follow-up visit for an adoption record
DROP PROCEDURE IF EXISTS sp_add_follow_up;
DELIMITER //
CREATE PROCEDURE sp_add_follow_up(
    IN p_record_id     INT UNSIGNED,
    IN p_visit_date    DATE,
    IN p_method        VARCHAR(20),
    IN p_condition     VARCHAR(20),
    IN p_remark        TEXT,
    IN p_recorded_by   INT UNSIGNED
)
BEGIN
    INSERT INTO follow_up_visits
        (record_id, visit_date, visit_method, pet_condition, remark, recorded_by)
    VALUES
        (p_record_id, p_visit_date, p_method, p_condition, p_remark, p_recorded_by);
END//
DELIMITER ;

-- ---------------------------------------------------------------------
-- 6. VIEW FOR REPORTING
-- ---------------------------------------------------------------------
DROP VIEW IF EXISTS v_adoption_statistics;
CREATE VIEW v_adoption_statistics AS
SELECT
    s.shelter_id,
    s.name AS shelter_name,
    COUNT(DISTINCT p.pet_id) AS total_pets,
    SUM(CASE WHEN p.status = 'available' THEN 1 ELSE 0 END) AS available_pets,
    SUM(CASE WHEN p.status = 'adopted'  THEN 1 ELSE 0 END) AS adopted_pets,
    (SELECT COUNT(*)
       FROM adoption_applications a
       JOIN pets pp ON pp.pet_id = a.pet_id
      WHERE pp.shelter_id = s.shelter_id) AS total_applications
FROM shelters s
LEFT JOIN pets p ON p.shelter_id = s.shelter_id
GROUP BY s.shelter_id, s.name;
