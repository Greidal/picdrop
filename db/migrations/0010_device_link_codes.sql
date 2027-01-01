-- One-time codes to continue as the same guest in another browser or on another phone (drink mode).
-- Only a hash of the code is stored; rows expire after a few minutes and are cleaned up on the next code.
CREATE TABLE IF NOT EXISTS `device_link_codes` (
  `code_hash` CHAR(64) NOT NULL,
  `event_uuid` VARCHAR(36) NOT NULL,
  `device_uuid` VARCHAR(64) NOT NULL,
  `expires_at` DATETIME NOT NULL,
  PRIMARY KEY (`code_hash`),
  KEY `idx_link_device` (`event_uuid`, `device_uuid`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_general_ci;
