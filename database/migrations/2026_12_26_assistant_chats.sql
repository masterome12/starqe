-- --------------------------------------------------------
-- Saved assistant conversations
-- --------------------------------------------------------
-- The assistant kept its thread only in the open page, so moving to another
-- tab of the site threw the conversation away. Conversations now belong to
-- the account and are still there after signing out.
--
-- `payload` is the answer exactly as the browser received it (cards, chips,
-- booking proposal), so a reopened chat draws the same way it first did.
-- It is empty for the user's own messages.
--
-- Deleting a chat, or the account that owns it, removes its messages.

CREATE TABLE IF NOT EXISTS `ai_chats` (
  `chat_id`    INT UNSIGNED NOT NULL AUTO_INCREMENT,
  `user_id`    INT UNSIGNED NOT NULL,
  `title`      VARCHAR(80)  NOT NULL,
  `created_at` DATETIME     NOT NULL,
  `updated_at` DATETIME     NOT NULL,
  PRIMARY KEY (`chat_id`),
  KEY `idx_user_recent` (`user_id`, `updated_at`),
  CONSTRAINT `fk_ai_chat_user` FOREIGN KEY (`user_id`) REFERENCES `users` (`user_id`) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS `ai_messages` (
  `message_id` INT UNSIGNED       NOT NULL AUTO_INCREMENT,
  `chat_id`    INT UNSIGNED       NOT NULL,
  `sender`     ENUM('user','bot') NOT NULL,
  `body`       TEXT               NOT NULL,
  `payload`    MEDIUMTEXT         DEFAULT NULL,
  `created_at` DATETIME           NOT NULL,
  PRIMARY KEY (`message_id`),
  KEY `idx_chat` (`chat_id`, `message_id`),
  CONSTRAINT `fk_ai_message_chat` FOREIGN KEY (`chat_id`) REFERENCES `ai_chats` (`chat_id`) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
