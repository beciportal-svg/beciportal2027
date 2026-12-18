# BECI Integrated System – setup guide

The BECI Integrated System (beciportal.com, beta) is one web system for partner agencies, BECI staff and students. Plain PHP + MySQL, made for Hostinger.

## Who can do what
| Role | Can do |
|---|---|
| **Super Admin** (BECI) | Everything + **Rooms & Prices** (course prices, room prices, rooms per campus, registration fee, bank details) + **Users & roles** |
| **President / Vice President** (BECI) | Every campus: approve registrations and agencies, hold rooms, mark invoices paid, set prices |
| **Sales manager** (BECI) | Approve new agencies, approve or reject registrations (approving issues the invoice), all students, mark invoices paid, set prices, import from EduCare. Can have countries (e.g. Korea, Japan) |
| **Campus Director** (BECI) | Sees every campus; approves, registers, holds rooms, marks invoices paid and sets room prices for **one** campus |
| **Marketing Manager** (BECI) | Sees every campus; approves registrations and agencies, sets prices |
| **Agent** (partner agency) | Quotation (PDF/email), room availability, register students with documents and edit them while pending, see **only their own** students and invoices |
| **Student** | Signs in with their **EduCare account**. Sees only their own schedule, attendance, level, reports, exams and certificates (live from EduCare) |

## Phase 1 flow
1. Agency asks for an account on the sign-in page → Sales manager approves it (Approvals or Agencies).
2. Agent gets a quotation and checks room availability.
3. Agent registers a student with passport copy + application form → status **Pending approval** (the bed is held).
4. Sales manager approves → **Confirmed** + **invoice issued automatically** (invoice.php → Print / Save as PDF).
   Or rejects with a reason → the bed is free again and the agent sees the reason.
5. When the money arrives, Sales manager marks the invoice **Paid**.

## First install on Hostinger (once)
1. **hPanel → Websites → your site** for beciportal (its own domain or subdomain, e.g. `portal.beciedu.com`). Make sure **SSL** is on.
2. **Databases → MySQL Databases** → create a database + user. Write down: database name, user, password.
3. **GitHub** (recommended): hPanel → **Advanced → GIT** → repository `https://github.com/beciportal-svg/beciportal2027`, branch `main`, folder empty (public_html) → **Create**. Turn on **Auto deployment**. Every push to GitHub then updates the site.
   Without GitHub: upload the files with **File Manager** into `public_html`.
4. Open `https://your-domain/install.php` → choose **MySQL**, fill in the database details, your name, a username and a password → **Set up beciportal**.
5. Sign in → **Rooms & Prices** → set the real prices and **how many rooms** each campus has (rooms start at 0, so availability shows Full until you do). Add BECI's bank details.
   For testing: **Rooms & Prices → Rooms → 🧪 Demo data** fills everything (test accounts use password `demo1234`); **Remove demo data** deletes it again.
6. **Users & roles** → add the accounts (each gets a **username**). Each gets a temporary password (shown once – use **Copy all for sending**) and chooses their own at first sign-in. **Access** on a row switches pages on or off for that person.
7. Updates: every push to `main` deploys by itself; new database fields are added automatically the first time the site opens.

## EduCare (API – see EDUCARE-API.md)
EduCare provides a small read-only API (4 routes). Then: **Rooms & Prices → EduCare link** → address + key → **Test** → **Sync agencies & active students now**.
- Students sign in to beciportal with their EduCare username/password and see their EduCare page (schedule, attendance, level, reports, exams, certificates).
- Agencies and their **active** students sync from EduCare. Optional hourly sync: Hostinger → Cron Jobs → `php /home/USER/public_html/cron.php` every hour.
- Until the API exists, the CSV import still works: **Agencies → Import from EduCare** → columns `agency, country, student`.
- New agencies are added (approved). Students appear in their agency's list marked **EduCare**.
- Importing the same file again is safe: names already there are skipped.
- Later, if EduCare gets an API, this can become automatic.

## Private things – never in GitHub
- `config.php` (database password) – made by install.php, listed in `.gitignore`.
- `uploads/` (passports, forms, profile photos) – only `api.php` can open them, and only for the right agency or BECI staff.

## Safety built in
- Passwords stored hashed; 5 wrong tries = 15 minutes wait; signed out after 8 hours.
- Every change needs a security token (CSRF); every action checks the role on the server.
- Agents only ever see their own agency's students, documents and invoices.
- Uploads: PDF/JPG/PNG only (checked by content), max 8 MB, random file names.

## Forgot password
- Everyone except the Super Admin: the Super Admin → Users & roles → **New password**. Everyone can change their own in **My profile**.
- Super Admin locked out: phpMyAdmin → `users` table is the only way; ask for help before changing it.

## Files
| File | What it is |
|---|---|
| `index.php` | Sign-in page and the app |
| `api.php` | Every action (JSON) – role checks live here |
| `invoice.php` | Printable invoice |
| `quote.php` | Printable quotation (signed links for email) |
| `cron.php` | Hourly EduCare sync (command line only) |
| `install.php` | One-time setup |
| `lib/boot.php` | Database, sign-in, prices, room counting, invoices, roles and page access |
| `lib/quote.php` / `lib/demo.php` | Quotations and email / demo data |
| `assets/portal.css` / `portal.js` | Look (light/dark, campus colours) / screens |
