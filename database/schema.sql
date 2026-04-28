-- ============================================================
-- ICT Services Monitor - MySQL Schema
-- Auto-executed by Migration::run() on every bootstrap.
-- ============================================================

CREATE TABLE IF NOT EXISTS monitors (
    id             INT UNSIGNED NOT NULL AUTO_INCREMENT,
    name           VARCHAR(191) NOT NULL,
    type           VARCHAR(50) NOT NULL,
    target         VARCHAR(255) NOT NULL,
    config         LONGTEXT NOT NULL,
    enabled        TINYINT(1) NOT NULL DEFAULT 1,
    check_interval INT UNSIGNED NOT NULL DEFAULT 300,
    created_at     DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
    updated_at     DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
    PRIMARY KEY (id),
    KEY idx_monitors_type (type),
    KEY idx_monitors_enabled (enabled)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS check_results (
    id            BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
    monitor_id    INT UNSIGNED NOT NULL,
    status        VARCHAR(20) NOT NULL DEFAULT 'unknown',
    response_time DOUBLE DEFAULT NULL,
    message       TEXT NOT NULL,
    checked_at    DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
    PRIMARY KEY (id),
    KEY idx_results_monitor_time (monitor_id, checked_at),
    KEY idx_results_status (status),
    CONSTRAINT fk_check_results_monitor
        FOREIGN KEY (monitor_id) REFERENCES monitors(id) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS alerts (
    id              BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
    monitor_id      INT UNSIGNED NOT NULL,
    status          VARCHAR(20) NOT NULL,
    message         TEXT NOT NULL,
    acknowledged    TINYINT(1) NOT NULL DEFAULT 0,
    created_at      DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
    acknowledged_at DATETIME DEFAULT NULL,
    PRIMARY KEY (id),
    KEY idx_alerts_monitor (monitor_id),
    KEY idx_alerts_acknowledged (acknowledged, created_at),
    CONSTRAINT fk_alerts_monitor
        FOREIGN KEY (monitor_id) REFERENCES monitors(id) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS settings (
    skey       VARCHAR(100) NOT NULL,
    `value`    TEXT NOT NULL,
    updated_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
    PRIMARY KEY (skey)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS login_attempts (
    id           BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
    ip           VARCHAR(45) NOT NULL,
    success      TINYINT(1) NOT NULL DEFAULT 0,
    attempted_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
    PRIMARY KEY (id),
    KEY idx_login_ip_time (ip, attempted_at)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
