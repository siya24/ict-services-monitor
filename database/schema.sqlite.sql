-- ============================================================
-- ICT Services Monitor - SQLite Schema
-- Auto-executed by Migration::run() on every bootstrap.
-- ============================================================

CREATE TABLE IF NOT EXISTS monitors (
    id             INTEGER  PRIMARY KEY AUTOINCREMENT,
    name           TEXT     NOT NULL,
    type           TEXT     NOT NULL,
    target         TEXT     NOT NULL,
    config         TEXT     NOT NULL DEFAULT '{}',
    enabled        INTEGER  NOT NULL DEFAULT 1,
    check_interval INTEGER  NOT NULL DEFAULT 300,
    created_at     DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
    updated_at     DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP
);

CREATE INDEX IF NOT EXISTS idx_monitors_type    ON monitors(type);
CREATE INDEX IF NOT EXISTS idx_monitors_enabled ON monitors(enabled);

CREATE TABLE IF NOT EXISTS check_results (
    id            INTEGER  PRIMARY KEY AUTOINCREMENT,
    monitor_id    INTEGER  NOT NULL,
    status        TEXT     NOT NULL DEFAULT 'unknown',
    response_time REAL     DEFAULT NULL,
    message       TEXT     NOT NULL DEFAULT '',
    checked_at    DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
    FOREIGN KEY (monitor_id) REFERENCES monitors(id) ON DELETE CASCADE
);

CREATE INDEX IF NOT EXISTS idx_results_monitor_time ON check_results(monitor_id, checked_at DESC);
CREATE INDEX IF NOT EXISTS idx_results_status       ON check_results(status);

CREATE TABLE IF NOT EXISTS alerts (
    id              INTEGER  PRIMARY KEY AUTOINCREMENT,
    monitor_id      INTEGER  NOT NULL,
    status          TEXT     NOT NULL,
    message         TEXT     NOT NULL DEFAULT '',
    acknowledged    INTEGER  NOT NULL DEFAULT 0,
    created_at      DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
    acknowledged_at DATETIME DEFAULT NULL,
    FOREIGN KEY (monitor_id) REFERENCES monitors(id) ON DELETE CASCADE
);

CREATE INDEX IF NOT EXISTS idx_alerts_monitor      ON alerts(monitor_id);
CREATE INDEX IF NOT EXISTS idx_alerts_acknowledged ON alerts(acknowledged, created_at DESC);

CREATE TABLE IF NOT EXISTS settings (
    skey       TEXT PRIMARY KEY,
    value      TEXT NOT NULL DEFAULT '',
    updated_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP
);

CREATE TABLE IF NOT EXISTS login_attempts (
    id           INTEGER  PRIMARY KEY AUTOINCREMENT,
    ip           TEXT     NOT NULL,
    success      INTEGER  NOT NULL DEFAULT 0,
    attempted_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP
);

CREATE INDEX IF NOT EXISTS idx_login_ip_time ON login_attempts(ip, attempted_at DESC);
