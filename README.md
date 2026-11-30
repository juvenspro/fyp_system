# Final Year Project Monitoring System
## University / College Edition

A complete PHP-based system for managing student Final Year Projects (FYP) on XAMPP.

---

## 📁 System Architecture

```
fyp_system/
├── index.php                 ← Entry point (auto-redirects)
├── notifications.php         ← All users: notifications
├── profile.php               ← All users: profile management
│
├── auth/
│   ├── login.php             ← Login page
│   └── logout.php
│
├── config/
│   ├── db.php                ← Database connection (PDO)
│   ├── session.php           ← Auth helpers, CSRF, flash messages
│   └── helpers.php           ← Utility functions
│
├── includes/
│   ├── header.php            ← Sidebar + topbar layout
│   └── footer.php            ← Closing tags + JS
│
├── assets/
│   ├── css/style.css         ← Full design system
│   ├── logo.jpg              ← ⬅ PLACE YOUR LOGO HERE
│   └── uploads/              ← Auto-created upload folder
│
├── admin/                    ← Admin role pages
├── hod/                      ← HoD role pages
├── supervisor/               ← Supervisor role pages
├── student/                  ← Student role pages
├── industry/                 ← Industry reviewer pages
├── librarian/                ← Librarian pages
│
└── database/
    └── fyp_system.sql        ← Full database schema + seed data
```

---

## ⚙️ Installation Steps

### Step 1: Install & Start XAMPP
1. Download XAMPP from https://www.apachefriends.org/
2. Start **Apache** and **MySQL** from the XAMPP Control Panel

### Step 2: Copy Files
Copy the entire `fyp_system` folder to:
```
C:\xampp\htdocs\fyp_system\
```

### Step 3: Create Database
1. Open **phpMyAdmin**: http://localhost/phpmyadmin
2. Click **New** → Database name: `fyp_system` → Create
3. Click the `fyp_system` database → **Import** tab
4. Choose file: `fyp_system/database/fyp_system.sql`
5. Click **Go**

### Step 4: Configure Database (if needed)
Configure account and database credentials locally before running the application.
```php
define('DB_HOST', 'localhost');
define('DB_USER', 'root');
Configure account and database credentials locally before running the application.
define('DB_NAME', 'fyp_system');
```

### Step 5: Add Your Logo
Copy your logo file to:
```
assets/logo.jpg
```
The system uses this automatically for the login page and sidebar.

### Step 6: Access the System
Open: **http://localhost/fyp_system**

---

## 👥 Default Login

After setup, use Admin to create all users. The system ships with seed data only.

**Admin Login:**
Configure account and database credentials locally before running the application.
Configure account and database credentials locally before running the application.

Configure account and database credentials locally before running the application.

---

## 🔐 User Roles & Permissions

| Role | Access |
|------|--------|
| **Admin** | Everything: users, departments, sessions, criteria, reports, logs |
| **HoD** | Department proposals, assign supervisors, schedule panels, view all projects |
| **Supervisor** | Review proposals, comment on progress, submit marks & reviews, approve corrections |
| **Student** | Submit proposals, upload progress, view corrections, submit to library |
| **Industry** | Review assigned projects, post comments, approve projects |
| **Librarian** | Accept/reject library submissions, manage collection |

---

## 🔄 Complete FYP Workflow

```
1. PROPOSAL
   Student submits → HoD assigns supervisor → Supervisor approves/rejects
   → HoD makes final decision → Project created

2. DEVELOPMENT
   Student uploads progress → Supervisor + Industry review & comment
   → All approve → HoD monitors everything

3. PANEL PRESENTATION
   HoD schedules presentation → Assigns President, Assessor, Supervisor
   → Each panel member submits marks (total /100) + written review

4. CORRECTIONS
   Student addresses panel review → Uploads corrected document
   → Assessor approves or rejects with comments

5. LIBRARY SUBMISSION
   Student submits final document → Librarian accepts → Assigns accession number
   → Project added to library collection
```

---

## 🎨 Customizing Colors / Theme

### Option 1: Upload Your Logo (Recommended)
1. Login as Admin → **Settings** → Upload Logo
2. The system uses deep navy (`#1a3a5c`) by default — match your logo colors

### Option 2: Change CSS Variables
Edit `assets/css/style.css`, find `:root` at the top:
```css
:root {
    --primary:        #1a3a5c;   /* Sidebar background */
    --primary-dark:   #0f2338;   /* Hover states */
    --primary-light:  #2d6a9f;   /* Accent elements */
    --accent:         #3b9edd;   /* Buttons, links */
    ...
}
```

### Option 3: Admin Settings Panel
Admin → Settings → Theme Colors — pick from presets or enter hex codes.

---

## 📋 Admin Quick-Start Guide

After first login:

1. **Add Departments**: Admin → Departments → Add
2. **Add Academic Session**: Admin → Academic Sessions → Add (set as Active)
3. **Add Users**: Admin → Users → Add New User
   - Add your HoDs (assign to departments)
   - Add Supervisors (assign to departments)
   - Add Industry reviewers
   - Add Librarian
   - Add Students (give each a Student ID)
4. **Configure Marking**: Admin → Marking Criteria (default 6 criteria = 100 marks total)
5. **Test login** with a student account, submit a proposal

---

## 📤 File Upload Notes

- Files are saved to `assets/uploads/`
- Ensure this folder has write permissions:
  - Windows: usually fine on XAMPP
  - Linux: `chmod 755 assets/uploads/`
- Allowed types: PDF, DOC, DOCX, PPT, PPTX, ZIP
- Max size: 20MB (configurable in Admin → Settings)

---

## 🛠️ Technical Stack

| Component | Technology |
|-----------|-----------|
Configure account and database credentials locally before running the application.
| Database | MySQL 5.7+ / MariaDB |
| Frontend | HTML5, CSS3 (custom design system) |
| Icons | Bootstrap Icons 1.11 |
| JS | Vanilla JS (no framework) |
| Server | Apache (XAMPP) |

---

## 🔒 Security Features

- **CSRF protection** on all forms
- **Session timeout** (2 hours of inactivity)
Configure account and database credentials locally before running the application.
- **PDO prepared statements** — SQL injection prevention
- **Role-based access control** on every page
- **Input sanitization** with htmlspecialchars

---

## 🐞 Troubleshooting

| Problem | Solution |
|---------|----------|
| Blank page | Enable PHP errors: add `error_reporting(E_ALL); ini_set('display_errors',1);` to `config/db.php` |
Configure account and database credentials locally before running the application.
| File upload fails | Check `assets/uploads/` folder exists and is writable |
| Login redirect loop | Clear browser cookies, check session config |
| Logo not showing | Place file at `assets/logo.jpg` (exact name) |
| CSRF error | Check `session.start()` is being called; clear session |

---

## 📞 System Structure Summary

- **40+ PHP pages** across 7 modules
- **19 database tables** with full relational integrity
- **Single-file CSS** design system (~500 lines)
- **6 role-specific dashboards**
- **Full notification system**
- **Activity logging**
- **Responsive sidebar layout**

---

*Built for University/College FYP Management. PHP 7.4+ required.*
