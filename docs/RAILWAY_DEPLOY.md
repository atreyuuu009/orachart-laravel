# Deploying OraChart to Railway (MySQL)

This repo is ready for Railway: the root `Dockerfile` builds PHP 8.3 with the
extensions Laravel 12 needs, installs Composer dependencies, and runs
`php artisan serve` on Railway's `PORT`.

You do **not** need a `railway.toml`. Railway always uses a root `Dockerfile`
when it finds one.

## 1. Push the deploy files

Commit and push `Dockerfile`, `.dockerignore`, and this guide:

```bash
git add Dockerfile .dockerignore docs/RAILWAY_DEPLOY.md
git commit -m "Add Railway Docker deployment"
git push
```

## 2. Railway project

Use the project where your trial still has days remaining. Confirm the trial is
active in the top-right of the dashboard. The trial ends when the days run out
**or** the one-time $5 credit is consumed.

## 3. Add MySQL

In the project: **+ New → Database → MySQL**.

Before that MySQL service deploys for the first time, open its **Variables**
tab and set:

```dotenv
MYSQL_DATABASE=orachart_db
```

This matters because `database/schema/orachart_schema_v1.sql` hardcodes
`CREATE DATABASE`/`USE orachart_db`.

If the service already initialized with the default `railway` database, keep it
and create the second database manually from the MySQL **Data** tab:

```sql
CREATE DATABASE IF NOT EXISTS orachart_db
  CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci;
```

Then use the custom `DB_URL` shown in step 5.

## 4. Add the Laravel web service

**+ New → GitHub Repo → select this repository.**

Railway will detect the root `Dockerfile` automatically. Leave Root Directory
as `/`.

## 5. Web service variables

In the web service's **Variables** tab, add:

```dotenv
DB_CONNECTION=mysql
DB_URL=${{MySQL.MYSQL_URL}}
APP_ENV=production
APP_DEBUG=false
APP_KEY=base64:PASTE_YOUR_KEY_HERE
APP_URL=https://YOUR-SERVICE.up.railway.app
SESSION_DRIVER=file
CACHE_STORE=file
QUEUE_CONNECTION=sync
FILESYSTEM_DISK=local
MAIL_MAILER=log
```

Generate `APP_KEY` on your local machine:

```bash
php artisan key:generate --show
```

Copy the whole `base64:...` value into Railway.

If your MySQL service is not named exactly `MySQL`, change the reference to
match its exact name (references are case-sensitive).

If `MYSQL_URL` points at the default `railway` database, build the URL instead:

```dotenv
DB_URL=mysql://${{MySQL.MYSQLUSER}}:${{MySQL.MYSQLPASSWORD}}@${{MySQL.MYSQLHOST}}:${{MySQL.MYSQLPORT}}/orachart_db
```

`config/database.php` already reads `DB_URL`, so no code change is needed.

## 6. Import the schema, migrate and seed

No local MySQL client is needed. The repo includes a `db:import-schema` command
that imports `database/schema/orachart_schema_v1.sql` through Laravel's own DB
connection.

Install the Railway CLI if needed:

```bash
npm i -g @railway/cli
railway login
railway link
```

Then, from the repo root:

```bash
railway run --service <WEB_SERVICE_NAME> php artisan db:import-schema
railway run --service <WEB_SERVICE_NAME> php artisan migrate --force
railway run --service <WEB_SERVICE_NAME> php artisan db:seed --force
railway run --service <WEB_SERVICE_NAME> php artisan storage:link --force
```

`railway run` uses the variables from the selected service, so it talks to the
same MySQL database as the deployed app. The SQL file creates `orachart_db` if
needed and seeds the clinics, services, teeth, condition codes, users' roles,
settings, and e-mail templates.

## 8. Generate the public URL

Web service → **Settings → Networking → Generate Domain**.

Copy the `*.up.railway.app` URL, set `APP_URL` to it in Variables, and let
Railway redeploy.

## 9. Smoke test

Open the URL and check:

- Landing page loads.
- Admin login: `atreyu@gmail.com` / `123456`
- Dentist login: `Guda@gmail.com` / `123456`
- Patient login: `patient@demo.com` / `123456`
- Book/confirm an appointment, mark arrived, open patient record, open procedure.
- Billing, payments, analytics, and odontogram pages open without errors.

Keep the demo accounts for the defense; delete them afterward.

## Notes

- Uploads are stored on the container filesystem. They survive redeploys only
  if you attach a Railway volume at `/app/storage/app/private`. For a short
  defense demo this is usually fine, but do not redeploy mid-demo.
- After the trial expires, services stop until you switch to the Free plan
  (services sleep when idle) or upgrade.
- Mail: Railway blocks outbound SMTP on Free/Trial/Hobby, so Mailtrap's SMTP
  host will time out. To capture mail in Mailtrap's sandbox on Railway, use the
  HTTPS API instead. In **orachart-laravel → Variables** set:

  ```dotenv
  MAIL_MAILER=mailtrap-sandbox
  MAILTRAP_SANDBOX_API_TOKEN=your_sandbox_api_token
  MAILTRAP_SANDBOX_ID=your_sandbox_id
  MAIL_FROM_ADDRESS=noreply@gudasoriano-dental.test
  MAIL_FROM_NAME=Guda & Soriano Dental Clinic
  ```

  Get the token from Mailtrap → Settings → API Tokens (Email Testing scope),
  and the ID from the sandbox URL (`mailtrap.io/sandboxes/{id}`). Do not set
  `MAIL_HOST`/`MAIL_PORT`/`MAIL_USERNAME`/`MAIL_PASSWORD` with this mode.

  If you don't set those variables, `MAIL_MAILER=log` keeps mail failures from
  blocking bookings and logs each message in `ntf_email_log`.
