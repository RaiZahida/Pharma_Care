-- Run this once in phpMyAdmin for an existing pharmacy_db database.
USE pharmacy_db;
ALTER TABLE users ADD COLUMN email VARCHAR(190) NULL UNIQUE AFTER full_name;
