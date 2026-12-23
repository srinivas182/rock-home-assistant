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

```bash
sudo apt-get update && sudo apt-get install -y docker.io docker-compose-v2 git
git clone https://github.com/srinivas182/rock-home-assistant.git && cd rock-home-assistant
cp ai-service/.env.example ai-service/.env
```

Edit `ai-service/.env`:

| Key | Value |
| --- | --- |
| `APP_URL` | `https://ai-staging.homerockrealty.com` |
| `APP_KEY` | run `docker compose run --rm app php artisan key:generate --show` and paste |
| `DB_HOST`, `READONLY_DB_HOST` | RightAlly server's private VPC IP |
| `DB_PASSWORD`, `READONLY_DB_PASSWORD` | the two passwords from step 1.2 |
| `AI_BRIDGE_SECRET` | `openssl rand -hex 32` (same value goes into RightAlly) |
| `RIGHTALLY_BASE_URL` | the RightAlly URL (staging copy on staging) |
| `ASSISTANT_ALLOWED_ORIGINS` | RightAlly and website origins, comma separated |
| `ANTHROPIC_API_KEY`, `VOYAGE_API_KEY` | your keys |
| `TURNSTILE_SITE_KEY`, `TURNSTILE_SECRET` | your Turnstile keys |
| `MAIL_*` | SMTP for lead alerts (optional) |

Start it:

```bash
cd deploy/docker
AI_DOMAIN=ai-staging.homerockrealty.com docker compose up -d --build
docker compose run --rm public-sync
docker compose exec app php artisan migrate --force
docker compose exec app php artisan assistant:install
docker compose exec app php artisan assistant:emergency-admin it@homerockrealty.com
docker compose exec app php artisan config:cache && docker compose exec app php artisan route:cache
```

Caddy gets the TLS certificate automatically once DNS points at the Droplet.
Check `https://ai-staging.homerockrealty.com/up` returns 200.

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
cd rock-home-assistant && git pull
cd deploy/docker && docker compose up -d --build && docker compose run --rm public-sync
docker compose exec app php artisan migrate --force
docker compose exec app php artisan config:cache && docker compose exec app php artisan route:cache
```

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

Enable DigitalOcean Droplet backups for the AI Droplet and include the
`homerock_ai` database in the existing MariaDB backup job. The `storage`
Docker volume holds uploaded knowledge documents.
