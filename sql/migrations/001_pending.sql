-- Existing databases only. Stop writes and back up before upgrading.
-- Resolve duplicate groups in the review UI before adding the constraint.
USE pet_adoption;
SELECT user_id, pet_id, COUNT(*) AS pending_count
FROM adoption_applications WHERE status = 'pending'
GROUP BY user_id, pet_id HAVING COUNT(*) > 1;

-- Only pending rows occupy a unique slot. NULL permits unlimited closed history.
ALTER TABLE adoption_applications
    ADD COLUMN pending_slot TINYINT GENERATED ALWAYS AS
        (CASE WHEN status = 'pending' THEN 1 ELSE NULL END) VIRTUAL,
    ADD CONSTRAINT uq_pending_application UNIQUE (user_id, pet_id, pending_slot);
