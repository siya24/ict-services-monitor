# ICT Services Monitor

A PHP-based dashboard for monitoring organizational ICT services — networks, servers, databases, antivirus, end-user devices, and VPN connections.

![PHP](https://img.shields.io/badge/PHP-8.1%2B-blue?logo=php)
![Bootstrap](https://img.shields.io/badge/Bootstrap-5.3-purple?logo=bootstrap)
![SQLite](https://img.shields.io/badge/SQLite-3-green?logo=sqlite)
![License](https://img.shields.io/badge/license-MIT-green)

---

## Features

| Module | Checks |
|---|---|
| **Network** | ICMP ping, HTTP/HTTPS availability, TCP port checks |
| **Servers** | Ping, TCP port (SSH/RDP/HTTP), HTTP health endpoints with JSON metrics |
| **Databases** | MySQL, PostgreSQL, Microsoft SQL Server, SQLite connection tests |
| **Antivirus** | Management console availability, REST API status & definition age |
| **Devices** | Computer/printer network presence via ping, TCP, or ARP |
| **VPN** | Gateway ping, TCP port (OpenVPN/IPSec/SSL-VPN), management API state |

**Dashboard highlights:**
- Live summary cards (Online / Offline / Warning / Unknown)
- Response time line chart per monitor
- Status breakdown donut chart
- Alert management with acknowledgement
- Auto-refresh every 30 seconds
- Dark theme UI (Bootstrap 5.3)
- Simple password-protected login

---

## Requirements

- PHP 8.1+
- Extensions: `pdo_sqlite`, `curl`
- Optional: `pdo_mysql`, `pdo_pgsql`, `pdo_sqlsrv` for database monitoring
- Web server: Apache / Nginx / PHP built-in server

---

## Installation

### 1. Clone the repository

```bash
git clone https://github.com/siya24/ict-services-monitor.git
cd ict-services-monitor
```

### 2. Configure the environment

```bash
cp .env.example .env
```

Edit `.env` and set at minimum:

```ini
ADMIN_PASSWORD="your-secure-password"
SESSION_SECRET="a-random-secret-string"
APP_TIMEZONE="Africa/Johannesburg"
```

For LDAP / Active Directory authentication add:

```ini
# Auth mode: local | ldap | hybrid
AUTH_MODE="hybrid"

LDAP_HOST="dc01.corp.example.com"
LDAP_PORT="389"
LDAP_BASE_DN="DC=corp,DC=example,DC=com"
LDAP_DOMAIN="corp.example.com"
# Service account for pre-search bind (recommended)
LDAP_SERVICE_USER="svc_ict_monitor@corp.example.com"
LDAP_SERVICE_PASSWORD="SvcAccountPassword"
LDAP_USE_TLS="false"
# Restrict access to a specific AD group (leave empty = any AD user)
LDAP_ALLOWED_GROUPS="ICT Monitoring Users"
```

### 3. Run setup

```bash
# Via browser
http://localhost/setup.php

# OR via CLI
php setup.php
```

This creates the SQLite database and seeds demo monitors.

### 4. Start the development server

```bash
php -S localhost:8081
```

Then open [http://localhost:8081](http://localhost:8081).

---

## Web Server Configuration

### Apache (`.htaccess`)

```apache
RewriteEngine On
RewriteRule ^$ /views/dashboard.php [L]
DirectoryIndex index.php
```

### Nginx

```nginx
root /var/www/ict-services-monitor;
index index.php;

location / {
    try_files $uri $uri/ /index.php$is_args$args;
}

location ~ \.php$ {
    fastcgi_pass unix:/run/php/php8.1-fpm.sock;
    include fastcgi_params;
    fastcgi_param SCRIPT_FILENAME $document_root$fastcgi_script_name;
}
```

---

## Scheduled Checks (Cron)

### Linux / macOS

```bash
# /etc/cron.d/ict-monitor
*/5 * * * * www-data php /var/www/ict-services-monitor/cron/monitor.php >> /var/log/ict-monitor.log 2>&1
```

### Windows Task Scheduler

- **Program:** `php`
- **Arguments:** `C:\path\to\ict-services-monitor\cron\monitor.php`
- **Trigger:** Every 5 minutes

---

## Monitor Configuration

When adding a monitor via the UI, the **Configuration (JSON)** field accepts these options per type:

### Network

```json
{
  "type": "ping",
  "timeout": 5
}
```

```json
{
  "type": "http",
  "expected_code": 200,
  "timeout": 10
}
```

```json
{
  "type": "tcp",
  "port": 443
}
```

### Server

```json
{
  "type": "http",
  "scheme": "https",
  "health_path": "/health",
  "port": 443,
  "cpu_threshold": 90,
  "disk_threshold": 85,
  "ram_threshold": 90
}
```

### Database

```json
{
  "driver": "mysql",
  "port": 3306,
  "dbname": "production",
  "username": "monitor",
  "password": "secret"
}
```

Supported drivers: `mysql`, `pgsql`, `sqlsrv`, `sqlite`

### Antivirus

```json
{
  "type": "api",
  "api_key": "your-key",
  "expected_key": "status",
  "expected_val": "active",
  "max_definition_age": 48
}
```

### VPN

```json
{
  "type": "tcp",
  "port": 1194
}
```

```json
{
  "type": "api",
  "api_url": "https://vpn.example.com/api/status",
  "api_key": "your-key",
  "expected_state": "connected"
}
```

### Device / Computer

```json
{
  "type": "ping",
  "location": "Finance Department",
  "mac": "AA:BB:CC:DD:EE:FF"
}
```

```json
{
  "type": "tcp",
  "port": 3389,
  "location": "IT Office"
}
```

---

## API Reference

All endpoints require an active session (login first via `POST /api/?action=login`).

| Method | Action | Description |
|---|---|---|
| GET | `status` | Full dashboard data (monitors + summary + alert count) |
| GET | `monitors` | List all monitors |
| GET | `run_check&id=N` | Run a single check |
| GET | `run_all` | Run all enabled checks |
| GET | `alerts&limit=50` | Recent alerts |
| GET | `history&monitor_id=N&limit=100` | Check history for a monitor |
| POST | `add_monitor` | Create a new monitor |
| POST | `update_monitor` | Update a monitor |
| POST | `delete_monitor` | Delete a monitor |
| POST | `acknowledge&id=N` | Acknowledge an alert |
| POST | `login` | Authenticate `{ "password": "..." }` |
| GET | `logout` | Invalidate session |

---

## Project Structure

```
ict-services-monitor/
├── index.php              Entry point — redirects to dashboard or login
├── bootstrap.php          Autoloader + config + DB init
├── setup.php              First-run DB setup & demo data
├── config/
│   └── app.php            Configuration loader (.env)
├── src/
│   ├── Core/
│   │   ├── BaseMonitor.php   Abstract base with runCheck() + alerting
│   │   ├── Database.php      SQLite PDO wrapper (singleton)
│   │   └── Logger.php        Daily rotating file logger
│   └── Monitors/
│       ├── NetworkMonitor.php
│       ├── ServerMonitor.php
│       ├── DatabaseMonitor.php
│       ├── AntivirusMonitor.php
│       ├── VPNMonitor.php
│       └── DeviceMonitor.php
├── api/
│   └── index.php          JSON REST API router
├── views/
│   ├── login.php
│   ├── dashboard.php
│   ├── network.php
│   ├── servers.php
│   ├── databases.php
│   ├── antivirus.php
│   ├── devices.php
│   ├── vpn.php
│   ├── alerts.php
│   ├── settings.php
│   ├── layout/
│   │   ├── header.php
│   │   └── footer.php
│   └── partials/
│       └── monitor_list.php
├── assets/
│   ├── css/app.css
│   └── js/app.js
├── cron/
│   └── monitor.php        Scheduled check runner
└── storage/               SQLite DB + logs (git-ignored)
```

---

## Security Notes

- The admin password is hashed with `hash_equals()` on comparison — safe against timing attacks.
- All database parameters are bound via PDO prepared statements — no SQL injection.
- Output is escaped with `htmlspecialchars()` everywhere.
- API endpoints return `401` for unauthenticated requests.
- Change `ADMIN_PASSWORD` and `SESSION_SECRET` in `.env` before production use.
- Consider placing the application behind HTTPS in production.

---

## License

MIT License — see [LICENSE](LICENSE) for details.
