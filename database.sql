-- SplitBill: схема БД + демо-данные (MySQL 5.7+/MariaDB 10.4+)
SET NAMES utf8mb4;
CREATE DATABASE IF NOT EXISTS splitbill CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci;
USE splitbill;

SET FOREIGN_KEY_CHECKS = 0;
DROP TABLE IF EXISTS login_attempts, friendships, settlements, expense_shares, expenses, group_members, expense_groups, users;
SET FOREIGN_KEY_CHECKS = 1;

CREATE TABLE users (
  id INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
  name VARCHAR(100) NOT NULL,
  email VARCHAR(190) NOT NULL UNIQUE,
  password_hash VARCHAR(255) NOT NULL,
  role ENUM('user','admin') NOT NULL DEFAULT 'user',
  is_active TINYINT(1) NOT NULL DEFAULT 1,
  api_token_hash CHAR(64) NULL,
  created_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
  INDEX idx_token (api_token_hash)
) ENGINE=InnoDB;

CREATE TABLE expense_groups (
  id INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
  name VARCHAR(100) NOT NULL,
  description VARCHAR(255) NOT NULL DEFAULT '',
  currency CHAR(3) NOT NULL DEFAULT 'KZT',
  owner_id INT UNSIGNED NOT NULL,
  created_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
  FOREIGN KEY (owner_id) REFERENCES users(id)
) ENGINE=InnoDB;

CREATE TABLE group_members (
  group_id INT UNSIGNED NOT NULL,
  user_id INT UNSIGNED NOT NULL,
  role ENUM('owner','member') NOT NULL DEFAULT 'member',
  joined_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
  PRIMARY KEY (group_id, user_id),
  FOREIGN KEY (group_id) REFERENCES expense_groups(id) ON DELETE CASCADE,
  FOREIGN KEY (user_id) REFERENCES users(id) ON DELETE CASCADE
) ENGINE=InnoDB;

-- Все суммы хранятся в минимальных единицах (тиын/центы) как целые числа
CREATE TABLE expenses (
  id INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
  group_id INT UNSIGNED NOT NULL,
  payer_id INT UNSIGNED NOT NULL,
  created_by INT UNSIGNED NOT NULL,
  title VARCHAR(150) NOT NULL,
  category VARCHAR(40) NOT NULL DEFAULT 'Другое',
  amount_cents BIGINT UNSIGNED NOT NULL,
  split_type ENUM('equal','exact') NOT NULL DEFAULT 'equal',
  expense_date DATE NOT NULL,
  created_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
  INDEX idx_group_date (group_id, expense_date),
  FOREIGN KEY (group_id) REFERENCES expense_groups(id) ON DELETE CASCADE,
  FOREIGN KEY (payer_id) REFERENCES users(id),
  FOREIGN KEY (created_by) REFERENCES users(id)
) ENGINE=InnoDB;

CREATE TABLE expense_shares (
  expense_id INT UNSIGNED NOT NULL,
  user_id INT UNSIGNED NOT NULL,
  share_cents BIGINT UNSIGNED NOT NULL,
  PRIMARY KEY (expense_id, user_id),
  FOREIGN KEY (expense_id) REFERENCES expenses(id) ON DELETE CASCADE,
  FOREIGN KEY (user_id) REFERENCES users(id)
) ENGINE=InnoDB;

-- Погашение долга: from_user заплатил to_user
CREATE TABLE settlements (
  id INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
  group_id INT UNSIGNED NOT NULL,
  from_user INT UNSIGNED NOT NULL,
  to_user INT UNSIGNED NOT NULL,
  amount_cents BIGINT UNSIGNED NOT NULL,
  created_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
  FOREIGN KEY (group_id) REFERENCES expense_groups(id) ON DELETE CASCADE,
  FOREIGN KEY (from_user) REFERENCES users(id),
  FOREIGN KEY (to_user) REFERENCES users(id)
) ENGINE=InnoDB;

-- Дружба: requester отправил заявку addressee; status pending -> accepted (при отказе строка удаляется)
CREATE TABLE friendships (
  id INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
  requester_id INT UNSIGNED NOT NULL,
  addressee_id INT UNSIGNED NOT NULL,
  status ENUM('pending','accepted') NOT NULL DEFAULT 'pending',
  created_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
  UNIQUE KEY uq_pair (requester_id, addressee_id),
  INDEX idx_addressee (addressee_id, status),
  FOREIGN KEY (requester_id) REFERENCES users(id) ON DELETE CASCADE,
  FOREIGN KEY (addressee_id) REFERENCES users(id) ON DELETE CASCADE
) ENGINE=InnoDB;

-- Неудачные попытки входа: после 5 ошибок за 15 минут вход по этому email блокируется
CREATE TABLE login_attempts (
  id INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
  email VARCHAR(190) NOT NULL,
  ip VARCHAR(45) NOT NULL DEFAULT '',
  created_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
  INDEX idx_email_time (email, created_at)
) ENGINE=InnoDB;

-- ===== Демо-данные (пароль у всех: Demo1234) =====
INSERT INTO users (id,name,email,password_hash,role) VALUES
 (1,'Администратор','admin@splitbill.local','$2y$10$sbMR1giz50Y5eCwwg4IUBusuXGm.Pj8SP7Xbogd0NdKHdExshCoqa','admin'),
 (2,'Айдар','aidar@splitbill.local','$2y$10$sbMR1giz50Y5eCwwg4IUBusuXGm.Pj8SP7Xbogd0NdKHdExshCoqa','user'),
 (3,'Алия','aliya@splitbill.local','$2y$10$sbMR1giz50Y5eCwwg4IUBusuXGm.Pj8SP7Xbogd0NdKHdExshCoqa','user'),
 (4,'Данияр','daniyar@splitbill.local','$2y$10$sbMR1giz50Y5eCwwg4IUBusuXGm.Pj8SP7Xbogd0NdKHdExshCoqa','user');

INSERT INTO expense_groups (id,name,description,currency,owner_id) VALUES
 (1,'Поездка на Кольсай','Выходные в горах','KZT',2);
INSERT INTO group_members (group_id,user_id,role) VALUES (1,2,'owner'),(1,3,'member'),(1,4,'member');

INSERT INTO expenses (id,group_id,payer_id,created_by,title,category,amount_cents,split_type,expense_date) VALUES
 (1,1,2,2,'Аренда машины','Транспорт',9000000,'equal',CURDATE()),
 (2,1,3,3,'Продукты','Еда',4500100,'equal',CURDATE()),
 (3,1,4,4,'Гостевой дом','Жильё',6000000,'equal',CURDATE());
INSERT INTO expense_shares (expense_id,user_id,share_cents) VALUES
 (1,2,3000000),(1,3,3000000),(1,4,3000000),
 (2,2,1500034),(2,3,1500033),(2,4,1500033),
 (3,2,2000000),(3,3,2000000),(3,4,2000000);

INSERT INTO friendships (requester_id,addressee_id,status) VALUES
 (2,3,'accepted'),(2,4,'accepted'),(1,2,'pending');

-- Больше демо-данных по датам и категориям — для страницы статистики
INSERT INTO expenses (id,group_id,payer_id,created_by,title,category,amount_cents,split_type,expense_date) VALUES
 (4,1,2,2,'Завтрак','Еда',2400000,'equal',DATE_SUB(CURDATE(),INTERVAL 2 DAY)),
 (5,1,3,3,'Билеты в кино','Развлечения',1800000,'equal',DATE_SUB(CURDATE(),INTERVAL 12 DAY)),
 (6,1,4,4,'Бензин','Транспорт',3000000,'equal',DATE_SUB(CURDATE(),INTERVAL 20 DAY)),
 (7,1,2,2,'Продукты на неделю','Еда',4200000,'equal',DATE_SUB(CURDATE(),INTERVAL 40 DAY)),
 (8,1,3,3,'Аренда апартаментов','Жильё',15000000,'equal',DATE_SUB(CURDATE(),INTERVAL 65 DAY)),
 (9,1,4,4,'Сувениры','Покупки',2700000,'equal',DATE_SUB(CURDATE(),INTERVAL 80 DAY)),
 (10,1,2,2,'Квест-комната','Развлечения',3600000,'equal',DATE_SUB(CURDATE(),INTERVAL 110 DAY)),
 (11,1,3,3,'Ужин в ресторане','Еда',5400000,'equal',DATE_SUB(CURDATE(),INTERVAL 150 DAY)),
 (12,1,4,4,'Такси','Транспорт',1200000,'equal',DATE_SUB(CURDATE(),INTERVAL 200 DAY));
INSERT INTO expense_shares (expense_id,user_id,share_cents)
 SELECT e.id, u.id, e.amount_cents DIV 3 FROM expenses e
 JOIN (SELECT 2 AS id UNION SELECT 3 UNION SELECT 4) u WHERE e.id >= 4;
INSERT INTO settlements (group_id,from_user,to_user,amount_cents,created_at) VALUES
 (1,4,2,1000000,DATE_SUB(NOW(),INTERVAL 30 DAY)),
 (1,3,2,500000,DATE_SUB(NOW(),INTERVAL 5 DAY));
