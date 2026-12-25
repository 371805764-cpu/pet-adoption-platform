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
    COALESCE(TIMESTAMPDIFF(MONTH, p.birth_date, CURDATE()), p.age_months) AS age_months_calc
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
-- Extra indexes are created in 01 so this file can also upgrade existing databases.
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
        -- A single rejection must not reopen a reserved pet with other applicants.
        INSERT INTO application_status_history
            (application_id, old_status, new_status, changed_by, change_note)
        VALUES
            (NEW.application_id, OLD.status, NEW.status, NEW.reviewed_by, LEFT(COALESCE(NULLIF(NEW.review_comment, ''), 'Application rejected'), 255));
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
NOT DETERMINISTIC
NO SQL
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

    DECLARE EXIT HANDLER FOR 1062
    BEGIN
        ROLLBACK;
        SIGNAL SQLSTATE '45000' SET MESSAGE_TEXT = 'You already have a pending application for this pet.';
    END;
    DECLARE EXIT HANDLER FOR SQLEXCEPTION
    BEGIN
        ROLLBACK;
        RESIGNAL;
    END;

    START TRANSACTION;
    -- Use the same first lock for submissions and reviews, including stale forms.
    SELECT status INTO v_pet_status FROM pets WHERE pet_id = p_pet_id FOR UPDATE;
    SELECT status INTO v_user_status FROM users WHERE user_id = p_user_id FOR UPDATE;

    IF v_user_status IS NULL THEN
        SIGNAL SQLSTATE '45000' SET MESSAGE_TEXT = 'User does not exist';
    ELSEIF v_user_status = 'frozen' THEN
        SIGNAL SQLSTATE '45000' SET MESSAGE_TEXT = 'Your account is frozen';
    ELSEIF v_pet_status IS NULL THEN
        SIGNAL SQLSTATE '45000' SET MESSAGE_TEXT = 'Pet does not exist';
    ELSEIF v_pet_status <> 'available' OR EXISTS (
        SELECT 1 FROM adoption_records WHERE pet_id = p_pet_id
    ) THEN
        SIGNAL SQLSTATE '45000' SET MESSAGE_TEXT = 'Pet is not available for adoption';
    ELSE
        INSERT INTO adoption_applications
            (user_id, pet_id, motivation, living_area, status)
        VALUES
            (p_user_id, p_pet_id, p_motivation, p_living_area, 'pending');
        SET p_new_app_id = LAST_INSERT_ID();
    END IF;
    COMMIT;
END//
DELIMITER ;

-- 5.2 Lock the pet before its application. All decisions for a pet serialize here.
DROP PROCEDURE IF EXISTS sp_review_application;
DELIMITER //
CREATE PROCEDURE sp_review_application(
    IN p_application_id INT UNSIGNED,
    IN p_reviewer_id INT UNSIGNED,
    IN p_decision VARCHAR(16),
    IN p_comment VARCHAR(500)
)
BEGIN
    DECLARE v_pet_id INT UNSIGNED;
    DECLARE v_user_id INT UNSIGNED;
    DECLARE v_pet_status, v_status, v_user_status, v_reviewer VARCHAR(20);
    DECLARE v_other INT UNSIGNED;
    DECLARE EXIT HANDLER FOR SQLEXCEPTION
    BEGIN
        ROLLBACK;
        RESIGNAL;
    END;

    START TRANSACTION;
    SELECT pet_id INTO v_pet_id FROM adoption_applications WHERE application_id = p_application_id;
    SELECT status INTO v_pet_status FROM pets WHERE pet_id = v_pet_id FOR UPDATE;
    SELECT user_id, status INTO v_user_id, v_status FROM adoption_applications
        WHERE application_id = p_application_id AND pet_id = v_pet_id FOR UPDATE;
    IF v_status IS NULL OR v_status <> 'pending' THEN
        SIGNAL SQLSTATE '45000' SET MESSAGE_TEXT = 'This application is no longer pending. Refresh the list.';
    END IF;
    IF p_decision IS NULL OR p_decision NOT IN ('approve','reject') THEN
        SIGNAL SQLSTATE '45000' SET MESSAGE_TEXT = 'Please choose a valid review decision.';
    END IF;
    SELECT role INTO v_reviewer FROM users WHERE user_id = p_reviewer_id AND status = 'active' LOCK IN SHARE MODE;
    IF v_reviewer IS NULL OR v_reviewer <> 'admin' THEN
        SIGNAL SQLSTATE '45000' SET MESSAGE_TEXT = 'An active administrator is required.';
    END IF;

    IF p_decision = 'approve' THEN
        SELECT status INTO v_user_status FROM users WHERE user_id = v_user_id FOR UPDATE;
        IF v_user_status IS NULL OR v_user_status <> 'active' THEN
            SIGNAL SQLSTATE '45000' SET MESSAGE_TEXT = 'The applicant account is not active.';
        END IF;
        IF v_pet_status IS NULL OR v_pet_status NOT IN ('available','pending') THEN
            SIGNAL SQLSTATE '45000' SET MESSAGE_TEXT = 'This pet is no longer open for adoption.';
        END IF;
        UPDATE adoption_applications SET status='approved', reviewed_by=p_reviewer_id,
            reviewed_at=NOW(), review_comment=p_comment WHERE application_id=p_application_id;

        -- The existing record trigger marks the pet adopted. A conflict rolls back everything.
        INSERT INTO adoption_records (application_id, pet_id, adopter_id, adoption_date, notes)
            VALUES (p_application_id, v_pet_id, v_user_id, CURDATE(), p_comment);

        UPDATE adoption_applications SET status='rejected', reviewed_by=p_reviewer_id,
            reviewed_at=NOW(), review_comment='This pet was adopted by another applicant.'
            WHERE pet_id=v_pet_id AND status='pending';
    ELSE
        UPDATE adoption_applications SET status='rejected', reviewed_by=p_reviewer_id,
            reviewed_at=NOW(), review_comment=p_comment WHERE application_id=p_application_id;
        IF v_pet_status = 'pending' THEN
            SELECT application_id INTO v_other FROM adoption_applications
                WHERE pet_id=v_pet_id AND status='pending' LIMIT 1 FOR UPDATE;
            IF v_other IS NULL THEN
                UPDATE pets SET status='available' WHERE pet_id=v_pet_id;
            END IF;
        END IF;
    END IF;
    COMMIT;
END//
DELIMITER ;

-- Preserve the original three-argument entry point for existing clients.
DROP PROCEDURE IF EXISTS sp_approve_application;
DELIMITER //
CREATE PROCEDURE sp_approve_application(
    IN p_application_id INT UNSIGNED, IN p_reviewer_id INT UNSIGNED, IN p_comment VARCHAR(500)
)
BEGIN
    CALL sp_review_application(p_application_id, p_reviewer_id, 'approve', p_comment);
END//
DELIMITER ;

-- 5.3 Use the same lock order as reviews, then check ownership and state atomically.
DROP PROCEDURE IF EXISTS sp_withdraw_application;
DELIMITER //
CREATE PROCEDURE sp_withdraw_application(
    IN p_application_id INT UNSIGNED,
    IN p_user_id INT UNSIGNED
)
BEGIN
    DECLARE v_pet_id, v_other INT UNSIGNED;
    DECLARE v_pet_status VARCHAR(20);
    DECLARE EXIT HANDLER FOR SQLEXCEPTION
    BEGIN
        ROLLBACK;
        RESIGNAL;
    END;

    START TRANSACTION;
    SELECT pet_id INTO v_pet_id FROM adoption_applications
        WHERE application_id=p_application_id AND user_id=p_user_id;
    SELECT status INTO v_pet_status FROM pets WHERE pet_id=v_pet_id FOR UPDATE;

    UPDATE adoption_applications SET status='withdrawn'
        WHERE application_id=p_application_id AND user_id=p_user_id
          AND pet_id=v_pet_id AND status='pending';
    IF ROW_COUNT() <> 1 THEN
        SIGNAL SQLSTATE '45000' SET MESSAGE_TEXT = 'Only your own pending applications can be withdrawn.';
    END IF;

    INSERT INTO application_status_history
        (application_id, old_status, new_status, changed_by, change_note)
        VALUES (p_application_id, 'pending', 'withdrawn', p_user_id, 'Withdrawn by applicant');

    IF v_pet_status = 'pending' THEN
        SELECT application_id INTO v_other FROM adoption_applications
            WHERE pet_id=v_pet_id AND status='pending' LIMIT 1 FOR UPDATE;
        IF v_other IS NULL THEN
            UPDATE pets SET status='available' WHERE pet_id=v_pet_id;
        END IF;
    END IF;
    COMMIT;
END//
DELIMITER ;

-- 5.4 Add a follow-up visit for an adoption record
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
    DECLARE v_adopted_on DATE;
    SELECT adoption_date INTO v_adopted_on FROM adoption_records WHERE record_id = p_record_id;
    IF v_adopted_on IS NULL OR p_visit_date IS NULL OR p_visit_date < v_adopted_on OR p_visit_date > CURDATE() THEN
        SIGNAL SQLSTATE '45000' SET MESSAGE_TEXT = 'Visit date must be between adoption and today.';
    END IF;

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
