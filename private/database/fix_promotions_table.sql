-- Fix missing columns on student_promotions table for live server
-- Run this query in phpMyAdmin or MySQL console on the live server:

ALTER TABLE `student_promotions`
  ADD COLUMN `from_class_id` INT(10) UNSIGNED DEFAULT NULL AFTER `term_id`,
  ADD COLUMN `target_class_id` INT(10) UNSIGNED DEFAULT NULL AFTER `promotion_status`,
  ADD KEY `idx_from_class` (`from_class_id`),
  ADD KEY `idx_target_class` (`target_class_id`);
