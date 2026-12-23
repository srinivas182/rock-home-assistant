# Deployment on DigitalOcean

Deploy to **staging first**, test with the checklist, then repeat for
production. Each step lists who usually does it.

## What you need

- A Droplet for the AI service: Ubuntu 24.04, 2 vCPU / 4 GB RAM is enough to
  start. Same region and VPC as the RightAlly server.
- DNS: `ai-staging.homerockrealty.com` and later `ai.homerockrealty.com`,
  A records pointing at the AI Droplet.
- Keys: Anthropic API key; Voyage AI key (knowledge search); Cloudflare
  Turnstile site key and secret (website assistant).
- Access to the RightAlly server and its MariaDB (root or an admin user).

## 1. Database (on the RightAlly MariaDB server)

1. **Staging only:** copy the production database and anonymise the copy:

   ```bash
   mysqldump --single-transaction apphomerockone | mariadb apphomerockone_staging
   mariadb apphomerockone_staging < deploy/sql/03_anonymise_staging_copy.sql
   ```

2. Create the assistant database and users:

   ```bash
   export AI_APP_PASSWORD=$(openssl rand -hex 24) AI_RO_PASSWORD=$(openssl rand -hex 24)
   envsubst < deploy/sql/01_schema_and_users.sql | sudo mariadb
   ```

3. Create the read-only views (use the staging database name on staging):

   ```bash
   RIGHTALLY_DB=apphomerockone_staging envsubst '$RIGHTALLY_DB' < deploy/sql/02_readonly_views.sql | sudo mariadb
   ```

4. Let the AI Droplet reach MariaDB over the private network only:
   - In `/etc/mysql/mariadb.conf.d/50-server.cnf` set
     `bind-address = 127.0.0.1,<RightAlly private VPC IP>` and restart MariaDB.
   - In the DigitalOcean Cloud Firewall, allow TCP 3306 **only** from the AI
     Droplet. Never open 3306 to the internet.
   - Replace `'%'` in the user definitions with the AI Droplet's private IP
     for extra safety (`RENAME USER 'ai_ro'@'%' TO 'ai_ro'@'10.x.x.x'`).

5. Optional, recommended indexes for faster answers (additive, existing
   queries only get faster; take them in a quiet hour):

   ```sql
   ALTER TABLE orders ADD INDEX ai_orders_userid (userid), ADD INDEX ai_orders_closing (closing_date);
   ALTER TABLE earning ADD INDEX ai_earning_date (date);
   ALTER TABLE capping ADD INDEX ai_capping_userid (userid);
   ```

## 2. AI service (on the AI Droplet)

Create the Droplet (Ubuntu 24.04, same region and VPC as RightAlly), then:

```bash
curl -fsSL https://raw.githubusercontent.com/srinivas182/rock-home-assistant/main/deploy/scripts/setup-droplet.sh -o setup.sh
sudo bash setup.sh
```

This installs Docker, opens only SSH, HTTP and HTTPS, turns on automatic
security updates and fail2ban, adds swap, clones the repository to
`/opt/rock-home-assistant`, and schedules the nightly backup and a health check
every 10 minutes.

Edit `/opt/rock-home-assistant/ai-service/.env`:

| Key | Value |
| --- | --- |
| `APP_URL` | `https://ai-staging.homerockrealty.com` (the domain Caddy serves is taken from this) |
| `APP_KEY` | leave empty; the deploy script fills it in |
| `DB_HOST`, `READONLY_DB_HOST` | RightAlly server's private VPC IP |
| `DB_PASSWORD`, `READONLY_DB_PASSWORD` | the two passwords from step 1.2 |
| `AI_BRIDGE_SECRET` | `openssl rand -hex 32` (same value goes into RightAlly) |
| `RIGHTALLY_BASE_URL` | the RightAlly URL (staging copy on staging) |
| `ASSISTANT_ALLOWED_ORIGINS` | RightAlly and website origins, comma separated |
| `ANTHROPIC_API_KEY`, `VOYAGE_API_KEY` | your keys |
| `TURNSTILE_SITE_KEY`, `TURNSTILE_SECRET` | your Turnstile keys |
| `MAIL_*` | SMTP for lead alerts (optional) |
| `HEALTH_ALERT_WEBHOOK` | Slack or Teams webhook for health alerts (optional) |
| `BACKUP_RCLONE_REMOTE` | off-Droplet backup target, e.g. a Spaces bucket (optional) |

Point the DNS A record at the Droplet, then run:

```bash
sudo /opt/rock-home-assistant/deploy/scripts/deploy.sh --first-run --admin-email it@homerockrealty.com
```

The script checks `.env`, generates `APP_KEY`, builds and starts the
containers, runs migrations, seeds the access rules, creates the emergency
back office account (keep the password it prints somewhere safe and set up
the authenticator app on first sign-in), and finishes with
`assistant:health --live`. Caddy gets the TLS certificate automatically.

### Health check

```bash
cd /opt/rock-home-assistant/deploy/docker
docker compose exec app php artisan assistant:health          # local checks, free
docker compose exec app php artisan assistant:health --live   # also Claude, Voyage, RightAlly
```

It checks: app settings, bridge secret length, the assistant database and
migrations, that all 12 read-only views are readable, that the read-only user
has **no** write rights or whole-database access, cache, document storage,
scheduler and queue heartbeats, allowed websites, Turnstile when the website
assistant is live, and the keys. With `--live` it also confirms the Claude key
and both models, Voyage's embedding size, and that RightAlly answers and the
bridge is installed. Any FAIL exits with code 1. `--json` gives machine output.

## 3. RightAlly changes

Follow `ci-bridge/README.md`: copy `Ai_bridge.php`, add `AI_BRIDGE_SECRET` and
`AI_SERVICE_URL` to RightAlly's `.env`, and add the script line to the admin,
member and public layouts (or use the Nginx option).

## 4. Check it works

1. Sign in to RightAlly as an admin and open `https://ai-staging…/admin`; choose
   **Sign in with RightAlly**.
2. Upload a document in **Knowledge base**, publish it, ask about it in the widget.
3. Work through `docs/testing-checklist.md`.

## Updating

```bash
sudo /opt/rock-home-assistant/deploy/scripts/deploy.sh             # latest main
sudo /opt/rock-home-assistant/deploy/scripts/deploy.sh --ref v1.1  # a tag or commit
```

It backs up first, then pulls, builds, migrates and restarts the workers. If
the health check fails afterwards it puts the previous code back
automatically (use `--no-rollback` to stay on the new code). Database
changes are additive, so the older code still runs on the newer schema.

## Go-live order

1. Turn on the internal assistant for admins only (Access rules: leave agent
   and staff areas on, but add the widget line to the admin layout first).
2. Add the staff layout, then the member layout for agents.
3. Turn on the website assistant last (Website assistant > Live on the website).

## Rollback

Remove the script lines from the layouts (or the Nginx `sub_filter`), then
delete `Ai_bridge.php`. RightAlly is back to exactly its previous state.
The `homerock_ai` database can be kept for its audit history or dropped.

## Backups

`deploy/scripts/backup.sh` runs nightly at 02:30 (cron, installed by the
setup script) and before every update. It saves the `homerock_ai` tables
(not the read-only views, which step 1.3 recreates) and the uploaded
documents to `/var/backups/homerock-ai`, keeps 14 days (`BACKUP_KEEP_DAYS`),
and copies them off the Droplet when `BACKUP_RCLONE_REMOTE` is set. Also turn
on DigitalOcean Droplet backups.

Restore:

```bash
sudo /opt/rock-home-assistant/deploy/scripts/restore.sh \
  /var/backups/homerock-ai/homerock_ai-<stamp>.sql.gz \
  /var/backups/homerock-ai/knowledge-files-<stamp>.tar.gz
```

It asks you to type RESTORE, takes a safety backup, stops the assistant,
restores, starts it again and runs the health check. Test a restore on
staging once before go-live.

## Monitoring

- Cron runs `assistant:health` every 10 minutes and logs to
  `/var/log/homerock-ai-health.log`; with `HEALTH_ALERT_WEBHOOK` set it posts
  once when something fails and once when it recovers.
- Point a DigitalOcean Uptime check at `https://<ai domain>/up`.
- Spend: the back office **Usage and cost** page, and the daily cap in
  **Limits and privacy**.
