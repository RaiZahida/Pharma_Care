-- Adds account approval and the limit on wrong passwords to an existing pharmacy_db.
-- Safe to run more than once; keeps all data. Accounts that already exist stay active.
USE pharmacy_db;

SET @missing = (SELECT COUNT(*) = 0 FROM information_schema.columns
  WHERE table_schema = DATABASE() AND table_name = 'users' AND column_name = 'status');
SET @change = IF(@missing,
  "ALTER TABLE users ADD COLUMN status ENUM('pending','active','disabled') NOT NULL DEFAULT 'active'",
  'DO 0');
PREPARE change_users FROM @change;
EXECUTE change_users;
DEALLOCATE PREPARE change_users;
ALTER TABLE users ALTER COLUMN status SET DEFAULT 'pending';

CREATE TABLE IF NOT EXISTS login_attempts (
  id INT AUTO_INCREMENT PRIMARY KEY,
  account_hash CHAR(64) NOT NULL,
  address_hash CHAR(64) NOT NULL,
  attempted_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
  INDEX idx_login_account (account_hash, attempted_at),
  INDEX idx_login_address (address_hash, attempted_at)
) ENGINE=InnoDB;
