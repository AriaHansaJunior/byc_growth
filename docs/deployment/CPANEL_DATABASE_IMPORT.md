# BYC Growth — cPanel Manual Database Import Guide

This guide documents the one-time manual export and import workflow for deploying the finalized local `byc_growth` database to cPanel MySQL.

> [!IMPORTANT]
> The finalized local `byc_growth` database already contains the frozen S0–S14 schema and all **38 applied migrations** in the `migrations` table. You do **not** need to run or import individual migration files manually on cPanel.

---

## 1. Prepare Destination Database in cPanel

1. Log in to **cPanel** and open **MySQL® Databases** (or **Manage My Databases**).
2. Create the destination MySQL database (e.g., `CPANEL_USER_byc_growth`).
3. Create a dedicated MySQL database user (e.g., `CPANEL_USER_dbuser`) with a strong password (`DB_PASSWORD_PLACEHOLDER`).
4. Under **Add User to Database**, assign that user to `CPANEL_USER_byc_growth` with **ALL PRIVILEGES**.

---

## 2. Export the Finalized Local `byc_growth` Database

1. Open your local **phpMyAdmin** (via Laragon).
2. Select the **`byc_growth`** database in the left sidebar.
3. Click the **Export** tab.
4. Keep **Quick** export method and **SQL** format selected, then click **Export** (or **Go**).
5. Rename the downloaded `.sql` file manually if desired (for example: `byc_growth_deploy.sql`).

---

## 3. Import into cPanel phpMyAdmin

1. Open **phpMyAdmin** from **cPanel**.
2. Select your newly created destination database (`CPANEL_USER_byc_growth`) in the left sidebar.
3. Click the **Import** tab.
4. Click **Choose File** and select your exported `.sql` file.
5. Click **Import** (or **Go**) and wait for the confirmation banner.
6. Verify that all **26 tables** exist, including:
   - Core & existing modules (`users`, `members`, `homepage_slides`, `activities`, `birthday_letters`, `cash_transactions`, `games`, `game_states`, `teams`, `game_rounds`, `game_answers`, `game_scores`, `media_files`, etc.)
   - All 6 Werewolf tables (`werewolf_rooms`, `werewolf_participants`, `werewolf_role_assignments`, `werewolf_actions`, `werewolf_event_logs`, `werewolf_lovers`)
   - `migrations` (all 38 batches recorded as applied)

---

## 4. Configure `.env` on cPanel & Verify Connection

Update `.env` in `/home/CPANEL_USER/APP_PATH/.env` with your actual hosting credentials:

```env
APP_ENV=production
APP_DEBUG=false
APP_URL=https://YOUR_DOMAIN

DB_CONNECTION=mysql
DB_HOST=127.0.0.1
DB_PORT=3306
DB_DATABASE=CPANEL_USER_byc_growth
DB_USERNAME=CPANEL_USER_dbuser
DB_PASSWORD=DB_PASSWORD_PLACEHOLDER
```

After updating `.env`, verify Laravel's database connection and migration state on the server (read-only):

```bash
cd /home/CPANEL_USER/APP_PATH
php artisan config:clear
php artisan migrate:status
```

All 38 migrations should display **`Ran`**.
