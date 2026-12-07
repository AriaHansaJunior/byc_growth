# BYC Growth — cPanel Cron Job Setup Guide (Werewolf Lifecycle Cleanup)

Session S13 introduced the scheduled Werewolf lifecycle and retention command:

```bash
php artisan werewolf:cleanup-rooms
```

In `app/Console/Kernel.php`, Laravel schedules this command **daily at `03:00`** with `withoutOverlapping()`:
- **Waiting rooms** with no human activity for **48 hours** (excluding heartbeats/polling) are marked `expired`.
- **Expired rooms** are permanently deleted after a **7-day** recovery grace period.
- **Active and unresolved rooms** are never expired or deleted.
- **Completed games** are retained per owner (`created_by_user_id`), keeping the **5 latest completed games** and all games completed within the last **30 days**.

---

## 1. Laravel Scheduler vs. cPanel System Cron

- **Laravel Scheduler (`app/Console/Kernel.php`)**: Defines *when* `werewolf:cleanup-rooms` should run (daily at `03:00`).
- **cPanel System Cron**: Invokes `php artisan schedule:run` every minute so Laravel can check its schedule and execute `werewolf:cleanup-rooms` when `03:00` arrives.

> [!NOTE]
> Automatic scheduled cleanup on cPanel will **not** run until you manually configure the cron job below in cPanel.

---

## 2. Configure the Cron Job in cPanel

1. Log in to **cPanel** and open **Cron Jobs** (under *Advanced*).
2. Under **Common Settings**, choose **Once Per Minute (`* * * * *`)**.
3. In the **Command** field, enter (replacing `CPANEL_USER` and `APP_PATH` with your real hosting username and Laravel app directory):

```bash
* * * * * cd /home/CPANEL_USER/APP_PATH && php artisan schedule:run >> /dev/null 2>&1
```

4. Click **Add New Cron Job**.

---

## 3. Safe Dry-Run Verification (Non-Destructive)

To preview what `werewolf:cleanup-rooms` would process without modifying any database records, run:

```bash
cd /home/CPANEL_USER/APP_PATH
php artisan werewolf:cleanup-rooms --dry-run
```

*(Do not run destructive cleanup manually in production unless intentionally pruning eligible expired/old records.)*
