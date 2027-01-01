-- Whether the guest set weight and sex; until then the BAC uses the defaults (75 kg, male),
-- which the guest pages point out.
ALTER TABLE `drinker_profiles` ADD COLUMN IF NOT EXISTS `body_set` TINYINT(1) NOT NULL DEFAULT 0;
UPDATE `drinker_profiles` SET `body_set` = 1 WHERE `weight_kg` <> 75.0 OR `sex` <> 'm';

-- Rank guests and teams by pure alcohol (grams) or by the highest estimated BAC. Points (the drinks'
-- score_factor) are no longer used; the column stays so older versions keep working after a rollback.
ALTER TABLE `events` ADD COLUMN IF NOT EXISTS `setting_rank_by` VARCHAR(10) NOT NULL DEFAULT 'grams';
