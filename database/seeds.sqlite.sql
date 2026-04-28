-- ============================================================
-- ICT Services Monitor - SQLite Default Settings Seed
-- Uses INSERT OR IGNORE so re-runs never overwrite user data.
-- ============================================================

INSERT OR IGNORE INTO settings (skey, value) VALUES
    ('app_name',       'ICT Services Monitor'),
    ('alert_email',    ''),
    ('check_interval', '300');
