# Kinoru Dispensary Information Management System (DIMIS)

A complete, production-grade healthcare management system for Kinoru Dispensary, Meru County, Kenya.

---

## Stack

| Layer      | Technology                     |
|------------|--------------------------------|
| Backend    | PHP 8.1+                       |
| Database   | MySQL 8.0+ / MariaDB 10.6+     |
| Frontend   | Bootstrap 5.3, Bootstrap Icons |
| Auth       | Session-based + RBAC           |
| Dev Server | XAMPP / WAMP / Apache + PHP    |

---

## Quick Setup

### 1. Clone / Copy Files
Place the project in your web server root:
```
/xampp/htdocs/kinoru-dimis/
```

### 2. Create the Database
Open phpMyAdmin or MySQL CLI and run:
```sql
CREATE DATABASE kinoru_dimis CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci;
CREATE USER 'kinoru_user'@'localhost' IDENTIFIED BY 'StrongPassword!';
GRANT SELECT, INSERT, UPDATE, DELETE ON kinoru_dimis.* TO 'kinoru_user'@'localhost';
FLUSH PRIVILEGES;
```

Then import the schema files in order:
```bash
mysql -u root -p kinoru_dimis < sql/kinoru_dimis_COMPLETE_SCHEMA.sql
```

### 3. Configure Environment
```bash
cp .env.example .env
```

Edit `.env` with your database credentials:
```
DB_HOST=127.0.0.1
DB_NAME=kinoru_dimis
DB_USER=kinoru_user
DB_PASS=StrongPassword!
APP_URL=http://localhost/kinoru-dimis/public
```

### 4. Set Directory Permissions (Linux)
```bash
chmod -R 755 /var/www/html/kinoru-dimis
chmod -R 777 /var/www/html/kinoru-dimis/public/assets/uploads
```

### 5. Access the System
Open your browser:
```
http://localhost/kinoru-dimis/public/auth/login.php
```

**Default Login Credentials** (change immediately after first login):

| Role                | Username     | Password      |
|---------------------|--------------|---------------|
| System Admin        | sysadmin     | Password@123  |
| Records Officer     | j.mwangi     | Password@123  |
| Clinical Officer    | dr.muriuki   | Password@123  |
| Lab Technician      | a.karimi     | Password@123  |
| Pharmacist          | b.omondi     | Password@123  |
| Dispensary Manager  | g.njeru      | Password@123  |

> All users are prompted to change their password on first login.

---

## Project Structure

```
kinoru-dimis/
├── .env                        ← Environment config (NOT committed to git)
├── .env.example                ← Template for .env
├── config/
│   ├── database.php            ← PDO singleton connection
│   ├── session.php             ← Secure session config
│   └── constants.php           ← App-wide constants & enums
├── helpers/
│   ├── auth.php                ← Login, logout, CSRF, permissions
│   ├── audit.php               ← Audit & activity logging
│   └── functions.php           ← Flash, pagination, formatting utils
├── views/
│   ├── layouts/
│   │   ├── header.php          ← HTML head, meta
│   │   ├── sidebar.php         ← RBAC-aware nav sidebar
│   │   ├── topbar.php          ← Top navbar with notifications
│   │   └── footer.php          ← Bootstrap JS, scripts
│   ├── auth/
│   │   ├── login.php
│   │   └── logout.php
│   ├── dashboard/index.php     ← Role-aware dashboard
│   ├── patients/               ← Register, search, view, edit
│   ├── visits/                 ← Create, queue, view
│   ├── consultation/           ← Consult, vitals
│   ├── lab/                    ← Requests, results
│   ├── pharmacy/               ← Prescriptions, dispense, history
│   ├── inventory/              ← Stock, add_batch, transactions, suppliers
│   ├── referrals/index.php     ← Create & history
│   ├── reports/                ← Daily, trends, inventory, patients
│   ├── admin/                  ← Users, roles, audit_logs
│   └── notifications/index.php
├── public/
│   ├── index.php               ← Main router
│   └── assets/
│       ├── css/style.css       ← Complete custom CSS
│       ├── js/main.js          ← Global JavaScript
│       └── uploads/            ← Patient documents (writable)
└── sql/
    └── kinoru_dimis_COMPLETE_SCHEMA.sql
```

---

## RBAC Architecture

Permissions are **database-driven** — never hardcoded.

```
roles → role_permissions → permissions
  ↑
users
```

To check a permission in any PHP file:
```php
if (!can('create_patient')) {
    // Access denied
}

// Or use middleware (auto-redirects):
requirePermission('manage_inventory');
```

---

## Key Workflows

### Patient Visit Flow
```
Registration → Triage → Consultation → [Lab] → [Pharmacy] → Completed
```
Each stage updates `visits.visit_status` and logs to `visit_department_log`.

### Drug Dispensing (FEFO)
The system uses **First Expire First Out** logic:
1. Doctor prescribes → `prescriptions` + `prescription_items` created
2. Pharmacist opens dispense screen
3. System selects oldest non-expired batch first
4. Deducts from `stock_batches.quantity_remaining`
5. Records to `inventory_transactions` ledger (immutable)
6. Updates `prescription_items.quantity_dispensed`

### Low Stock Alerts
Triggered automatically after every dispensation. If stock falls below `medicines.reorder_level`, a notification is sent to Dispensary Manager / System Admin accounts.

### Critical Lab Results
When a lab tech marks a result as **Critical**, the system automatically sends an in-app notification to all Clinical Officers.

---

## Security Checklist

- [x] PDO prepared statements throughout (no raw SQL from user input)
- [x] CSRF tokens on all POST forms
- [x] `htmlspecialchars()` on all output (`e()` helper)
- [x] bcrypt password hashing (cost 12)
- [x] Account lockout after 5 failed attempts (15 min)
- [x] Session regeneration on login and privilege change
- [x] Force-logout support from admin panel
- [x] Audit trail on INSERT/UPDATE/DELETE
- [x] Role-based middleware on every protected route
- [x] `.env` excluded from web root (config outside `public/`)

---

## PHP Requirements

- PHP 8.1 or higher
- Extensions: `pdo_mysql`, `mbstring`, `json`, `session`
- `short_open_tag = Off` (uses full `<?php` tags)

---

## Extending the System

### Add a New Module
1. Create `views/mymodule/index.php`
2. Register in `public/index.php` `$moduleMap`
3. Add permission in `permissions` table
4. Assign to roles in `role_permissions`
5. Add nav link in `views/layouts/sidebar.php` wrapped in `can('my_permission')`

### Add a New Permission
```sql
INSERT INTO permissions (permission_code, description, module)
VALUES ('my_action', 'Description of what this allows', 'mymodule');

-- Grant to a role (e.g. role_id 3 = Clinical Officer):
INSERT INTO role_permissions (role_id, permission_id)
SELECT 3, id FROM permissions WHERE permission_code = 'my_action';
```

---

## Support

System: Kinoru Dispensary IMIS v1.0.0  
Facility: Kinoru Dispensary, Meru County, Kenya  
Health System: Meru County Department of Health Services
