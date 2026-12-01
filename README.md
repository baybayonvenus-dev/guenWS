**Student Name:** Guendulyn A. Pachoco  <br>
**Section:** BSIT 3B   <br>
**Proejct Title:** Promotional Website for Lagalag Mountain Resort <br>
**Project Short Overview:** This project is to promote the recreational attractions of Lagalag Mountain Resort. It aims to help tourists,nature enthusiasts, and visitors easily learn about the resort’s   surroundings, and activities through an accessible online platform. The website will include site images, and appreciation for the natural environment of   Hamtic, Antique. <br>

**Framework Used:** Tailwind, CSS <br>
**URL/Domain:** pachoco-ws101finalproject.vercel.app

---

# 1. Content Generation
**AI Tool Used:** ChatGPT, Gemini AI, OpenAI, Google 
**Purpose:**  
Used to generate ideas for the website content such as the homepage introduction, about section, activity descriptions, gallery text, and contact section.
**My Prompt:**  
"Create content ideas for a promotional website for Lagalag Mountain Resort in Hamtic, Antique. 
“Write a short and engaging description for a mountain resort promotional website.”
“Sugest description for gallery images such as sunset view, pool area, wooden cottages, and dining space.”
“Rewrite content to make it more persuasive and appealing to potential visitors.”<br>
**How I Used the Output:** I reviewed the generated content, selected the most appropriate parts, and edited them to match the theme and purpose of my website.

## 2. Debugging and Layout
**AI Tool Used:** ChatGPT 
**Purpose:**  
Used to identify and solve layout problems in the website, such as spacing, alignment, image sizing, and responsive design issues.
**How it was applied** AI identified and fixed HTML structural errors duplicate tags, malformed map embed URLs 
**How it is used** AI was used as a evelopment assistant to help  me write, debug, and refine HTML, CSS code during the website building process. It helped with creating responsive layouts, animation effects, fixing structural errors such as duplicate closing tags, and ensuring accessibility best practices issues.
**My Prompt:**"My website layout is not displaying properly. Help me fix the navbar, hero section, and image alignment."
**My Prompt**"suggest a ideas  contact page for a mountain resort website with a contact form, embedded Google Map, FAQ section, success modal with animation, scroll reveal effects, and a back-to-top button. Use Tailwind CSS and emerald green as the primary color.
layouts, and styling classes

**How I Used the Output:**I followed the suggested corrections, tested them in my code, and adjusted the layout until the website displayed properly. Used to identify and solve layout problems in the website, such as spacing, alignment, image path errors, and responsive design issues.

**AI Tool Used:** ChatGPT  
**Purpose:**Used to improve user interface elements such as buttons, hero section layout, and adding interactive features.
Feature requests like enlarging the map size (`h-80` → `h-[600px]`) and adding the back-to-top button with smooth scroll behavior.
**My Prompt:** "Improve the hero section font, spacing, and button design."  
"How to add a scroll indicator (mouse icon) in the hero section?"
**My Prompt:**"suggest a ideas  contact page for a mountain resort website with a contact form, embedded Google Map, FAQ section, success modal with animation, scroll reveal effects, and a back-to-top button. Use Tailwind CSS and emerald green as the primary color layouts, and styling classes"


## 3. Styling Discovery
**AI Tool Used:** ChatGPT, Gemini AI  
**Purpose:**  
Used to explore design ideas such as color palette, typography, button styles,layouts, and section appearance.te?"
**How I Used the Output:** I used the suggestions as inspiration for choosing colors, fonts, and styling that matched the natural and relaxing theme of the resort.
**AI Tool Used:** Google, Gemini AI  
**Purpose:**  Used to gather ideas about promotional website design, tourism website content, and proper section structure.
**My Prompt:**  "Suggest a clean and nature-inspired style for a mountain resort website using Tailwind CSS."
"What are the common sections of a promotional tourism website"

 ## 4. Website Photo Enhancement
 *AI Tool Used: Gemini AI  
**Purpose:** Used to generate the structure and layout of a new Activities page.
Improve image clarity, brightness, and sharpness
**My Prompt:** “Enhance this photo to make it brighter, clearer, and more vibrant while keeping a natural look.”


## 5. Reservation System and Logo
**AI Tool Used:** Claude Code (planning, PHP build, tests) and Codex CLI with `gpt-6.1-sol` at extra-high reasoning (logo and six gallery illustrations)
**Purpose:** Turn the promotional site into a working reservation system: guests send booking requests, the admin approves or declines them, and confirmed dates are blocked on the availability calendar. Codex generated the SVG logo and six mood photos for the gallery.
**My Prompt (logo):** "Create two SVG files for Lagalag Mountain Resort (Hamtic, Antique, Philippines): a square logo mark with layered mountain ridges in emerald on a cream rounded square, and a wide logo with the same emblem plus the wordmark LAGALAG and MOUNTAIN RESORT."
**My Prompt (photos):** see `docs/ai-photo-prompts.md`. The six generated photos are labelled "AI illustration" on the gallery page so visitors do not mistake them for photos of the resort's own facilities.
**How I Used the Output:** _(write in your own words)_

---

# Local Setup (XAMPP)

**Quick start (no XAMPP Control Panel, no htdocs):** double-click `start.bat`. It starts XAMPP's MySQL in the background, creates the database and the admin account on the first run, starts PHP's built-in web server, and opens `http://localhost:8090/`. Keep its window open while you use the site; close it to stop the website, then run `stop.bat` to stop MySQL. XAMPP must be installed in `C:\xampp` (or edit the `XAMPP` line at the top of `start.bat`). To go straight to the admin, double-click `admin\start.bat` instead: it does the same thing but opens `http://localhost:8090/admin/login.php`.

**Moving the project to another computer:** MySQL keeps its data inside XAMPP, not in this folder, so `start.bat` also saves the database to `database\saved\lagalag-data.sql`: once when it starts, again when the website stops (when you close its window), and `stop.bat` saves it before stopping MySQL. Close the `start.bat` window (or run `stop.bat`) before you copy the folder. On the other computer, `start.bat` sees that the saved data came from a different computer and loads it. If that computer already had a `lagalag` database, its old data is first kept in `database\saved\before-load.sql`. With Apache instead of `start.bat`, run `database\save-data.bat` yourself before copying. The saved file holds guest names, emails and password hashes, so share the folder only with people allowed to see them.

**Or with Apache (XAMPP Control Panel):**

The booking system runs on PHP and MySQL, so it needs XAMPP. The Vercel link above only shows the static brochure, because Vercel cannot run PHP.

1. Start **Apache** and **MySQL** in the XAMPP Control Panel.
2. Make the project available to Apache (run once in Command Prompt as your user):
   `mklink /J C:\xampp\htdocs\lagalag "<path to this project folder>"`
3. Create the database with the starter data:
   `C:\xampp\php\php.exe database\install.php`
   (Or create a database named `lagalag` in phpMyAdmin and import `database/lagalag.sql`.)
4. Create your admin account (pick your own password, at least 8 characters). The admin account already exists: **pachocoguendulyn@sac.edu.ph / Lagalag@2026** (change the password before real use):
   `C:\xampp\php\php.exe database\create-admin.php admin <your-password> "Resort Admin"`
5. Open the site at `http://localhost/lagalag/` and the admin at `http://localhost/lagalag/admin/login.php`.

**Run the tests** (Git Bash, with MySQL running):

```
bash tests/run.sh     # unit, database, rendering and isolated HTTP workflow tests
bash tests/smoke.sh   # checks the running site
```

The automated suite uses a separate `lagalag_test` database, temporary sessions and a test email outbox. HTTP tests launch and stop their own loopback PHP server, so Apache is only needed for the separate live-site smoke check. No test emails are sent through SMTP. Coverage includes accommodation create/edit/delete and photo replacement, PNG/JPG/WEBP gallery uploads, registration and booking, approval/conflict/decline handling, contact messages, and CSV export. Upload cleanup removes only explicitly tracked test files, preserving existing and concurrent uploads.

**Accommodation deletion:** Each inventory row has a Delete action with a confirmation popup. Only accommodations without any booking history can be deleted; their uploaded photo is removed after successful deletion. To retire an accommodation with past or current bookings, edit it and uncheck **Show to guests and accept bookings**.

**Demo flow for the presentation**

1. As a guest, open Services, click **View Details** on Wooden Room 1, pick dates, enter your details, and submit the request.
2. Copy the status link. It shows **Pending**.
3. In the admin, open **Reservations** and click **Approve**.
4. Reload the status link. It shows **Confirmed**.
5. Back on the booking page, the calendar shows those dates as booked, and a second guest who tries the same dates gets an error.
6. Also show: sending a contact message (it appears in **Messages**), uploading a gallery photo, changing a rate in **Accommodations**, and **Reports → Download CSV**.

The starter rooms and cottages (2 wooden rooms, 3 open cottages) are placeholders. Edit them in **Admin → Accommodations** to match the real resort.

## Supabase (PostgreSQL) database

`database/supabase.sql` is the PostgreSQL version of `database/lagalag.sql`: the same 9 tables, constraints, indexes and starter data. It also turns on row level security for every table, so nobody can read the tables through Supabase's public REST API.

1. In a new Supabase project, open **SQL Editor**, paste all of `database/supabase.sql`, and click **Run**.
2. To copy your current XAMPP data as well (admin account, guests, bookings, messages), run `C:\xampp\php\php.exe database\export-supabase.php` with MySQL running. It writes `database/saved/supabase-data.sql`. Run that file in the SQL Editor too. It replaces all data in the Supabase tables, so you can export and run it again later.

`database/saved/` holds guest names, emails and password hashes. It is in `.gitignore`, so it never goes to GitHub.

The PHP code uses PDO and SQL that runs on both databases: with a `DATABASE_URL` environment variable it connects to Supabase PostgreSQL, without one to XAMPP's MySQL. The site connects as its own database role, `lagalag_app` (see the end of `database/supabase.sql`).

## Deploying on Vercel

Live site: https://lagalag-resort.vercel.app (Vercel project `lagalag-resort`, Tokyo region next to the Supabase database).

- `vercel.json` runs every `/admin/*.php` and `/html/*.php` page through `api/index.php` (PHP runtime `vercel-php`), blocks the internal folders, and serves `/uploads/*` from the public Supabase Storage bucket `uploads`.
- Sign-ins are kept in the `sessions` table (`includes/session.php`), because Vercel does not keep files between requests.
- Environment variables (Vercel → Project → Settings → Environment Variables): `DATABASE_URL`, `SUPABASE_URL`, `SUPABASE_SECRET_KEY` (photo uploads), `MAIL_HOST`, `MAIL_PORT`, `MAIL_USERNAME`, `MAIL_PASSWORD`, `MAIL_FROM_NAME`, `LAGALAG_SITE_URL`.
- Deploy: `vercel deploy --prod`.
- The pages load `assets/site.css`, a prebuilt Tailwind file. After changing Tailwind classes, rebuild it: `npx tailwindcss@3 -c tailwind.config.js -o assets/site.css --minify`.

Run the tests against PostgreSQL too (needs a throwaway PostgreSQL server, never the live database): set `DATABASE_URL` and run `bash tests/run.sh` with PHP's `pdo_pgsql` extension enabled.

## Booker accounts and email codes

Guests can browse rooms and the calendar freely. To send a booking request they sign in, following the same flow as the lharaws project:

1. **Create account** (`html/register.php`): name, email, mobile number, password.
2. A **6-digit code** is emailed with PHPMailer 6.9.3 (`includes/lib/PHPMailer`, LGPL) through Gmail SMTP. The code expires in 10 minutes, allows 5 tries, and "Send new code" unlocks after 60 seconds.
3. **Check your email** (`html/verify.php`): entering the code verifies the email and signs the guest in. After that, sign in needs only email and password (5 wrong passwords lock the account for 15 minutes).
4. **Forgot password** (`html/forgot.php` → `html/reset.php`) uses the same kind of code.
5. **My bookings** (`html/my-bookings.php`) lists the guest's requests and their status.

**Email settings** live in `config/mail.php` (Gmail address + App Password). This file is private: the browser cannot open it, it is excluded from Vercel, and it must never be uploaded to GitHub. Without it the site runs in **demo mode** and writes every account code and booking notification (pending receipt, confirmed approval, and declined decision) to `storage/mail-outbox.log`. `config/mail.example.php` shows the format.

To include clickable booking-status links (`html/status.php?token=...`) in customer booking emails, set an explicit public `http://` or `https://` base URL using optional `'site_url'` in `config/mail.php` or the `LAGALAG_SITE_URL` environment variable. Localhost/private addresses and unconfigured local setups never generate outbound links; instead, booking emails show the booking reference and instruct the guest to open **My bookings**.

If you set up the database before accounts existed, run `C:\xampp\php\php.exe database\upgrade.php` once (`start.bat` does this automatically).

## Replying to contact messages

Admins can reply to contact form inquiries directly inside **Admin → Messages**:

1. Open an inquiry from the inbox and click **Reply by email** (also accessible without JavaScript at `admin/messages.php?id=<id>&reply=1`).
2. Edit the subject and message; replies are always addressed to the inquiry's saved sender email using the resort mail configuration.
3. Each outbound reply appears chronologically below the original inquiry with its honest delivery status (**Sent by email**, **Demo (not emailed)**, **Could not send**, or **Sending**). Without `config/mail.php`, replies are written to `storage/mail-outbox.log` in demo mode and no email is delivered.

If your existing `lagalag` database was created before message replies were added, run `C:\xampp\php\php.exe database\upgrade.php` once (`start.bat` also runs this automatically) to add the `message_replies` table without altering existing data.

## In-app notifications

Authenticated admins and verified bookers each see a notification bell in the header showing their unread count and five latest alerts, linked to dedicated notification centers (`admin/notifications.php` and `html/notifications.php`):

- **Admins** receive alerts for new booking requests (linking to `admin/reservation.php?id=<id>`) and new contact form inquiries (linking to `admin/messages.php?id=<id>`).
- **Bookers** receive alerts when their booking is pending, confirmed, or declined (linking to `html/my-bookings.php`), as well as successful (`sent` or `demo`) resort replies to contact inquiries matching their verified account email (readable directly inside `html/notifications.php`).
- Alerts are strictly scoped to the authenticated account and role, use CSRF-protected actions to open or mark read, and never block or roll back bookings, inquiries, or replies if notification storage is unavailable.

If your existing `lagalag` database was created before in-app notifications were added, run `C:\xampp\php\php.exe database\upgrade.php` once (`start.bat` runs this automatically) to add the `notifications` table without altering or backfilling existing rows.
