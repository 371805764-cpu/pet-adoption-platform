-- Existing installations with fk_app_pet only. No data is deleted.
USE pet_adoption;
ALTER TABLE adoption_applications
    DROP FOREIGN KEY fk_app_pet,
    ADD CONSTRAINT fk_app_pet_history FOREIGN KEY (pet_id)
        REFERENCES pets (pet_id) ON DELETE RESTRICT ON UPDATE CASCADE;
