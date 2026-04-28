-- ============================================================
-- ICT Services Monitor - Oracle (PL/SQL) Schema
-- Requires Oracle 12c+ (for IDENTITY columns and FETCH FIRST).
-- Auto-executed by Migration::run() on every bootstrap.
--
-- Oracle raises ORA-00955 when an object already exists;
-- Migration::run() ignores this error, making the file
-- idempotent on re-runs.
-- ============================================================

CREATE TABLE monitors (
    id             NUMBER         GENERATED ALWAYS AS IDENTITY PRIMARY KEY,
    name           VARCHAR2(191)  NOT NULL,
    type           VARCHAR2(50)   NOT NULL,
    target         VARCHAR2(255)  NOT NULL,
    config         CLOB           DEFAULT '{}' NOT NULL,
    enabled        NUMBER(1)      DEFAULT 1    NOT NULL,
    check_interval NUMBER(10)     DEFAULT 300  NOT NULL,
    created_at     TIMESTAMP      DEFAULT SYSTIMESTAMP NOT NULL,
    updated_at     TIMESTAMP      DEFAULT SYSTIMESTAMP NOT NULL
);

CREATE INDEX idx_monitors_type    ON monitors(type);
CREATE INDEX idx_monitors_enabled ON monitors(enabled);

CREATE TABLE check_results (
    id            NUMBER         GENERATED ALWAYS AS IDENTITY PRIMARY KEY,
    monitor_id    NUMBER         NOT NULL,
    status        VARCHAR2(20)   DEFAULT 'unknown' NOT NULL,
    response_time BINARY_DOUBLE  NULL,
    message       CLOB           DEFAULT '' NOT NULL,
    checked_at    TIMESTAMP      DEFAULT SYSTIMESTAMP NOT NULL,
    CONSTRAINT fk_cr_monitor FOREIGN KEY (monitor_id) REFERENCES monitors(id) ON DELETE CASCADE
);

CREATE INDEX idx_results_monitor_time ON check_results(monitor_id, checked_at DESC);
CREATE INDEX idx_results_status       ON check_results(status);

CREATE TABLE alerts (
    id              NUMBER        GENERATED ALWAYS AS IDENTITY PRIMARY KEY,
    monitor_id      NUMBER        NOT NULL,
    status          VARCHAR2(20)  NOT NULL,
    message         CLOB          DEFAULT '' NOT NULL,
    acknowledged    NUMBER(1)     DEFAULT 0  NOT NULL,
    created_at      TIMESTAMP     DEFAULT SYSTIMESTAMP NOT NULL,
    acknowledged_at TIMESTAMP     NULL,
    CONSTRAINT fk_alerts_monitor FOREIGN KEY (monitor_id) REFERENCES monitors(id) ON DELETE CASCADE
);

CREATE INDEX idx_alerts_monitor      ON alerts(monitor_id);
CREATE INDEX idx_alerts_acknowledged ON alerts(acknowledged, created_at DESC);

-- KEY is not reserved in Oracle, but we use skey for consistency across all drivers.
CREATE TABLE settings (
    skey       VARCHAR2(100)  PRIMARY KEY,
    value      CLOB           DEFAULT '' NOT NULL,
    updated_at TIMESTAMP      DEFAULT SYSTIMESTAMP NOT NULL
);

CREATE TABLE login_attempts (
    id           NUMBER        GENERATED ALWAYS AS IDENTITY PRIMARY KEY,
    ip           VARCHAR2(45)  NOT NULL,
    success      NUMBER(1)     DEFAULT 0 NOT NULL,
    attempted_at TIMESTAMP     DEFAULT SYSTIMESTAMP NOT NULL
);

CREATE INDEX idx_login_ip_time ON login_attempts(ip, attempted_at DESC);
