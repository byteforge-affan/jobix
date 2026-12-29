-- Adds login rate limiting to an existing database. Safe to run more than once.
-- Select the hirehub database first, then run or import this file.
CREATE TABLE IF NOT EXISTS `login_attempts` (
  `bucket` char(64) CHARACTER SET ascii NOT NULL,
  `attempts` smallint(5) unsigned NOT NULL,
  `window_start` datetime NOT NULL,
  PRIMARY KEY (`bucket`),
  KEY `idx_window` (`window_start`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;
