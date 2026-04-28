-- ============================================================
-- ICT Services Monitor - Default Settings Seed
-- Uses INSERT IGNORE so re-runs never overwrite user data.
-- ============================================================

INSERT IGNORE INTO settings (skey, `value`) VALUES
    ('app_name',       'ICT Services Monitor'),
    ('alert_email',    ''),
    ('check_interval', '300');
