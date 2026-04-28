-- ============================================================
-- ICT Services Monitor - Oracle Default Settings Seed
-- Uses NOT EXISTS guard so re-runs never overwrite user data.
-- ============================================================

INSERT INTO settings (skey, value)
  SELECT 'app_name', 'ICT Services Monitor' FROM dual
  WHERE NOT EXISTS (SELECT 1 FROM settings WHERE skey = 'app_name');

INSERT INTO settings (skey, value)
  SELECT 'alert_email', '' FROM dual
  WHERE NOT EXISTS (SELECT 1 FROM settings WHERE skey = 'alert_email');

INSERT INTO settings (skey, value)
  SELECT 'check_interval', '300' FROM dual
  WHERE NOT EXISTS (SELECT 1 FROM settings WHERE skey = 'check_interval');
