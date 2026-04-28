-- ============================================================
-- ICT Services Monitor - PostgreSQL Schema
-- Auto-executed by Migration::run() on every bootstrap.
-- ============================================================

CREATE TABLE IF NOT EXISTS monitors (
    id             BIGSERIAL PRIMARY KEY,
    name           VARCHAR(191) NOT NULL,
    type           VARCHAR(50) NOT NULL,
    target         VARCHAR(255) NOT NULL,
    config         TEXT NOT NULL DEFAULT '{}',
    enabled        SMALLINT NOT NULL DEFAULT 1,
    check_interval INTEGER NOT NULL DEFAULT 300,
    created_at     TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
    updated_at     TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP
);

CREATE INDEX IF NOT EXISTS idx_monitors_type ON monitors(type);
CREATE INDEX IF NOT EXISTS idx_monitors_enabled ON monitors(enabled);

CREATE TABLE IF NOT EXISTS check_results (
    id            BIGSERIAL PRIMARY KEY,
    monitor_id    BIGINT NOT NULL REFERENCES monitors(id) ON DELETE CASCADE,
    status        VARCHAR(20) NOT NULL DEFAULT 'unknown',
    response_time DOUBLE PRECISION DEFAULT NULL,
    message       TEXT NOT NULL DEFAULT '',
    checked_at    TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP
);

CREATE INDEX IF NOT EXISTS idx_results_monitor_time ON check_results(monitor_id, checked_at DESC);
CREATE INDEX IF NOT EXISTS idx_results_status ON check_results(status);

CREATE TABLE IF NOT EXISTS alerts (
    id              BIGSERIAL PRIMARY KEY,
    monitor_id      BIGINT NOT NULL REFERENCES monitors(id) ON DELETE CASCADE,
    status          VARCHAR(20) NOT NULL,
    message         TEXT NOT NULL DEFAULT '',
    acknowledged    SMALLINT NOT NULL DEFAULT 0,
    created_at      TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
    acknowledged_at TIMESTAMP DEFAULT NULL
);

CREATE INDEX IF NOT EXISTS idx_alerts_monitor ON alerts(monitor_id);
CREATE INDEX IF NOT EXISTS idx_alerts_acknowledged ON alerts(acknowledged, created_at DESC);

CREATE TABLE IF NOT EXISTS settings (
    skey       VARCHAR(100) PRIMARY KEY,
    value      TEXT NOT NULL DEFAULT '',
    updated_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP
);

CREATE TABLE IF NOT EXISTS login_attempts (
    id           BIGSERIAL PRIMARY KEY,
    ip           VARCHAR(45) NOT NULL,
    success      SMALLINT NOT NULL DEFAULT 0,
    attempted_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP
);

CREATE INDEX IF NOT EXISTS idx_login_ip_time ON login_attempts(ip, attempted_at DESC);
