-- --------------------------------------------------------
-- Alternative question forms for the knowledge base
-- --------------------------------------------------------
-- Roughly eleven thousand ways of asking the eleven hundred questions
-- already in kb_entries. Variants are questions only — they carry no
-- answer of their own and resolve to their parent entry.
--
-- That separation is the point, and it is what keeps this from undoing
-- the previous pass. Eleven thousand question/answer rows would be the
-- same information restated ten times: a corpus where ten entries match
-- every query, all saying one thing, which is the definition of the
-- noise that was just measured out. Eleven thousand *question forms*
-- over eleven hundred answers adds recall and no redundancy at all —
-- the number of distinct things the assistant can say is unchanged.
--
-- Three generators, recorded in `kind` so a bad batch can be removed
-- without touching the others:
--
--   template  the opening rewritten: "How do I X?" also reachable as
--             "How to X", "Steps to X", "Paano X".
--
--   chunk     a qualifying noun dropped while the sentence keeps a
--             subject: "show all history logs" also reachable as "show
--             all logs". The one that matters most, because people
--             shorten.
--
--   keyword   content words only, plus the wrappers people actually
--             type around them — "tell me about X", "info on X".
--
-- Seven entries produce no variants: "Hello", "Yes", "No", "Help" and
-- the like. One- and two-word greetings have no paraphrase worth
-- storing, and the hand-written greeting and help intents already match
-- them at full confidence.
--
-- The FULLTEXT index here is on question alone. kb_entries indexes
-- question and answer together because a user's wording often matches
-- the answer's vocabulary; a variant has no answer text to match.

CREATE TABLE IF NOT EXISTS `kb_variants` (
  `variant_id` INT UNSIGNED NOT NULL AUTO_INCREMENT,
  `kb_id`      INT UNSIGNED NOT NULL,
  `question`   VARCHAR(500) NOT NULL,
  `kind`       ENUM('template','chunk','keyword') NOT NULL,
  `created_at` TIMESTAMP    NOT NULL DEFAULT CURRENT_TIMESTAMP,
  PRIMARY KEY (`variant_id`),
  -- Prefix length because a 500-char utf8mb4 column exceeds the index
  -- key limit. 191 characters is far beyond any generated variant.
  UNIQUE KEY `uq_kbv` (`kb_id`, `question`(191)),
  KEY `idx_kbv_kb` (`kb_id`),
  KEY `idx_kbv_kind` (`kind`),
  FULLTEXT KEY `ft_kbv` (`question`),
  CONSTRAINT `fk_kbv_entry` FOREIGN KEY (`kb_id`)
    REFERENCES `kb_entries` (`kb_id`) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
