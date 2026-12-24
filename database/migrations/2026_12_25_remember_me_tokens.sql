-- --------------------------------------------------------
-- Persistent "remember me" login tokens
-- --------------------------------------------------------
-- Selector/validator scheme rather than the usual "put the user id in a
-- cookie" shortcut, which is trivially forgeable.
--
--   selector       public lookup key, indexed. Lets the row be found
--                  with one indexed read and WITHOUT comparing secrets,
--                  so the validator check can be timing-safe.
--   validator_hash SHA-256 of the secret half. Only the hash is stored,
--                  so a dump of this table does not let anyone log in —
--                  same reasoning as never storing raw passwords.
--
-- The cookie carries "selector:validator". On use the row is verified
-- with hash_equals() and then ROTATED — a new validator is issued every
-- time — so a stolen cookie stops working as soon as the real user's
-- browser next presents the token.
--
-- ON DELETE CASCADE is correct here (unlike on bookings): a deleted user
-- must not leave behind a token that still resolves.

CREATE TABLE IF NOT EXISTS `auth_tokens` (
  `token_id`       INT UNSIGNED NOT NULL AUTO_INCREMENT,
  `user_id`        INT UNSIGNED NOT NULL,
  `selector`       CHAR(32)     NOT NULL,
  `validator_hash` CHAR(64)     NOT NULL,
  `expires_at`     DATETIME     NOT NULL,
  `created_at`     TIMESTAMP    NOT NULL DEFAULT CURRENT_TIMESTAMP,
  `last_used_at`   DATETIME     DEFAULT NULL,
  PRIMARY KEY (`token_id`),
  UNIQUE KEY `uq_selector` (`selector`),
  KEY `idx_user`    (`user_id`),
  KEY `idx_expires` (`expires_at`),
  CONSTRAINT `fk_token_user` FOREIGN KEY (`user_id`)
    REFERENCES `users` (`user_id`) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
