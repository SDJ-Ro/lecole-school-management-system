SET NAMES utf8mb4;

UPDATE user_accounts u
JOIN (SELECT password_hash FROM user_accounts WHERE id = 5) demo
SET u.password_hash = demo.password_hash, u.activation_status = 'ACTIVE', u.activated_at = NOW()
WHERE u.identifier IN ('STU-2026-0010', 'STU-2026-0011', 'rohan.silva@gmail.com') AND u.activation_status = 'PENDING';
