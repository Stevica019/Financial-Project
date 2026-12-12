# Deploying the API (Render + Neon, free)

This puts the Laravel API on the internet so the mobile app works without this PC. It uses three free services:

| Service | Role | Free-plan behaviour to know |
| --- | --- | --- |
| [Neon](https://neon.com) | PostgreSQL database | Compute suspends when idle and resumes on the next query. |
| [Render](https://render.com) | Runs `backend/Dockerfile` as a web service | Sleeps after 15 minutes without requests. The next request waits about a minute. 750 free instance hours per workspace per month. |
| [cron-job.org](https://cron-job.org) | Calls the API on a schedule | Free, schedules down to every minute. |

Render's free plan has no background worker or scheduler, and recurring income and expenses are created only by the scheduler. Instead, cron-job.org calls `POST /api/cron/recurring` every 10 minutes. That call does the scheduler's work and also keeps the service awake. One always-awake service uses about 730 of the 750 monthly hours, so don't run a second free Render service in the same workspace.

Only the API is deployed. The React web frontend in `frontend/` is not part of this setup.

## 1. Commit and push

Render deploys from GitHub. It needs `render.yaml` (repository root) and `backend/Dockerfile` on the branch you deploy, normally `master`.

## 2. Create the database (Neon)

1. Sign up at neon.com and create a project. Choose PostgreSQL 17 and the region **AWS Europe Central 1 (Frankfurt)**, next to the Render service.
2. Open **Connect**. Turn **Connection pooling off** and copy the connection string. It looks like `postgresql://USER:PASSWORD@ep-xxxx.eu-central-1.aws.neon.tech/neondb?sslmode=require&channel_binding=require`. The host must not contain `-pooler`. The app makes very few connections and holds row locks inside transactions, so a direct connection is the simple, safe choice.

## 3. Generate the app key

In `backend`, run:

```powershell
php artisan key:generate --show
```

Copy the whole output, including the `base64:` prefix. It encrypts sessions and cookies. Keep it secret, and keep it unchanged once the service is live.

## 4. Create the service (Render)

1. Sign up at render.com and connect your GitHub account.
2. Choose **New > Blueprint** and select this repository. Render reads `render.yaml`.
3. When asked, fill in `APP_KEY` (step 3) and `DB_URL` (step 2). Render generates `CRON_SECRET` itself, and `render.yaml` sets the remaining production values.
4. Apply. The first build takes several minutes. On each start the container caches configuration and runs pending migrations. A wrong `DB_URL` or a missing `APP_KEY` stops the start, with the reason in the service's **Logs**.
5. Open `https://<your-service>.onrender.com/up`. Use the URL shown at the top of the service page, which may have a suffix. A green "Application up" page means it works.

`APP_URL` is taken from Render's `RENDER_EXTERNAL_URL` automatically. Set it yourself only if you add a custom domain.

## 5. Schedule recurring processing (cron-job.org)

1. In Render, open the service's **Environment** and reveal and copy `CRON_SECRET`.
2. At cron-job.org, create a cron job:
   - **URL:** `https://<your-service>.onrender.com/api/cron/recurring`
   - **Schedule:** every 10 minutes
   - **Advanced > Request method:** `POST`
   - **Advanced > Headers:** `Authorization` = `Bearer <CRON_SECRET>`
3. Save, then run it once. The history should show status 200 and a body like `{"processed":0}`. The first run after a deploy can time out while Render wakes up. That is harmless, and later runs succeed.

The endpoint answers 404 unless the secret matches, and it is rate limited to 10 calls per minute. If `CRON_SECRET` is ever exposed, change it in Render (which redeploys) and in cron-job.org.

## 6. Point the mobile app at it

Set `EXPO_PUBLIC_API_URL=https://<your-service>.onrender.com` in the mobile project. Its README covers both cases: `.env.local` for Expo Go, and `eas.json` for an installable build.

## Updating and operating

- **Deploys:** every push to the deployed branch redeploys automatically (`autoDeployTrigger: commit`), including new migrations.
- **Logs:** Laravel logs to stderr, and Apache's access log appears in Render's **Logs** tab. `APP_DEBUG` is false, so error details never reach clients.
- **Cold starts:** if the cron job stops, the service sleeps after 15 minutes. The mobile app waits up to 90 seconds for a sleeping server and says so while it waits.
- **Client IPs and rate limits:** `backend/bootstrap/app.php` trusts only private networks and [Cloudflare's published ranges](https://www.cloudflare.com/ips), the proxies in front of Render. Laravel therefore sees the real client IP, and a forged `X-Forwarded-For` header cannot get around the login limits. If Cloudflare changes its ranges, update that list. Until then, the affected visitors share one rate-limit bucket rather than escaping it.
- **Backups:** Neon's free plan keeps a short restore history. Export important data from the app's CSV screen.
- **Verification:** `.github/workflows/backend-tests.yml` runs the backend tests on SQLite and on PostgreSQL 17 for every push that touches `backend/`.
