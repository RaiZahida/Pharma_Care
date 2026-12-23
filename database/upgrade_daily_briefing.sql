-- Adds the daily briefing to an existing pharmacy_db. Safe to run more than once; keeps all data.
USE pharmacy_db;

CREATE TABLE IF NOT EXISTS briefing_subscribers (
  user_id INT PRIMARY KEY,
  last_sent_on DATE NULL,
  CONSTRAINT fk_briefing_user FOREIGN KEY (user_id) REFERENCES users(id) ON DELETE CASCADE
) ENGINE=InnoDB;
