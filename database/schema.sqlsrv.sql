-- ============================================================
-- ICT Services Monitor - SQL Server (T-SQL) Schema
-- Auto-executed by Migration::run() on every bootstrap.
-- Requires SQL Server 2012+ (for SEQUENCE / FETCH NEXT support)
-- ============================================================

-- monitors
IF OBJECT_ID('monitors', 'U') IS NULL
CREATE TABLE monitors (
    id             INT           NOT NULL IDENTITY(1,1),
    name           NVARCHAR(191) NOT NULL,
    type           NVARCHAR(50)  NOT NULL,
    target         NVARCHAR(255) NOT NULL,
    config         NVARCHAR(MAX) NOT NULL CONSTRAINT df_monitors_config DEFAULT '{}',
    enabled        BIT           NOT NULL CONSTRAINT df_monitors_enabled DEFAULT 1,
    check_interval INT           NOT NULL CONSTRAINT df_monitors_interval DEFAULT 300,
    created_at     DATETIME      NOT NULL CONSTRAINT df_monitors_created DEFAULT CURRENT_TIMESTAMP,
    updated_at     DATETIME      NOT NULL CONSTRAINT df_monitors_updated DEFAULT CURRENT_TIMESTAMP,
    CONSTRAINT pk_monitors PRIMARY KEY (id)
);

IF NOT EXISTS (SELECT * FROM sys.indexes WHERE name = 'idx_monitors_type' AND object_id = OBJECT_ID('monitors'))
    CREATE INDEX idx_monitors_type    ON monitors(type);

IF NOT EXISTS (SELECT * FROM sys.indexes WHERE name = 'idx_monitors_enabled' AND object_id = OBJECT_ID('monitors'))
    CREATE INDEX idx_monitors_enabled ON monitors(enabled);

-- check_results
IF OBJECT_ID('check_results', 'U') IS NULL
CREATE TABLE check_results (
    id            BIGINT        NOT NULL IDENTITY(1,1),
    monitor_id    INT           NOT NULL,
    status        NVARCHAR(20)  NOT NULL CONSTRAINT df_cr_status DEFAULT 'unknown',
    response_time FLOAT         NULL,
    message       NVARCHAR(MAX) NOT NULL CONSTRAINT df_cr_message DEFAULT '',
    checked_at    DATETIME      NOT NULL CONSTRAINT df_cr_checked DEFAULT CURRENT_TIMESTAMP,
    CONSTRAINT pk_check_results PRIMARY KEY (id),
    CONSTRAINT fk_cr_monitor FOREIGN KEY (monitor_id) REFERENCES monitors(id) ON DELETE CASCADE
);

IF NOT EXISTS (SELECT * FROM sys.indexes WHERE name = 'idx_results_monitor_time' AND object_id = OBJECT_ID('check_results'))
    CREATE INDEX idx_results_monitor_time ON check_results(monitor_id, checked_at DESC);

IF NOT EXISTS (SELECT * FROM sys.indexes WHERE name = 'idx_results_status' AND object_id = OBJECT_ID('check_results'))
    CREATE INDEX idx_results_status ON check_results(status);

-- alerts
IF OBJECT_ID('alerts', 'U') IS NULL
CREATE TABLE alerts (
    id              BIGINT        NOT NULL IDENTITY(1,1),
    monitor_id      INT           NOT NULL,
    status          NVARCHAR(20)  NOT NULL,
    message         NVARCHAR(MAX) NOT NULL CONSTRAINT df_alerts_message DEFAULT '',
    acknowledged    BIT           NOT NULL CONSTRAINT df_alerts_ack DEFAULT 0,
    created_at      DATETIME      NOT NULL CONSTRAINT df_alerts_created DEFAULT CURRENT_TIMESTAMP,
    acknowledged_at DATETIME      NULL,
    CONSTRAINT pk_alerts PRIMARY KEY (id),
    CONSTRAINT fk_alerts_monitor FOREIGN KEY (monitor_id) REFERENCES monitors(id) ON DELETE CASCADE
);

IF NOT EXISTS (SELECT * FROM sys.indexes WHERE name = 'idx_alerts_monitor' AND object_id = OBJECT_ID('alerts'))
    CREATE INDEX idx_alerts_monitor      ON alerts(monitor_id);

IF NOT EXISTS (SELECT * FROM sys.indexes WHERE name = 'idx_alerts_acknowledged' AND object_id = OBJECT_ID('alerts'))
    CREATE INDEX idx_alerts_acknowledged ON alerts(acknowledged, created_at DESC);

-- settings  ([skey] avoids any reserved-word collision in T-SQL)
IF OBJECT_ID('settings', 'U') IS NULL
CREATE TABLE settings (
    skey       NVARCHAR(100) NOT NULL,
    value      NVARCHAR(MAX) NOT NULL CONSTRAINT df_settings_value DEFAULT '',
    updated_at DATETIME      NOT NULL CONSTRAINT df_settings_updated DEFAULT CURRENT_TIMESTAMP,
    CONSTRAINT pk_settings PRIMARY KEY (skey)
);

-- login_attempts
IF OBJECT_ID('login_attempts', 'U') IS NULL
CREATE TABLE login_attempts (
    id           BIGINT       NOT NULL IDENTITY(1,1),
    ip           NVARCHAR(45) NOT NULL,
    success      BIT          NOT NULL CONSTRAINT df_la_success DEFAULT 0,
    attempted_at DATETIME     NOT NULL CONSTRAINT df_la_attempted DEFAULT CURRENT_TIMESTAMP,
    CONSTRAINT pk_login_attempts PRIMARY KEY (id)
);

IF NOT EXISTS (SELECT * FROM sys.indexes WHERE name = 'idx_login_ip_time' AND object_id = OBJECT_ID('login_attempts'))
    CREATE INDEX idx_login_ip_time ON login_attempts(ip, attempted_at DESC);
