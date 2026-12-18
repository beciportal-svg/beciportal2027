# BECI Integrated System (beta)

One web system for **BECI International Academy** (Baguio City, Philippines) and its partner agencies. Agencies, BECI staff and students sign in to the same site and each sees only what their account allows.

**Live (test) site:** https://beciportal.com · **Status:** beta, for testing

---

## What it does

| Page | What you do there |
|---|---|
| **Dashboard** | Numbers, to-dos, arrivals and a calendar |
| **Quotation** | Price for campus, course, room and weeks; save as PDF or send by email |
| **Room Check** | Free beds at EOP, City and Sparta; hold beds for 24 hours |
| **Registration** | Register a student with passport and documents; edit it while it is pending |
| **Approvals** | Approve or reject registrations and new agencies |
| **Students** | Every student, filtered by status, campus, country and agency |
| **Invoices** | Made automatically when a registration is approved; print or PDF, mark paid |
| **Agencies** | Partner agencies, import from EduCare |
| **Rooms & Prices** | Rooms, courses, prices, registration fee, bank details, EduCare link |
| **Users & Roles** | Accounts, temporary passwords, page access per account, photos |
| **Guide** | Tutorials with "Show me", what's new, and what each account can do |
| **My Profile** | Own photo, name, email, username and password |

Campus colours: **EOP** green `#008F4A` · **Sparta** maroon `#5A0107` · **City** navy `#001C47`.
Light, dark and automatic mode. Works on phones, tablets and computers.

## Accounts (roles)

| Role | In short |
|---|---|
| Super Admin | Everything, including accounts, rooms and bank details |
| President · Vice President | Every campus; approve, hold rooms, mark paid, set prices |
| Sales manager | Approvals, invoices, prices; can have countries (e.g. Korea, Japan) |
| Campus Director | Sees every campus; acts for one campus (EOP, Sparta or City) |
| Marketing Manager | Sees every campus; approvals and prices |
| Agent | Partner agency staff; sees only their own agency |
| Student | Signs in with EduCare; sees own schedule, attendance, level, reports, exams, certificates |

The Super Admin can switch single pages off for any account (Users & Roles → Access).

## Built with

Plain **PHP 8** + **MySQL** (SQLite for local tests), one JavaScript file, no framework and no build step.

```
index.php        sign-in page and app shell
api.php          JSON API (every action checks the role and the page access)
install.php      one-time setup: creates tables and the first Super Admin
invoice.php      printable invoice
quote.php        printable quotation (signed links for email)
cron.php         hourly EduCare sync (run from the command line)
lib/boot.php     database, sessions, security, prices, beds, roles
lib/quote.php    quotation building and email
lib/demo.php     demo data for testing (fill and remove)
assets/          portal.js, portal.css, images
uploads/         passports, documents, photos (never in Git, blocked on the web)
```

## Setup

See **[SETUP.md](SETUP.md)**. In short:

1. Hostinger → Git → connect this repository (`main` branch) to an **empty** `public_html`.
2. Create a MySQL database.
3. Open `https://your-domain/install.php` and fill in the database and the first Super Admin.
4. `config.php` is written on the server (it is in `.gitignore` and is never committed).

The database is updated by itself when a new version is deployed (no reinstall).

**Testing:** Rooms & Prices → Rooms → 🧪 **Demo data** fills agencies, students, invoices, quotations, holds and one test account per role (password `demo1234`). **Remove demo data** deletes only those records.

## Speed with lots of data

Tested with 300 agencies, 20,000 students, 15,000 invoices and 20 people using it at the same time: about 290 requests per second, pages answer in under 0.1 s.

- Lists load 100 rows at a time (more come by themselves while scrolling); search and filters run in the database, so they cover everything.
- Totals (invoice money, counts) are added up in the database, not in the browser.
- 21 indexes for the common searches; they are added by themselves when a new version is deployed.
- Read-only requests release the session at once, so one person's requests run side by side.
- `.htaccess` compresses text files and lets browsers keep the app files (new versions load at once because the file names carry a version).
- `cron.php` (hourly) also clears old activity entries (13 months), expired sign-in keys and old cache files.

When traffic grows: move to a Hostinger Business or Cloud plan (more PHP workers), keep OPcache on, and put Cloudflare in front for the files.

## EduCare link

Read-only API that EduCare (becieducare.com) provides: agencies, students and a student's own records. Details in **[EDUCARE-API.md](EDUCARE-API.md)**. The key is saved only on the server.

## Security notes

- Passwords are hashed; 5 wrong sign-ins lock that network for 15 minutes.
- Every request has a CSRF check; every action checks the role on the server.
- `config.php`, `uploads/`, `*.sqlite` and `*.md` are blocked on the website by `.htaccess`.
- Documents and photos are served only to signed-in people who may see them.

---

© BECI International Academy · 43 Amparo Heights, Camp 7, Baguio City
