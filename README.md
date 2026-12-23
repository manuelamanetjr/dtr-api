# dtr-api

A small PHP REST API that serves **employee records** and **Daily Time Record (DTR)** data from a local MySQL database. Built to run on **XAMPP 1.7.1 (Windows 7, PHP 5.2.9)** and consumed by the companion React Native app **`dtr-app`**.

---

## Table of Contents

- [Overview](#overview)
- [Requirements](#requirements)
- [File Structure](#file-structure)
- [Installation](#installation)
  - [1. Copy files](#1-copy-files)
  - [2. Start XAMPP services](#2-start-xampp-services)
  - [3. Enable Apache rewrites](#3-enable-apache-rewrites)
  - [4. Create the database](#4-create-the-database)
  - [5. Configure `config.php`](#5-configure-configphp)
  - [6. Verify the install](#6-verify-the-install)
- [Configuration Reference](#configuration-reference)
- [API Reference](#api-reference)
  - [GET `/health`](#get-health)
  - [GET `/employees`](#get-employees)
  - [GET `/dtr`](#get-dtr)
- [Data Model](#data-model)
- [How Hours Are Calculated](#how-hours-are-calculated)
- [Connecting from the Mobile App](#connecting-from-the-mobile-app)
- [Troubleshooting](#troubleshooting)
- [Known Limitations](#known-limitations)
- [Security Notes](#security-notes)

---

## Overview

`dtr-api` is the PHP replacement for the original Node.js backend. It exposes the same
endpoints and response shapes so the mobile app only needs a `BASE_URL` change.

Two main purposes:

1. Serve the **employee roster** so the mobile app can present a picker screen.
2. Serve **DTR data** for a given employee over a week, month, or custom date range,
   including paired IN/OUT punches and total hours.

The API is **read-only** — it does not record punches. It only reads from `tbl_employee`
and `tbl_in_dtr`.

---

## Requirements

| Component | Version | Notes |
|---|---|---|
| **OS** | Windows 7 SP1 or later | Tested on Windows 7 |
| **XAMPP** | 1.7.1 | Ships **PHP 5.2.9** + **MySQL 5.1.33** + **Apache 2.2** |
| **PHP extensions** | `mysqli` (must be enabled) | Verify with `diag.php` |
| **Browser** | Any modern browser | For testing |
| **Data** | MySQL dump of `tbl_employee`, `tbl_in_dtr` | Provided separately |

> **Important:** Because PHP 5.2.9 ships with OpenSSL 0.9.8 (from 2005), it **cannot
> establish TLS 1.2 connections**. This backend is designed to talk to the **local
> XAMPP MySQL server only** — not to TiDB Cloud, AWS RDS, or any remote DB requiring
> modern TLS.

---

## File Structure

```
dtr-api/
├── .htaccess        # URL rewriting  →  clean routes
├── README.md        # this file
├── config.php       # DB credentials, table names, timezone
├── db.php           # connection + shared helpers (pair_day, to_sec, send_json)
├── index.php        # front controller / router
├── employees.php    # GET /employees handler
├── dtr.php          # GET /dtr handler
└── diag.php         # OPTIONAL — diagnostic script, delete after setup
```

---

## Installation

### 1. Copy files

Place the `dtr-api` folder into XAMPP's `htdocs` directory:

```
C:\xampp\htdocs\dtr-api\
```

The final layout must include all 6 files listed above (plus `diag.php` temporarily).

> **Windows gotcha:** Notepad sometimes appends `.txt` to the filename. When saving
> `.htaccess`, either:
> - Use **Save As → "All Files"** and type `".htaccess"` **with the quotes**, OR
> - Open a command prompt: `copy nul .htaccess` then edit it.

### 2. Start XAMPP services

Open **XAMPP Control Panel** (`C:\xampp\xampp-control.exe`) and click **Start** for both:

- **Apache**
- **MySQL**

Both should show green `Running`.

> If Apache fails to start, port 80 is likely taken by IIS or Skype. Edit
> `C:\xampp\apache\conf\httpd.conf` and change `Listen 80` → `Listen 8080`.
> URLs then become `http://localhost:8080/dtr-api/…`.

### 3. Enable Apache rewrites

The `.htaccess` file needs **`mod_rewrite`** and **`AllowOverride`**.

1. Open `C:\xampp\apache\conf\httpd.conf` in Notepad.
2. Find and uncomment (remove leading `#`):
   ```
   LoadModule rewrite_module modules/mod_rewrite.so
   ```
3. Find the `<Directory "C:/xampp/htdocs">` block. Ensure `AllowOverride` is:
   ```
   AllowOverride All
   ```
4. Save and **restart Apache** from XAMPP Control Panel.

### 4. Create the database

Open **phpMyAdmin**: `http://localhost/phpmyadmin`

1. Click **Databases** → enter `readreplica` → **Create**
2. Click the new **`readreplica`** in the left sidebar
3. Click **Import** → choose your `.sql` dump → **Go**

If you don't have a dump, here's the minimum schema required:

```sql
CREATE TABLE tbl_employee (
  employee_number VARCHAR(20) PRIMARY KEY,
  first           VARCHAR(60) NOT NULL,
  last            VARCHAR(60) NOT NULL,
  mi              VARCHAR(10) DEFAULT NULL
);

CREATE TABLE tbl_in_dtr (
  id              INT AUTO_INCREMENT PRIMARY KEY,
  employee_number VARCHAR(20) NOT NULL,
  date_dtr        DATE NOT NULL,
  time_dtr        TIME NOT NULL,
  in_out_remarks  TINYINT NOT NULL,   -- 1 = IN, 0 = OUT
  INDEX (employee_number, date_dtr)
);
```

Add a few rows so you can test:

```sql
INSERT INTO tbl_employee (employee_number, first, last, mi) VALUES
  ('1001', 'Manuel', 'Amante', 'Jr'),
  ('1002', 'Anthony', 'Wenceslao', 'L');

INSERT INTO tbl_in_dtr (employee_number, date_dtr, time_dtr, in_out_remarks) VALUES
  ('1001', '2026-11-16', '07:02:00', 1),
  ('1001', '2026-11-16', '15:11:00', 0),
  ('1001', '2026-11-17', '07:00:00', 1),
  ('1001', '2026-11-17', '16:00:00', 0);
```

### 5. Configure `config.php`

Open `config.php` and match it to your environment:

```php
define('DB_HOST', '127.0.0.1');
define('DB_PORT', 3306);
define('DB_USER', 'root');
define('DB_PASS', '');                 // XAMPP default: empty
define('DB_NAME', 'readreplica');      // must match the DB created above

define('TBL_EMPLOYEES', 'tbl_employee');
define('TBL_DTR',       'tbl_in_dtr');

date_default_timezone_set('Asia/Manila');
```

### 6. Verify the install

Open in a browser:

| URL | Expected |
|---|---|
| `http://localhost/dtr-api/health` | `{"status":"ok","time":"…","php_version":"5.2.9"}` |
| `http://localhost/dtr-api/employees` | JSON array of employees |
| `http://localhost/dtr-api/dtr?mode=week&employee_number=1001&date=2026-11-17` | JSON with `days` and `total_hours` |

If `/employees` returns 404, try the fallback URL:

```
http://localhost/dtr-api/index.php?route=employees
```

- If **that** works → `mod_rewrite` isn't active (revisit step 3).
- If **that fails too** → check `C:\xampp\apache\logs\error.log`.

**After verifying**, delete `diag.php` — it exposes your DB host and credentials.

---

## Configuration Reference

| Constant | Default | Description |
|---|---|---|
| `DB_HOST` | `127.0.0.1` | MySQL server hostname. Use `127.0.0.1`, not `localhost`, to avoid slow Windows IPv6 fallbacks. |
| `DB_PORT` | `3306` | MySQL port (XAMPP default). |
| `DB_USER` | `root` | MySQL username. |
| `DB_PASS` | `''` | MySQL password. Empty string for default XAMPP. |
| `DB_NAME` | `readreplica` | Database name containing your DTR tables. |
| `TBL_EMPLOYEES` | `tbl_employee` | Employees table name. |
| `TBL_DTR` | `tbl_in_dtr` | DTR punch table name. |

The timezone is hard-coded to **`Asia/Manila` (`+08:00`)** to match the mobile app's
output expectations. If you move to a different region, update both
`date_default_timezone_set(...)` in `config.php` and the `SET time_zone` call inside
`db_connect()` in `db.php`.

---

## API Reference

All responses are **JSON**. All endpoints accept **`GET`** only.

### GET `/health`

Liveness + DB reachability probe.

**Request:**
```http
GET /dtr-api/health
```

**Response `200`:**
```json
{
  "status": "ok",
  "time": "2026-12-22 12:25:04",
  "php_version": "5.2.9"
}
```

No DB call is made here — it just proves Apache + PHP are up.

---

### GET `/employees`

Returns the full employee roster.

**Request:**
```http
GET /dtr-api/employees
```

**Response `200`:**
```json
[
  { "employee_number": "1001", "first": "Manuel", "last": "Amante", "mi": "Jr" },
  { "employee_number": "1002", "first": "Anthony", "last": "Wenceslao", "mi": "L" }
]
```

Ordered by `last ASC, first ASC`.

**Response `500` (example):**
```json
{ "error": "DB connect failed: MySQL server is not running. Start it in XAMPP Control Panel. (errno 2002)" }
```

---

### GET `/dtr`

The main endpoint. Fetches all punches in a date range for one employee, groups them
by day, pairs IN/OUT, and returns a per-day hours total.

**Query parameters:**

| Name | Required | Description |
|---|---|---|
| `mode` | ✅ | One of `week`, `month`, `range` |
| `employee_number` | ✅ | Employee to fetch |
| `date` | only `week` | Any date inside the desired week (defaults to today). Weekly range always **starts Monday, ends Sunday**. |
| `year` + `month` | only `month` | Both integers. `month` is 1-based (1 = January). |
| `start` + `end` | only `range` | Both `YYYY-MM-DD`. `start <= end`. Max span: 731 days. |

**Weekly example** (`2026-11-17` is a Tuesday; the response covers Mon Nov 16 → Sun Nov 22):
```http
GET /dtr-api/dtr?mode=week&employee_number=1001&date=2026-11-17
```

**Monthly example** (November 2026):
```http
GET /dtr-api/dtr?mode=month&employee_number=1001&year=2026&month=11
```

**Range example** (custom 15-day window):
```http
GET /dtr-api/dtr?mode=range&employee_number=1001&start=2026-11-01&end=2026-11-15
```

**Response `200`:**
```json
{
  "employee_number": "1001",
  "range": { "start": "2026-11-16", "end": "2026-11-22" },
  "days": [
    { "date": "2026-11-16", "in": "07:02:00", "out": "15:11:00", "hours": 8.15 },
    { "date": "2026-11-17", "in": "07:00:00", "out": "16:00:00", "hours": 9.00 },
    { "date": "2026-11-18", "in": null, "out": null, "hours": 0 },
    { "date": "2026-11-19", "in": "07:01:30", "out": null, "hours": 0 }
  ],
  "total_hours": 17.15
}
```

**Notes:**

- **`days` always contains every date** in the requested range, even those with no
  punches (they get `in: null, out: null, hours: 0`).
- **`in` and `out` are `HH:MM:SS` strings** (or `null`). They're returned as-is from
  `tbl_in_dtr.time_dtr`.
- **If only `in` or only `out` exists for a day**, `hours` is `0`. Both are required
  to compute a duration.
- **`total_hours`** is the sum of `hours` across all returned days, rounded to 2
  decimals.

**Response `400` (validation failed):**
```json
{ "error": "year and month required for mode=month" }
```

**Response `500` (query failed):**
```json
{ "error": "Query failed: Unknown column 'foo' in 'field list'" }
```

---

## Data Model

### `tbl_employee`

| Column | Type | Notes |
|---|---|---|
| `employee_number` | `VARCHAR(20)` PK | Unique employee ID |
| `first` | `VARCHAR(60)` | Given name |
| `last` | `VARCHAR(60)` | Family name |
| `mi` | `VARCHAR(10)` | Middle initial (nullable) |

### `tbl_in_dtr`

| Column | Type | Notes |
|---|---|---|
| `id` | `INT` PK AUTO_INCREMENT | Primary key |
| `employee_number` | `VARCHAR(20)` | Foreign key → `tbl_employee.employee_number` |
| `date_dtr` | `DATE` | Calendar day of the punch |
| `time_dtr` | `TIME` | `HH:MM:SS` punch time |
| `in_out_remarks` | `TINYINT` | **`1` = IN**, **`0` = OUT** |

> **Tip:** Add `INDEX (employee_number, date_dtr)` for fast range queries on large tables.
> The endpoint filters by both columns.

---

## How Hours Are Calculated

The pairing algorithm (`pair_day` in `db.php`) works like this:

1. **Sort punches by `time_dtr`** ascending within a single calendar day.
2. **`in`** = the **first** punch with `in_out_remarks = 1`.
3. **`out`** = the **last** punch with `in_out_remarks = 0`.
4. **`hours`** = `(out − in) / 3600` rounded to 2 decimals, **only if `out > in`**.
5. **If either is missing** (or `out <= in`), `hours = 0`.

**Example 1 — normal day:**
```
07:02:00 (IN) → 15:11:00 (OUT)
= (15*3600 + 11*60) − (7*3600 + 2*60) = 54660 − 25320 = 29340s = 8.15 hours ✅
```

**Example 2 — multiple IN/OUT pairs (e.g. lunch break):**
```
07:00 IN, 12:00 OUT, 13:00 IN, 16:00 OUT
→ in = 07:00, out = 16:00, hours = 9.00
(The middle OUT and IN are ignored — only first-IN + last-OUT matter.)
```

**Example 3 — only IN (forgot to punch out):**
```
07:00 IN, no OUT → in = 07:00, out = null, hours = 0
```

> The backend does **not** apply overtime, undertime, absence, or Sunday-OT logic.
> Those are computed **client-side** in the mobile app (`DTRScreen.js → getHours()`).
> The PHP backend is a **dumb data provider** — it only pairs punches and sums raw
> durations.

---

## Connecting from the Mobile App

The React Native app (`dtr-app`) currently points to the old Node.js backend. Change
one line in `api.js`:

```js
// Before
// export const BASE_URL = 'http://192.168.44.200:3000/api';

// After — replace with your Windows 7 machine's LAN IP
export const BASE_URL = 'http://192.168.44.200/dtr-api';

// If Apache is on port 8080:
// export const BASE_URL = 'http://192.168.44.200:8080/dtr-api';
```

**Finding the LAN IP** on Windows 7:

1. Open **Command Prompt**
2. Type `ipconfig` → look for **IPv4 Address** under your active network adapter
   (typically `192.168.x.x` or `10.0.x.x`)

**Windows Firewall** — allow Apache to be reachable from other devices on the LAN:

1. Control Panel → Windows Firewall → **Allow a program through Windows Firewall**
2. Add `C:\xampp\apache\bin\httpd.exe`
3. Confirm the phone and PC are on the **same Wi-Fi network / subnet**

**Verifying from the phone's browser** first is a good sanity check:
```
http://<PC-IP>/dtr-api/health
```
If that returns `{"status":"ok",…}`, the mobile app will work too.

The API paths (`/employees`, `/dtr`) and query parameters are unchanged from the Node
version, so **no other mobile code needs updating**.

---

## Troubleshooting

### `/employees` returns `{"error":"DB connect failed: "}` (empty message)

**Cause:** The old OO-style `$conn->real_connect()` on PHP 5.2.9 sometimes leaves
`connect_error` empty. 

**Fix:** Ensure `db.php` uses the **procedural** `mysqli_connect()` (already the case
in the current version). If you still see it, run `diag.php` — see below.

### `/employees` returns `{"error":"Query failed: Unknown column 'employee_number'"}`

Your `tbl_employee` uses different column names than the code expects. Run:

```sql
DESCRIBE tbl_employee;
DESCRIBE tbl_in_dtr;
```

Compare to the schema in [Data Model](#data-model). If names differ, either:

- **Option A:** `ALTER TABLE` to rename columns to match the code, or
- **Option B:** Edit `employees.php` / `dtr.php` to select your actual columns.

### 404 when hitting `/dtr-api/employees`

`mod_rewrite` isn't running, or `.htaccess` isn't being read.

**Quick test:** try `http://localhost/dtr-api/index.php?route=employees`

- If **that works**, revisit step 3 of Installation — `mod_rewrite` or `AllowOverride`.
- If **that fails too**, check `C:\xampp\apache\logs\error.log` for the actual error.

### Apache won't start

Likely port 80 conflict (IIS, Skype, another web server).

- Edit `C:\xampp\apache\conf\httpd.conf`
- Change `Listen 80` → `Listen 8080`
- Restart Apache, update your URLs to `:8080`

### `mysqli extension loaded: NO` (shown in `diag.php`)

Enable it in `C:\xampp\php\php.ini`:

1. Find `;extension=php_mysqli.dll` → remove the `;`
2. Confirm `extension_dir = "C:\xampp\php\ext"` (no `;` in front)
3. Save → restart Apache

### Diagnostic script

Create `diag.php` in the `dtr-api/` folder (or use the one bundled) and open
`http://localhost/dtr-api/diag.php`. It prints:

- PHP version
- Whether `mysqli` is loaded
- Config values (host, user, database)
- Server-level connection result
- Database-level connection result
- List of available databases and tables in `readreplica`

**Delete `diag.php` after setup** — it leaks DB info.

---

## Known Limitations

| Limitation | Reason | Workaround |
|---|---|---|
| Cannot connect to TiDB Cloud / AWS RDS | PHP 5.2.9 ships with OpenSSL 0.9.8 (no TLS 1.2) | Use local XAMPP MySQL only |
| No `http_response_code()` | Added in PHP 5.4 | Use raw `header('HTTP/1.1 …')` (already in the code) |
| No short array `[]` syntax | Added in PHP 5.4 | Use `array(...)` (already in the code) |
| No `??` null-coalescing | Added in PHP 7.0 | Use `isset($x) ? $x : $default` (already in the code) |
| No `__DIR__` magic constant | Added in PHP 5.3 | Use `dirname(__FILE__)` (already in the code) |
| Slow startup on Windows | `localhost` resolves via IPv6 first | Use `127.0.0.1` in `config.php` (already set) |

---

## Security Notes

This API is designed for a **trusted LAN** (office Wi-Fi). If you expose it beyond
that, apply these changes first:

1. **Add authentication.** Currently anyone who can reach the server can read
   every employee's DTR. Add a simple HTTP Basic Auth in `.htaccess`:

   ```apache
   AuthType Basic
   AuthName "DTR API"
   AuthUserFile C:\xampp\htdocs\dtr-api\.htpasswd
   Require valid-user
   ```
   Create the password file with `C:\xampp\apache\bin\htpasswd -c .htpasswd admin`,
   then add `Authorization: Basic …` in the mobile app's axios interceptor.

2. **Use HTTPS.** Apache + a self-signed cert is enough for LAN use. The mobile
   app's `BASE_URL` becomes `https://…`.

3. **Restrict CORS.** Currently `Access-Control-Allow-Origin: *` — change to your
   app's origin if exposing over the internet.

4. **Never expose `diag.php`** in production. Delete it after setup.

5. **Rotate the DB root password.** Running MySQL as `root` with an empty password
   is fine for a dev box, but not recommended if the machine is shared.

---

## Changelog

### v1.0.0 — initial PHP port

- Full port of the Node.js `/employees` and `/dtr` endpoints.
- Weekly range starts **Monday** (matches recent mobile change).
- Monday–Sunday, monthly, and custom range modes all supported.
- Timezone: `Asia/Manila` (`+08:00`).
- Procedural `mysqli` throughout for PHP 5.2 compatibility.

---

## License

Internal project — not licensed for external distribution.

---

## Contact

Maintained by the DTR project team. For issues, contact the developer or file an
issue in the companion `dtr-app` repository.
