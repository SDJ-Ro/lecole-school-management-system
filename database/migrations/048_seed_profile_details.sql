SET NAMES utf8mb4;

UPDATE student_details
SET nationality = 'Sri Lankan', religion = 'Buddhism', address_area = 'Colombo', address_district = 'Colombo', address_region = 'Western'
WHERE account_id = 5;

UPDATE student_details
SET nationality = 'Sri Lankan', religion = 'Hinduism', address_area = 'Colombo', address_district = 'Colombo', address_region = 'Western'
WHERE account_id IN (9, 11);

UPDATE student_details
SET nationality = 'Sri Lankan', religion = 'Catholic', address_area = 'Gampaha', address_district = 'Gampaha', address_region = 'Western'
WHERE account_id = 10;

UPDATE staff_details SET office_address = 'Admin Block · IT Office' WHERE account_id = 1;
UPDATE staff_details SET office_address = 'Admin Block · Principal''s Office' WHERE account_id = 2;
UPDATE staff_details SET office_address = 'Staff Room · Science Wing · Desk 4' WHERE account_id = 3;
UPDATE staff_details SET office_address = 'Staff Room · Main Wing · Desk 9' WHERE account_id IN (6, 12);
UPDATE staff_details SET office_address = 'Art Room' WHERE account_id = 13;

INSERT INTO staff_qualifications (account_id, degree, institution, year_obtained, sort_order) VALUES
    (3, 'B.Sc. Physical Science', 'University of Peradeniya', 2010, 0),
    (3, 'Postgraduate Diploma in Education', 'Open University', 2013, 1),
    (6, 'B.Sc. Mathematics', 'University of Colombo', 2019, 0),
    (12, 'B.Sc. Mathematics and Computing', 'University of Kelaniya', 2018, 0),
    (13, 'Bachelor of Fine Arts', 'University of the Visual and Performing Arts', 2017, 0);

UPDATE parent_details SET home_phone = '+94 11 234 5566' WHERE account_id = 4 AND home_phone IS NULL;
UPDATE parent_details SET home_phone = '+94 11 258 7744' WHERE account_id = 7 AND home_phone IS NULL;
UPDATE parent_details SET home_phone = '+94 31 222 3388' WHERE account_id = 8 AND home_phone IS NULL;

UPDATE profiles SET emergency_phone = '+94 70 456 7899' WHERE account_id = 3 AND emergency_phone = '94 70 456 7899';
