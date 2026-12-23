-- =====================================================================
-- Pet Adoption Platform - Sample Data
-- =====================================================================
USE pet_adoption;

-- ---------------------------------------------------------------------
-- shelters
-- ---------------------------------------------------------------------
INSERT INTO shelters (name, address, city, province, contact_phone, contact_email, capacity, established_at) VALUES
('Happy Paws Rescue Center',     '88 Rainbow Road, Nanshan District', 'Shenzhen', 'Guangdong', '0755-80001001', 'contact@happypaws.example', 80, '2018-03-15'),
('Sunnytails Animal Shelter',    '12 Garden Street, Futian District', 'Shenzhen', 'Guangdong', '0755-80001002', 'hello@sunnytails.example', 60, '2019-07-01'),
('Second Chance Pet House',      '45 Lakeview Avenue, Yuexiu District', 'Guangzhou', 'Guangdong', '020-80001003', 'info@secondchance.example', 100, '2016-11-20'),
('Moonlight Paws Sanctuary',     '9 Phoenix Hill Road, Bao''an District', 'Shenzhen', 'Guangdong', '0755-80001004', 'service@moonlightpaws.example', 40, '2021-05-10');

-- ---------------------------------------------------------------------
-- users  (password for all sample accounts: 123456 -> hashed with PHP)
--   We insert placeholder hash text; the application will use password_verify.
--   admin / admin123
-- ---------------------------------------------------------------------
INSERT INTO users (username, password_hash, email, full_name, role, status) VALUES
('admin',     '$2y$10$RUMEAZmw79HH.s6k.ozkhOspibE9fd3UaIVcUTrEv9Rr/pFR71RZu', 'admin@pawhome.example',   'System Administrator', 'admin', 'active'),
('linda_chen','$2y$10$DFyC9LrSlSwlqAd5vINFTOi3m/O5W8Vp.P.QmVil.NhF8K0BcMDr.', 'linda@example.com',       'Linda Chen',           'user',  'active'),
('mike_wang', '$2y$10$DFyC9LrSlSwlqAd5vINFTOi3m/O5W8Vp.P.QmVil.NhF8K0BcMDr.', 'mike@example.com',        'Mike Wang',            'user',  'active'),
('sophia_li', '$2y$10$DFyC9LrSlSwlqAd5vINFTOi3m/O5W8Vp.P.QmVil.NhF8K0BcMDr.', 'sophia@example.com',      'Sophia Li',            'user',  'active'),
('tom_zhao',  '$2y$10$DFyC9LrSlSwlqAd5vINFTOi3m/O5W8Vp.P.QmVil.NhF8K0BcMDr.', 'tom@example.com',         'Tom Zhao',             'user',  'frozen'),
('emma_liu',  '$2y$10$DFyC9LrSlSwlqAd5vINFTOi3m/O5W8Vp.P.QmVil.NhF8K0BcMDr.', 'emma@example.com',        'Emma Liu',             'user',  'active');

-- ---------------------------------------------------------------------
-- user_profiles
-- ---------------------------------------------------------------------
INSERT INTO user_profiles (user_id, gender, birth_date, province, city, district, phone, occupation, housing_type, has_other_pets) VALUES
(1, 'other',  '1990-01-01', 'Guangdong', 'Shenzhen',  'Nanshan',  '13800000001', 'Administrator', 'apartment', 0),
(2, 'female', '1995-05-20', 'Guangdong', 'Shenzhen',  'Nanshan',  '13800000002', 'Teacher',       'apartment', 0),
(3, 'male',   '1992-08-12', 'Guangdong', 'Shenzhen',  'Futian',   '13800000003', 'Engineer',      'house',     1),
(4, 'female', '1998-02-28', 'Guangdong', 'Guangzhou', 'Yuexiu',   '13800000004', 'Designer',      'apartment', 0),
(5, 'male',   '1988-11-03', 'Guangdong', 'Shenzhen',  'Bao''an',  '13800000005', 'Sales',         'apartment', 1),
(6, 'female', '2000-09-15', 'Guangdong', 'Guangzhou', 'Tianhe',   '13800000006', 'Student',       'dormitory', 0);

-- ---------------------------------------------------------------------
-- pet_categories
-- ---------------------------------------------------------------------
INSERT INTO pet_categories (category_name, description) VALUES
('Dog',    'Canine companions, including puppies and adult dogs'),
('Cat',    'Feline companions of all ages and temperaments'),
('Rabbit', 'Small fluffy companions'),
('Bird',   'Feathered friends, mainly parrots and small birds'),
('Turtle', 'Reptile pets for low-maintenance owners');

-- ---------------------------------------------------------------------
-- breeds
-- ---------------------------------------------------------------------
INSERT INTO breeds (category_id, breed_name, size_class) VALUES
(1, 'Golden Retriever', 'large'),
(1, 'Labrador Retriever', 'large'),
(1, 'Shiba Inu', 'medium'),
(1, 'Poodle', 'small'),
(1, 'Mixed Breed', 'medium'),
(2, 'Domestic Shorthair', 'small'),
(2, 'British Shorthair', 'medium'),
(2, 'Ragdoll', 'medium'),
(2, 'Persian', 'small'),
(3, 'Holland Lop', 'small'),
(3, 'Netherland Dwarf', 'small'),
(4, 'Cockatiel', 'small'),
(4, 'Budgerigar', 'small'),
(5, 'Red-eared Slider', 'small');

-- ---------------------------------------------------------------------
-- pets  (16 pets across shelters / breeds / statuses)
-- ---------------------------------------------------------------------
INSERT INTO pets (shelter_id, breed_id, nickname, pet_name, birth_date, age_months, gender, color, personality, weight_kg, health_status, status, intake_date, description) VALUES
(1, 1, 'Lucky',   NULL, '2022-03-10', 33, 'male',   'Golden',      'Friendly, energetic, loves to fetch',          28.50, 'healthy',     'available', '2024-01-15', 'A cheerful golden retriever who gets along with kids.'),
(1, 3, 'Mochi',   NULL, '2023-06-01', 18, 'female', 'Red',         'Shy at first, loyal, quiet',                   9.20, 'healthy',     'available', '2024-03-20', 'A calm Shiba Inu, best in a quiet home.'),
(1, 6, 'Coco',    NULL, '2021-11-05', 37, 'female', 'Orange tabby', 'Gentle, lap cat, independent',                 4.10, 'healthy',     'adopted',   '2023-09-05', 'A mellow cat adopted by an early applicant.'),
(2, 2, 'Max',     NULL, '2020-05-22', 42, 'male',   'Black',       'Playful, patient, food-motivated',            31.00, 'healthy',     'available', '2024-02-10', 'An older Labrador with a big heart.'),
(2, 7, 'Snowball',NULL, '2022-09-18', 27, 'female', 'Silver',      'Independent, curious, chatty',                  5.60, 'healthy',     'available', '2024-04-02', 'A British Shorthair who enjoys sunny spots.'),
(2, 10,'Peanut',  NULL, '2023-01-12', 23, 'male',   'White and tan','Calm, cuddly, easy-going',                     1.80, 'healthy',     'available', '2024-05-10', 'A friendly Holland Lop rabbit.'),
(3, 4, 'Bella',   NULL, '2021-08-14', 40, 'female', 'Chocolate',   'Smart, affectionate, trainable',                6.00, 'healthy',     'available', '2023-12-01', 'A toy poodle looking for a loving home.'),
(3, 5, 'Buddy',   NULL, '2019-02-20', 70, 'male',   'Brown',       'Calm, always happy, great with people',        18.00, 'healthy',     'available', '2023-10-15', 'A mixed breed who loves long walks.'),
(3, 9, 'Mia',     NULL, '2022-12-03', 24, 'female', 'White',       'Sweet, curious, needs brushing',                 3.50, 'healthy',     'pending',   '2024-02-28', 'A Persian cat awaiting an application review.'),
(4, 12,'Kiwi',    NULL, '2023-04-09', 20, 'male',   'Yellow',      'Vocal, social, playful',                         0.10, 'healthy',     'available', '2024-06-01', 'A tame cockatiel who loves attention.'),
(4, 13,'Sky',     NULL, '2022-07-30', 29, 'unknown','Blue',        'Lively, cheerful, chirpy',                       0.04, 'healthy',     'available', '2024-06-15', 'A budgerigar with a bright personality.'),
(1, 8, 'Daisy',   NULL, '2023-08-25', 16, 'female', 'Cream',       'Gentle, playful, loves company',                 4.80, 'treatment',   'available', '2024-04-20', 'A Ragdoll recovering from a mild cold.'),
(2, 11,'Oreo',    NULL, '2024-01-05', 11, 'male',   'Black and white','Lively, curious, tiny',                       0.70, 'healthy',     'available', '2024-05-25', 'A Netherland Dwarf rabbit full of energy.'),
(3, 1, 'Sunny',   NULL, '2023-01-19', 23, 'female', 'Golden',      'Warm, social, loves water',                    20.00, 'healthy',     'available', '2024-01-30', 'A young golden retriever with a big smile.'),
(4, 14,'Shelly',  NULL, '2020-04-12', 56, 'female', 'Green',       'Quiet, low-maintenance, gentle',                 0.30, 'healthy',     'available', '2024-03-05', 'A red-eared slider for a calm home.'),
(1, 6, 'Shadow',  NULL, '2022-02-02', 34, 'male',   'Black',       'Independent, cautious, quiet',                   4.50, 'special_care','available', '2024-02-20', 'A shy cat who needs a patient owner.');

-- ---------------------------------------------------------------------
-- volunteers
-- ---------------------------------------------------------------------
INSERT INTO volunteers (shelter_id, full_name, phone, email, joined_at, status) VALUES
(1, 'Anna Guo',     '13900000001', 'anna@volunteer.example',  '2022-01-10', 'active'),
(1, 'Peter Zhang',  '13900000002', 'peter@volunteer.example', '2022-06-15', 'active'),
(2, 'Cindy Wu',     '13900000003', 'cindy@volunteer.example', '2023-02-20', 'active'),
(3, 'David Sun',    '13900000004', 'david@volunteer.example', '2021-09-01', 'active'),
(4, 'Eva Lin',      '13900000005', 'eva@volunteer.example',   '2023-11-05', 'active');

-- ---------------------------------------------------------------------
-- pet_volunteer_assignments (M:N)
-- ---------------------------------------------------------------------
INSERT INTO pet_volunteer_assignments (pet_id, volunteer_id, role, assigned_at) VALUES
(1, 1, 'walking',   '2024-01-20'),
(1, 2, 'feeding',   '2024-01-20'),
(2, 1, 'caretaker', '2024-03-22'),
(3, 2, 'caretaker', '2023-09-10'),
(4, 3, 'walking',   '2024-02-15'),
(5, 3, 'feeding',   '2024-04-05'),
(6, 3, 'caretaker', '2024-05-12'),
(7, 4, 'walking',   '2023-12-05'),
(8, 4, 'caretaker', '2023-10-20'),
(10,5, 'feeding',   '2024-06-05'),
(16,2, 'caretaker', '2024-02-25'),
-- Anna Guo (volunteer 1) cares for EVERY pet in shelter 1 (for the division query)
(12,1, 'feeding',   '2024-04-22'),
(16,1, 'caretaker', '2024-02-25'),
(3, 1, 'caretaker', '2023-09-08');

-- ---------------------------------------------------------------------
-- adoption_applications
-- ---------------------------------------------------------------------
INSERT INTO adoption_applications (user_id, pet_id, motivation, living_area, status, reviewed_by, review_comment, reviewed_at, submitted_at) VALUES
(2, 3, 'I grew up with cats and want to give Coco a stable home.', 'Nanshan, Shenzhen', 'approved', 1, 'Meets all requirements.',  '2024-06-20 10:00:00', '2024-06-10 09:30:00'),
(3, 9, 'Would love to adopt Mia and keep her company.',            'Futian, Shenzhen', 'pending',  NULL, NULL, NULL,                  '2024-07-05 14:20:00'),
(4, 1, 'I work from home and can spend time with Lucky.',          'Yuexiu, Guangzhou', 'pending', NULL, NULL, NULL,                 '2024-07-08 16:45:00'),
(2, 5, 'Snowball would fit my quiet apartment well.',              'Nanshan, Shenzhen', 'rejected', 1, 'Home not suitable for this breed.', '2024-07-01 11:00:00', '2024-06-28 10:10:00'),
(6, 10,'Kiwi caught my eye, I have bird-care experience.',         'Tianhe, Guangzhou', 'pending', NULL, NULL, NULL,                 '2024-07-10 08:05:00'),
(3, 2, 'Mochi seems very sweet, I would love to adopt her.',      'Futian, Shenzhen', 'pending', NULL, NULL, NULL,                  '2024-07-12 19:30:00');

-- ---------------------------------------------------------------------
-- adoption_records  (for the approved application -> pet 3)
-- ---------------------------------------------------------------------
INSERT INTO adoption_records (application_id, pet_id, adopter_id, adoption_date, notes) VALUES
(1, 3, 2, '2024-06-25', 'Adoption finalised after home visit.');

-- ---------------------------------------------------------------------
-- follow_up_visits  (for record 1)
-- ---------------------------------------------------------------------
INSERT INTO follow_up_visits (record_id, visit_date, visit_method, pet_condition, remark, recorded_by) VALUES
(1, '2024-07-05', 'phone', 'excellent', 'Coco is happy and eating well.', 1),
(1, '2024-08-05', 'home',  'excellent', 'Vet check-up passed, Coco loves the new home.', 1),
(1, '2024-09-05', 'video', 'good',      'Coco is energetic; owner reports slight hairball issue.', 1);

-- ---------------------------------------------------------------------
-- audit_logs  (sample)
-- ---------------------------------------------------------------------
INSERT INTO audit_logs (user_id, action, entity_type, entity_id, detail) VALUES
(1, 'approve_application', 'adoption_applications', 1, 'Approved application #1'),
(1, 'reject_application',  'adoption_applications', 4, 'Rejected application #4'),
(2, 'submit_application',  'adoption_applications', 1, 'Submitted application #1'),
(4, 'submit_application',  'adoption_applications', 3, 'Submitted application #3'),
(1, 'freeze_user',         'users', 5, 'Frozen user tom_zhao for repeated no-shows');
