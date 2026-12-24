-- --------------------------------------------------------
-- Failed-login tracking and temporary account lockout
-- --------------------------------------------------------
-- Replaces the previous throttle, which lived in $_SESSION keyed on the
-- client IP. Because the counter travelled in the caller's own session,
-- discarding the cookie between attempts reset it — so it stopped an
-- honest user fat-fingering their password and did nothing at all to a
-- script. It also counted every attempt rather than only failures.
--
-- Keyed on a SHA-256 of the lowercased email rather than the address
-- itself, for two reasons:
--   1. attempts are recorded for addresses that have no account, so the
--      table would otherwise accumulate arbitrary strings typed into a
--      public login form;
--   2. tracking non-existent addresses the same way lets the lockout
--      message be identical whether or not the account exists, which
--      keeps it from becoming an account-enumeration oracle — the login
--      branch already goes to some trouble to avoid that.
--
-- Trade-off worth stating: per-account lockout means anyone who knows an
-- address can lock it by failing deliberately. The window is short and
-- self-clearing, which bounds it, and a correct password is NOT accepted
-- during a lock (accepting it would defeat the lock entirely).

CREATE TABLE IF NOT EXISTS `login_attempts` (
  `attempt_id`   INT UNSIGNED     NOT NULL AUTO_INCREMENT,
  `email_hash`   CHAR(64)         NOT NULL,
  `attempts`     TINYINT UNSIGNED NOT NULL DEFAULT 0,
  `locked_until` DATETIME         DEFAULT NULL,
  `last_ip`      VARCHAR(45)      DEFAULT NULL,
  `last_attempt` DATETIME         NOT NULL,
  PRIMARY KEY (`attempt_id`),
  UNIQUE KEY `uq_email_hash` (`email_hash`),
  KEY `idx_locked_until` (`locked_until`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
