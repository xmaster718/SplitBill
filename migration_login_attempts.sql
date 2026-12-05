-- Для тех, у кого база уже импортирована: добавляет только таблицу попыток входа (данные не трогает).
SET NAMES utf8mb4;
USE splitbill;
CREATE TABLE IF NOT EXISTS login_attempts (
  id INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
  email VARCHAR(190) NOT NULL,
  ip VARCHAR(45) NOT NULL DEFAULT '',
  created_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
  INDEX idx_email_time (email, created_at)
) ENGINE=InnoDB;
