-- =====================================================================
-- Pet Adoption Platform - The 9 required SQL query types
-- One query per category, as required by the grading rubric.
-- =====================================================================
USE pet_adoption;

-- ---------------------------------------------------------------------
-- Q1. Single-table query
--     List all female pets that are currently available for adoption.
-- ---------------------------------------------------------------------
SELECT pet_id, nickname, gender, color, status
FROM pets
WHERE status = 'available'
  AND gender = 'female'
ORDER BY nickname;

-- ---------------------------------------------------------------------
-- Q2. Join query (INNER / OUTER / SELF)
--     Q2a INNER JOIN: pet + its breed + category + shelter
-- ---------------------------------------------------------------------
SELECT p.pet_id, p.nickname, b.breed_name, c.category_name, s.name AS shelter
FROM pets p
INNER JOIN breeds b         ON b.breed_id = p.breed_id
INNER JOIN pet_categories c ON c.category_id = b.category_id
INNER JOIN shelters s       ON s.shelter_id = p.shelter_id
WHERE p.status = 'available'
ORDER BY p.pet_id;

--     Q2b LEFT OUTER JOIN: show every pet even if it has no adoption record
SELECT p.pet_id, p.nickname, r.record_id, r.adoption_date
FROM pets p
LEFT JOIN adoption_records r ON r.pet_id = p.pet_id
ORDER BY p.pet_id;

--     Q2c SELF JOIN: pairs of pets of the same breed that are both available
SELECT a.nickname AS pet_a, b.nickname AS pet_b, br.breed_name
FROM pets a
JOIN pets b   ON a.breed_id = b.breed_id AND a.pet_id < b.pet_id
JOIN breeds br ON br.breed_id = a.breed_id
WHERE a.status = 'available' AND b.status = 'available'
ORDER BY br.breed_name, a.nickname;

-- ---------------------------------------------------------------------
-- Q3. Aggregate functions with GROUP BY and ORDER BY
--     How many pets does each shelter have, and how many are available/adopted?
-- ---------------------------------------------------------------------
SELECT s.name AS shelter,
       COUNT(p.pet_id) AS total_pets,
       SUM(CASE WHEN p.status = 'available' THEN 1 ELSE 0 END) AS available,
       SUM(CASE WHEN p.status = 'adopted'   THEN 1 ELSE 0 END) AS adopted,
       MIN(p.weight_kg) AS min_weight,
       MAX(p.weight_kg) AS max_weight,
       ROUND(AVG(p.weight_kg), 2) AS avg_weight
FROM shelters s
LEFT JOIN pets p ON p.shelter_id = s.shelter_id
GROUP BY s.shelter_id, s.name
ORDER BY total_pets DESC, shelter;

-- ---------------------------------------------------------------------
-- Q4. Date and time functions
--     List pets and their age in months, plus how long they have been in shelter.
-- ---------------------------------------------------------------------
SELECT nickname,
       birth_date,
       TIMESTAMPDIFF(MONTH, birth_date, CURDATE()) AS age_months,
       intake_date,
       DATEDIFF(CURDATE(), intake_date) AS days_in_shelter,
       DATE_FORMAT(intake_date, '%Y-%m') AS intake_month,
       YEAR(birth_date) AS birth_year
FROM pets
WHERE status = 'available'
ORDER BY age_months DESC;

-- ---------------------------------------------------------------------
-- Q5. Subquery (non-correlated)
--     Which pets have never had an adoption application?
-- ---------------------------------------------------------------------
SELECT pet_id, nickname, status
FROM pets
WHERE pet_id NOT IN (
    SELECT DISTINCT pet_id FROM adoption_applications
)
ORDER BY pet_id;

-- ---------------------------------------------------------------------
-- Q6. Correlated subquery
--     For each shelter, find the pet that has been waiting the longest.
-- ---------------------------------------------------------------------
SELECT p.nickname, p.intake_date, s.name AS shelter
FROM pets p
JOIN shelters s ON s.shelter_id = p.shelter_id
WHERE p.intake_date = (
    SELECT MIN(p2.intake_date)
    FROM pets p2
    WHERE p2.shelter_id = p.shelter_id
)
ORDER BY s.name;

-- ---------------------------------------------------------------------
-- Q7. Set operations (UNION, INTERSECT, EXCEPT)
--     Q7a UNION: pets that are already adopted  +  users who are frozen
-- ---------------------------------------------------------------------
SELECT 'adopted pet' AS kind, p.nickname AS name, NULL AS extra
FROM pets p WHERE p.status = 'adopted'
UNION
SELECT 'frozen user' AS kind, u.username AS name, u.frozen_reason AS extra
FROM users u WHERE u.status = 'frozen';

--     Q7b UNION ALL with ordering: list all names (pets + shelters)
--     Q7c INTERSECT: breeds that have BOTH an available pet and an adopted pet
SELECT b.breed_name FROM breeds b
JOIN pets p1 ON p1.breed_id = b.breed_id AND p1.status = 'available'
INTERSECT
SELECT b.breed_name FROM breeds b
JOIN pets p2 ON p2.breed_id = b.breed_id AND p2.status = 'adopted';

--     Q7d EXCEPT: breeds that have an available pet but never an adopted pet
SELECT b.breed_name FROM breeds b
JOIN pets p1 ON p1.breed_id = b.breed_id AND p1.status = 'available'
EXCEPT
SELECT b.breed_name FROM breeds b
JOIN pets p2 ON p2.breed_id = b.breed_id AND p2.status = 'adopted';

-- ---------------------------------------------------------------------
-- Q8. Multi-table join query (5 tables)
--     Full application trace: application + applicant + pet + shelter + reviewer
-- ---------------------------------------------------------------------
SELECT a.application_id,
       u.username   AS applicant,
       p.nickname   AS pet,
       s.name       AS shelter,
       a.status,
       a.submitted_at,
       r.username   AS reviewed_by
FROM adoption_applications a
JOIN users u    ON u.user_id = a.user_id
JOIN pets p     ON p.pet_id = a.pet_id
JOIN shelters s ON s.shelter_id = p.shelter_id
LEFT JOIN users r ON r.user_id = a.reviewed_by
ORDER BY a.application_id;

-- ---------------------------------------------------------------------
-- Q9. Division query
--     Find volunteers who have cared for EVERY pet that belongs to shelter 1.
--     (relational division implemented with two NOT EXISTS)
-- ---------------------------------------------------------------------
SELECT v.full_name AS volunteer
FROM volunteers v
WHERE NOT EXISTS (
    SELECT p.pet_id
    FROM pets p
    WHERE p.shelter_id = 1
      AND NOT EXISTS (
          SELECT 1 FROM pet_volunteer_assignments a
          WHERE a.pet_id = p.pet_id AND a.volunteer_id = v.volunteer_id
      )
)
ORDER BY v.full_name;
