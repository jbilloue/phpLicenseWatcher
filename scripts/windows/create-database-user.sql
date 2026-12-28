-- Run as the database administrator after replacing CHANGE_ME.
CREATE DATABASE IF NOT EXISTS licenses CHARACTER SET utf8mb4;
CREATE USER IF NOT EXISTS 'phplw'@'localhost' IDENTIFIED BY 'CHANGE_ME';
CREATE USER IF NOT EXISTS 'phplw'@'127.0.0.1' IDENTIFIED BY 'CHANGE_ME';
-- ALTER, CREATE and LOCK TABLES are needed by license_util.php.
GRANT SELECT, INSERT, UPDATE, DELETE, CREATE, ALTER, LOCK TABLES ON licenses.* TO 'phplw'@'localhost';
GRANT SELECT, INSERT, UPDATE, DELETE, CREATE, ALTER, LOCK TABLES ON licenses.* TO 'phplw'@'127.0.0.1';
