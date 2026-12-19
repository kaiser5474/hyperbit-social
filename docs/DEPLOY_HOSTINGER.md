# Deploying HyperBit Social to Hostinger Shared Hosting

This guide explains how to deploy HyperBit Social to Hostinger Premium shared web hosting.

## Requirements

- Hostinger Premium, Business, or Cloud hosting plan
- PHP 8.2 or 8.3
- MySQL or MariaDB database
- SSH access (available on Premium and above)
- Composer (available via SSH)

## Step 1: Prepare Your Files

Before uploading, make sure you have:

1. Built the frontend assets locally:
   ```bash
   npm install
   npm run build
   ```

2. The `public/build` directory is committed to git (or will be uploaded)

3. Created your Meta App and have the App Secret ready

## Step 2: Create Database

1. Log into hPanel
2. Go to **Databases** → **MySQL Databases**
3. Create a new database, e.g., `hyperbit_social`
4. Note the database name, username, password, and host

## Step 3: Upload Files

### Option A: SSH + Git (Recommended)

1. SSH into your hosting:
   ```bash
   ssh u123456789@your-server.hostinger.com
   ```

2. Navigate to the public_html parent:
   ```bash
   cd ~/domains/social.hyperbitit.com
   ```

3. Clone the repository:
   ```bash
   git clone https://github.com/kaiser5474/hyperbit-social.git .
   ```

4. Set the document root to `public` using one of these methods:

   **Method 1: Symbolic link (preferred)**
   ```bash
   rm -rf public_html
   ln -s hyperbit-social/public public_html
   ```

   **Method 2: PHP symlink fallback**
   If shell `ln -s` fails (some hosts restrict symlinks), create the link with PHP:
   ```bash
   php -r "symlink('/home/u123456789/domains/social.hyperbitit.com/public', '/home/u123456789/domains/social.hyperbitit.com/public_html');"
   ```

   **Method 3: Root .htaccess rewrite**
   If you cannot change the document root or create symlinks, use the root `.htaccess` approach:
   1. Place all project files inside `public_html/` (or the web root)
   2. Copy the included `.htaccess` file to the web root:
      ```bash
      cp .htaccess public_html/.htaccess
      ```
   3. This `.htaccess` will:
      - Rewrite all requests to the `public/` subdirectory
      - Deny access to sensitive files (`.env`, `composer.json`, etc.)
      - Block direct access to `app/`, `config/`, `vendor/`, `storage/` (except public files)

### Option B: File Manager/FTP

1. Upload all files except `vendor/` and `node_modules/`
2. Set the document root to point to the `public` directory using Method 1, 2, or 3 above

## Step 4: Configure Environment

1. SSH into your hosting
2. Copy the environment file:
   ```bash
   cd ~/domains/social.hyperbitit.com
   cp .env.example .env
   ```

3. Edit `.env` with your settings:
   ```bash
   nano .env
   ```

   Update these values:
   ```env
   APP_NAME="HyperBit Social"
   APP_ENV=production
   APP_DEBUG=false
   APP_URL=https://social.hyperbitit.com

   DB_CONNECTION=mysql
   DB_HOST=localhost
   DB_PORT=3306
   DB_DATABASE=your_database_name
   DB_USERNAME=your_database_user
   DB_PASSWORD=your_database_password

   META_APP_ID=1127758050142770
   META_APP_SECRET=your_actual_app_secret
   META_LOGIN_CONFIG_ID=your_login_config_id
   META_REDIRECT_URI=https://social.hyperbitit.com/auth/facebook/callback
   ```

## Step 5: Install Dependencies & Setup

```bash
# Install PHP dependencies
composer install --no-dev --optimize-autoloader

# Generate application key
php artisan key:generate

# Run database migrations
php artisan migrate --force

# Create storage link
php artisan storage:link

# Clear and cache config
php artisan config:cache
php artisan route:cache
php artisan view:cache
```

## Step 6: Set Up Cron Job

Keep the Hostinger cron as Laravel's scheduler entry point — do **not** call `posts:publish-due` directly from cron:

1. In hPanel, go to **Advanced** → **Cron Jobs**
2. Add a new cron job:
   - Command: `cd /home/u123456789/domains/social.hyperbitit.com && php artisan schedule:run >> /dev/null 2>&1`
   - Frequency: Every minute (`* * * * *`)

Alternatively via SSH:
```bash
crontab -e
```

Add this line:
```
* * * * * cd /home/u123456789/domains/social.hyperbitit.com && php artisan schedule:run >> /dev/null 2>&1
```

### Why `schedule:run` + an in-process callback

Hostinger shared hosting disables `proc_open`. `Schedule::command(...)` would spawn a Symfony Process each minute and fail with that error, so due posts would never publish.

`routes/console.php` therefore registers `posts:publish-due` with `Schedule::call` + `Artisan::call` (same PHP process as `schedule:run`). The cron line stays `php artisan schedule:run`; only the scheduler registration avoids process spawning. Do not use `runInBackground`, `emailOutput`, or `appendOutputTo` on this event — those paths also rely on process/output handling that shared hosting may block.

## Step 7: Configure Meta App

In the [Meta for Developers](https://developers.facebook.com/apps/) console:

### 7.1 Basic Settings

Go to **Settings** → **Basic**:
- App Domains: `social.hyperbitit.com`
- Privacy Policy URL: `https://social.hyperbitit.com/privacy`
- Terms of Service URL: `https://social.hyperbitit.com/terms`
- Data Deletion Callback URL: `https://social.hyperbitit.com/api/meta/data-deletion`

### 7.2 Create Login Configuration (Required for Business Apps)

Business-type Meta Apps require a **Login Configuration** instead of passing scopes directly:

1. Go to **Facebook Login for Business** → **Configurations**
2. Click **Create configuration**
3. Select **User access token** as the token type
4. Add these permissions:
   - `pages_show_list`
   - `pages_manage_posts`
   - `pages_read_engagement`
   - `pages_manage_engagement`
   - `pages_read_user_content`
   - `instagram_basic`
   - `instagram_content_publish`
   - `instagram_manage_comments`
   - `business_management`
   
   These same permissions cover **Facebook Page Reels** and **Instagram Reels** (no extra `publish_video` scope is required for the `video_reels` / IG Reels flow). `pages_manage_engagement` is required for optional first comments on Facebook Page posts. Comment management also needs `pages_read_user_content` (read FB comments) and `instagram_manage_comments` (list/post/reply on Instagram). After adding scopes, users must reconnect.
5. Save and copy the **Configuration ID**
6. Add to your `.env`:
   ```env
   META_LOGIN_CONFIG_ID=your_config_id_here
   ```

> **Note**: The `email` permission is not required. Users are identified by their Facebook ID.

### 7.3 Configure OAuth Redirect

Go to **Facebook Login for Business** → **Settings**:
- Valid OAuth Redirect URIs: `https://social.hyperbitit.com/auth/facebook/callback`

### 7.4 Add Testers

Go to **Roles** → **Test Users** or **Roles** → **Testers** and add accounts for testing.

## Step 8: Verify Deployment

1. Visit `https://social.hyperbitit.com` - you should see the landing page
2. Try logging in with Facebook (as a tester)
3. Connect a Facebook Page
4. Create and schedule a test post
5. Verify the cron is running by checking if scheduled posts are published

## Troubleshooting

### 500 Error

Check Laravel logs:
```bash
tail -f storage/logs/laravel.log
```

Common causes:
- Missing `.env` file
- Wrong file permissions
- Database connection issues

### File Permissions

```bash
chmod -R 755 storage bootstrap/cache
chown -R www-data:www-data storage bootstrap/cache
```

### Storage Link Issues

If `php artisan storage:link` fails (e.g., `exec()` disabled on shared hosting), manually create the link:

**Option 1: Shell symlink**
```bash
cd public
ln -s ../storage/app/public storage
```

**Option 2: PHP symlink fallback**
If shell symlinks are restricted, use PHP:
```bash
php -r "symlink('/home/u123456789/domains/social.hyperbitit.com/storage/app/public', '/home/u123456789/domains/social.hyperbitit.com/public/storage');"
```

Replace the paths with your actual installation path.

### Cron Not Running

Test the scheduler manually:
```bash
php artisan schedule:run
```

Check cron logs:
```bash
grep CRON /var/log/syslog
```

## Updating

To update to a new version:

```bash
cd ~/domains/social.hyperbitit.com

# Pull latest changes
git pull origin main

# Install dependencies
composer install --no-dev --optimize-autoloader

# Run migrations
php artisan migrate --force

# Clear caches
php artisan config:cache
php artisan route:cache
php artisan view:cache
```

### Automatic deploys from GitHub (hPanel Git)

hPanel's Git integration (Websites → Advanced → Git, with auto-deployment on) pulls `main` on every push, but it only copies files: it has no post-deploy hook, and `composer` cannot run on plans where `proc_open` is disabled.

hPanel's Git deployment runs `composer install` before copying files, and aborts the whole deploy if that fails. Remove `proc_open` from **PHP Configuration → disableFunctions** in hPanel so the step can run; otherwise nothing reaches `public_html` and you have to `git pull` over SSH.

HyperBit Social finishes those deploys itself. The scheduler (the same `schedule:run` cron) runs `deploy:post-pull` every minute, in-process. It compares the checked-out commit (read from `.git`, no shell needed) with the last one it handled, and when the code changed it runs:

1. `php artisan migrate --force` (skip with `DEPLOY_AUTO_MIGRATE=false` in `.env`)
2. `php artisan config:cache`
3. `php artisan route:cache`
4. `php artisan view:cache`

So a push to `main` is live within about a minute of Hostinger's pull. Things it cannot do:

- **Composer.** If `composer.lock` changed, it writes an error to `storage/logs/laravel.log` and `vendor/` must be updated by hand (or uploaded).
- **Backups.** Take a database backup yourself before merging a PR with migrations.
- **Frontend.** Vite assets are committed in `public/build`, so rebuild them locally before pushing.

Check the result with an API token:

```bash
curl https://social.hyperbitit.com/api/v1/version -H "Authorization: Bearer YOUR_API_TOKEN"
```

`data.commit` is the commit on disk and `data.post_pull.up_to_date` says whether the steps above ran for it. To run them by hand: `php artisan deploy:post-pull --force`.

### Facebook / Instagram Reels and HTTP 429

Shared hosts often rate-limit Meta’s media fetcher. Symptoms:

- Facebook rupload `debug_info.type = FileUrlProcessingError` with `429 Too Many Requests`
- Instagram Reels container `status_code = ERROR` mentioning fetch / 429

HyperBit Social uploads **Facebook Page Reels as a binary stream** to `rupload.facebook.com` (local file bytes) so Meta does not need to download from your host. `file_url` is only a fallback. Instagram still requires a public HTTPS `video_url`; keep `storage:link` healthy and retry shortly if Meta’s fetch is throttled.

## Shared Hosting Limitations

HyperBit Social is designed to work within shared hosting restrictions:

- **No `exec()`/`proc_open()`**: Scheduled work uses in-process `Schedule::call` + `Artisan::call` (not `Schedule::command` / Symfony Process)
- **No Redis**: Uses database driver for sessions, cache, and queue
- **No long-running workers**: Scheduled posts are published via cron, not queue workers
- **No Node.js runtime**: Frontend assets are pre-built and committed to the repository
- **Facebook Reels**: binary rupload preferred (up to 100MB, HTTP timeout ~300s under a 360s max_execution_time budget)

## Security Notes

- Never commit `.env` with real secrets
- Keep `APP_DEBUG=false` in production
- Regularly update dependencies
- Monitor Laravel logs for errors
- Keep your Meta App Secret secure
- If using the root `.htaccess` approach, verify sensitive directories are blocked by visiting `/vendor/autoload.php` (should return 403 Forbidden)
