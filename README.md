# Jobix — Recruitment & Job Portal System

> A role-based recruitment platform built with **PHP 8**, **MySQL**, **Bootstrap 5**, and vanilla JavaScript.

![PHP](https://img.shields.io/badge/PHP_8-777BB4?style=flat-square&logo=php&logoColor=white)
![MySQL](https://img.shields.io/badge/MySQL-4479A1?style=flat-square&logo=mysql&logoColor=white)
![Bootstrap](https://img.shields.io/badge/Bootstrap_5-7952B3?style=flat-square&logo=bootstrap&logoColor=white)
![JavaScript](https://img.shields.io/badge/JavaScript-111827?style=flat-square&logo=javascript&logoColor=F7DF1E)

## Overview

**Jobix** is a full-stack recruitment platform covering the hiring workflow, from job publishing to candidate applications and administration.

It provides separate experiences for administrators, companies, and candidates, supported by PHP server-side logic and a relational MySQL database.

The project demonstrates role-based access control, authentication, CRUD operations, application tracking, notifications, dashboard analytics, and web-security mechanisms.


## Screenshots

| Homepage | Find Jobs |
|---|---|
| ![Jobix Homepage](screenshots/homepage.png) | ![Find Jobs](screenshots/find-jobs.png) |

| Company Dashboard | Admin Dashboard |
|---|---|
| ![Company Dashboard](screenshots/company-dashboard.png) | ![Admin Dashboard](screenshots/admin-dashboard.png) |


## Role-Based Experience

| Role | Core workflow |
|---|---|
| **Admin** | Monitor analytics and manage users, companies, jobs, categories, and applications |
| **Company** | Publish and manage jobs, review applications, and maintain a company profile |
| **Candidate** | Discover jobs, apply with a resume and cover letter, save jobs, and track application status |

---

## Features

| Module | Features |
|---|---|
| **Authentication** | Registration, login, logout, session management, CSRF protection |
| **Admin** | Dashboard analytics, user/company/job/category/application management |
| **Company** | Create, edit, and delete jobs; review applications; update application statuses; manage company profile |
| **Candidate** | Browse and search jobs, apply with resumes and cover letters, save jobs, manage profile, track applications |
| **Notifications** | In-app notifications and notification management |
| **Dashboards** | Role-specific statistics, activity summaries, and Chart.js visualizations |
| **Job Management** | Search, filters, salary validation, job status management |
| **Resume Handling** | Validated uploads and authenticated, authorized resume downloads |

---


## Project Structure

```text
jobix/
├── admin/                  Admin dashboard and management pages
├── api/                    AJAX endpoints
├── auth/                   Login, registration, and logout
├── candidate/              Candidate workflows
├── company/                Company workflows
├── config/                 Application and database configuration
├── core/                   Authentication, helpers, and shared logic
│   └── login_throttle.php   Login rate limiting
├── public/
│   ├── css/app.css          Main stylesheet
│   ├── js/app.js            Main JavaScript
│   └── uploads/             Public uploads, such as logos and avatars
├── views/partials/          Shared layout components
├── migrations/
│   └── 001_login_attempts.sql   Login rate-limit table migration
├── screenshots/
│   ├── homepage.png
│   ├── find-jobs.png
│   ├── company-dashboard.png
│   └── admin-dashboard.png
├── index.php                Public landing page
├── 404.php                  Custom not-found page
├── download.php             Protected resume downloads
├── database.sql             Database schema and sample data
├── CHANGELOG.md             Project change history
├── .htaccess                Apache configuration and security rules
├── .gitignore               Git exclusions
└── README.md
```

**Important storage note:** Private candidate resumes are stored outside the public web directory at `C:/xampp/data/jobix/resumes/`. The path is configured using `RESUME_STORAGE_PATH` in `config/config.php`.

---

## Security & Reliability

The application includes several security and reliability mechanisms:

- **Password security:** Passwords are hashed using PHP's `password_hash()` and verified using `password_verify()`.
- **Session management:** Session-based authentication and account-deactivation checks.
- **CSRF protection:** Token generation and verification for protected requests.
- **SQL injection protection:** PDO prepared statements and parameterized database operations.
- **Access control:** Role-based authorization and ownership checks for protected resources.
- **Resume protection:** File validation, private storage, and authenticated downloads with authorization checks.
- **URL validation:** Restricts supported profile URLs to HTTP and HTTPS.
- **Safe error handling:** Generic user-facing errors with technical details logged privately.
- **Apache protection:** Custom 404 handling, directory listing restrictions, and upload-directory protection.
- **Database reliability:** Transactions for critical application and saved-job operations, plus application status transition validation.

These mechanisms have undergone implementation reviews and selected functional tests. They should not be interpreted as a comprehensive security certification or penetration test.

---

## Technology Stack

| Area | Technology |
|---|---|
| Backend | PHP 8 |
| Database | MySQL / MariaDB |
| Database access | PDO |
| Frontend | HTML5, CSS3, Bootstrap 5.3, JavaScript |
| Icons | Bootstrap Icons |
| Charts | Chart.js 4 |
| Fonts | Inter and Manrope |
| Local server | Apache via XAMPP |

---

## Database Tables

| Table | Purpose |
|---|---|
| `users` | Accounts and roles |
| `companies` | Company profiles |
| `candidates` | Candidate profiles |
| `job_categories` | Job category taxonomy |
| `jobs` | Job listings |
| `applications` | Candidate job applications |
| `saved_jobs` | Saved job records |
| `notifications` | In-app notification records |
| `login_attempts` | Login rate-limit counters (no emails or IPs stored) |

---

## Design System

Jobix uses a modern, responsive interface with a restrained organic-tech visual direction.

**Core palette:**

| Color | Hex | Usage |
|---|---|---|
| Cyber Teal | `#13B8A6` | Primary accent |
| Aqua Foam | `#D5F2E9` | Subtle surfaces |
| Clay Brown | `#B77C62` | Secondary accent |
| Soft Butter | `#F4E5A8` | Highlight accent |
| Forest Graphite | `#203C36` | Headings and navigation |
| Ink Berry | `#633B53` | Supporting accent |
| Mist Gray | `#E9EFEC` | Borders and muted surfaces |
| Cloud Tint | `#F6FAF8` | Page background |

**Typography:** Manrope for headings and Inter for body text.

The interface uses consistent components, subtle shadows, responsive layouts, and clear visual hierarchy across candidate, company, and admin experiences.

---

## Installation (XAMPP)

### Requirements

- Windows
- XAMPP with Apache, PHP 8+, and MySQL/MariaDB
- PHP extensions: PDO, PDO MySQL, Fileinfo, and ZipArchive
- Apache `mod_rewrite` enabled
- PHP CLI available for local password setup

### Step 1 — Place the Project

Place the project files directly inside:

```text
C:\xampp\htdocs\jobix\
```

The project root should contain `index.php`, `config/`, `admin/`, `candidate/`, and the other application directories.

### Step 2 — Create and Import the Database

1. Start Apache and MySQL in XAMPP.
2. Open `http://localhost/phpmyadmin`.
3. Create a database named `hirehub`.
4. Select the database.
5. Open the **Import** tab.
6. Choose `database.sql` and click **Import** or **Go**.

A fresh installation using `database.sql` already creates the `login_attempts` table used by the login rate limiter. If you are upgrading an existing database that was imported before this table existed, run `migrations/001_login_attempts.sql` once through phpMyAdmin (select the `hirehub` database, open the SQL tab, paste or import the file, then execute).

The database name remains `hirehub`; it does not need to match the public project name.

### Step 3 — Configure the Application

Open `config/config.php` and check the local settings:

```php
define('DB_HOST', 'localhost');
define('DB_NAME', 'hirehub');
define('DB_USER', 'root');
define('DB_PASS', '');
define('DB_CHARSET', 'utf8mb4');

define('BASE_URL', 'http://localhost/jobix');

define('RESUME_STORAGE_PATH', 'C:/xampp/data/jobix/resumes/');
```

Keep the existing `BASE_PATH`, upload settings, and other application constants intact.

Make sure the resume storage directory exists and is writable by PHP.

**Login rate-limit secret:** Create `config/config.local.php` (git-ignored) defining `RATE_LIMIT_SECRET`. Generate a fresh 64-character hexadecimal secret:

```powershell
C:\xampp\php\php.exe -r "echo bin2hex(random_bytes(32));"
```

Then create `config/config.local.php` with a placeholder value (never commit the real secret):

```php
<?php
define('RATE_LIMIT_SECRET', 'PASTE_GENERATED_64_HEX_CHAR_SECRET_HERE');
```

`config/config.local.php` is git-ignored and must not be committed.

### Step 4 — Open Jobix

Visit:

**http://localhost/jobix/**

---

## Local Account Setup

No sample passwords are published. Accounts seeded by `database.sql` have disabled password hashes and cannot sign in until you set your own password.

**For a new company or candidate:** Use the Register page.

**For an admin or seeded account:**

1. Choose a long, unique password (at least 16 characters).
2. Open PowerShell and generate a password hash:

```powershell
$secure = Read-Host "New password" -AsSecureString
[Net.NetworkCredential]::new('', $secure).Password | & "C:\xampp\php\php.exe" -r "echo password_hash(trim(fgets(STDIN)), PASSWORD_DEFAULT);"
Remove-Variable secure
```

3. Copy the generated hash.
4. Open phpMyAdmin, select the `hirehub` database, and open the SQL tab.
5. Run the following query, replacing the hash and email with the correct values:

```sql
UPDATE users
SET password = 'PASTE_HASH_HERE'
WHERE email = 'admin@hirehub.com';
```

6. Sign in using the selected email and your new password.

Change the email address in the query if you are enabling another seeded account. Check `database.sql` for the available sample accounts.

**Optional demo login panel (local use only):**

The demo panel is disabled by default. To enable it locally, create `config/config.local.php` with:

```php
<?php
define('SHOW_DEMO_LOGINS', true);
```

The demo panel fills in sample email addresses only; it does not populate passwords.

Do not commit local configuration files, password hashes, or database exports.

---

## Troubleshooting

| Problem | What to check |
|---|---|
| Page not found | Confirm Apache is running and the project is in `C:\xampp\htdocs\jobix\` |
| Broken links or redirects | Check `BASE_URL` in `config/config.php` and `RewriteBase /jobix/` in `.htaccess` |
| Database connection error | Confirm MySQL is running, the `hirehub` database exists, and credentials are correct |
| Resume upload fails | Check Fileinfo, ZipArchive, upload limits, and resume storage permissions |
| Resume download denied | Confirm the user is logged in and authorized to access that resume |

---

## Project Focus

Jobix was developed as a portfolio-ready full-stack project to demonstrate how interface design, application logic, user roles, security mechanisms, and relational data work together in a recruitment system.

**Built by Muhammad Affan · ByteForge Studio**

[GitHub Profile](https://github.com/byteforge-affan) · [Portfolio](https://byteforge-affan-portfolio.netlify.app/)