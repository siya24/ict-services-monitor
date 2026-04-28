-- ============================================================
-- ICT Services Monitor - SQL Server Default Settings Seed
-- Uses IF NOT EXISTS so re-runs never overwrite user data.
-- ============================================================

IF NOT EXISTS (SELECT 1 FROM settings WHERE skey = 'app_name')
    INSERT INTO settings (skey, value) VALUES ('app_name', 'ICT Services Monitor');

IF NOT EXISTS (SELECT 1 FROM settings WHERE skey = 'alert_email')
    INSERT INTO settings (skey, value) VALUES ('alert_email', '');

IF NOT EXISTS (SELECT 1 FROM settings WHERE skey = 'check_interval')
    INSERT INTO settings (skey, value) VALUES ('check_interval', '300');
