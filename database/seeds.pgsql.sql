-- ============================================================
-- ICT Services Monitor - PostgreSQL Default Settings Seed
-- Uses ON CONFLICT DO NOTHING so re-runs never overwrite user data.
-- ============================================================

INSERT INTO settings (skey, value) VALUES
    ('app_name',       'ICT Services Monitor'),
    ('alert_email',    ''),
    ('check_interval', '300')
ON CONFLICT (skey) DO NOTHING;
