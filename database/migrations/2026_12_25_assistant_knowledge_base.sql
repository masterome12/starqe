-- --------------------------------------------------------
-- Assistant knowledge base
-- --------------------------------------------------------
-- Holds the 1,100 question/answer pairs supplied as
-- EV_Station_Planner_Knowledge_Base.csv, covering eleven modules at a
-- hundred entries each.
--
-- Why a table and a retrieval step rather than more intent patterns:
-- the hand-written matcher has about thirty intents, each one a block of
-- phrases plus a handler that runs SQL. Eleven hundred of those is not a
-- pattern table, it is a corpus — and a corpus is matched by scoring
-- against stored text, not by enumerating keywords. FULLTEXT does that
-- scoring in the database instead of in PHP.
--
-- Precedence matters and is decided in code, not here: the hand-written
-- intents always answer first. They read live data — the real station
-- count, this user's bookings, the actual rates — while these entries are
-- written generically, hedged with phrases like "depending on the
-- widgets enabled in your account". Answering "how many stations do we
-- have" from this table instead of from COUNT(*) would be a downgrade.
-- The knowledge base exists for the long tail the intents do not reach.
--
-- A caveat worth recording next to the data: some entries describe
-- behaviour this application does not have. "How do I add a user?" is
-- answered with "Choose Add User if available" — admin/users.php has no
-- such control, and the only INSERT into users is self-registration in
-- api/auth.php. The corpus was written for a generic EV planner, so
-- treat its answers as guidance about the domain rather than as a
-- specification of this system.
--
-- admin_only is set per module for the three that are planning or
-- account-administration areas. The remaining modules are left open:
-- their answers already hedge on permission, and drivers legitimately
-- ask about stations, bookings and reports.

CREATE TABLE IF NOT EXISTS `kb_entries` (
  `kb_id`      INT UNSIGNED NOT NULL AUTO_INCREMENT,
  `module`     VARCHAR(40)  NOT NULL,
  `intent`     VARCHAR(100) NOT NULL,
  `question`   VARCHAR(500) NOT NULL,
  `answer`     TEXT         NOT NULL,
  `admin_only` TINYINT(1)   NOT NULL DEFAULT 0,
  `created_at` TIMESTAMP    NOT NULL DEFAULT CURRENT_TIMESTAMP,
  PRIMARY KEY (`kb_id`),
  -- The source numbers every row with a unique intent key, so a re-import
  -- updates in place instead of duplicating the corpus.
  UNIQUE KEY `uq_kb_intent` (`intent`),
  KEY `idx_kb_module` (`module`),
  -- Question and answer are indexed together: a user's wording often
  -- matches the answer's vocabulary rather than the question's.
  FULLTEXT KEY `ft_kb` (`question`, `answer`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
