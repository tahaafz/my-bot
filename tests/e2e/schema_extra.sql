-- Columns production has but install/table.php does not create.
ALTER TABLE user ADD COLUMN trusteduser INT NOT NULL DEFAULT 0;
ALTER TABLE marzban_panel
  ADD COLUMN status INT NOT NULL DEFAULT 1,
  ADD COLUMN sell_enabled VARCHAR(10) NULL DEFAULT '1',
  ADD COLUMN renew_mode VARCHAR(32) NULL,
  ADD COLUMN proxies TEXT NULL,
  ADD COLUMN inbounds TEXT NULL,
  ADD COLUMN node_coefficients TEXT NULL,
  ADD COLUMN allow_delete VARCHAR(10) NULL,
  ADD COLUMN test_volume VARCHAR(32) NULL,
  ADD COLUMN keyboard VARCHAR(255) NULL;
ALTER TABLE invoice
  ADD COLUMN `1_gig_notified_at` INT NULL,
  ADD COLUMN `3_gig_notified_at` INT NULL,
  ADD COLUMN `5_gig_notified_at` INT NULL,
  ADD COLUMN notif_1day_at INT NULL,
  ADD COLUMN notif_3day_at INT NULL,
  ADD COLUMN notif_limited_at INT NULL,
  ADD COLUMN notif_expired_at INT NULL;
ALTER TABLE Payment_report ADD COLUMN credited_toman BIGINT NULL;
