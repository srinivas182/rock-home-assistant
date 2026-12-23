# HomeRock AI service

Laravel 12 service behind the HomeRock assistant: chat API, tools, masking,
audit log, knowledge base and the Filament back office at `/admin`.

## Local development

```bash
composer install
cp .env.example .env && php artisan key:generate
# For quick local work use SQLite:
#   DB_CONNECTION=sqlite, DB_DATABASE=/absolute/path/database/database.sqlite
#   SESSION_DRIVER=file, CACHE_STORE=file, QUEUE_CONNECTION=sync
touch database/database.sqlite
php artisan migrate && php artisan assistant:install
php artisan assistant:emergency-admin you@example.com
php artisan serve
```

## Tests

```bash
php artisan test
php artisan assistant:health   # configuration and dependency checks
```

## Code map

| Path | Purpose |
| --- | --- |
| `app/Assistant/Identity` | Bridge token verification, `Actor`, roles |
| `app/Assistant/Access` | Capabilities and the access policy |
| `app/Assistant/Masking` | Placeholders for names and contact details |
| `app/Assistant/Claude` | Messages API client and cost |
| `app/Assistant/Chat` | Orchestrator and system prompts |
| `app/Assistant/Tools` | Mobile API tools, view tools, guarded SQL, knowledge, booking |
| `app/Assistant/Knowledge` | Extraction, chunking, embeddings, vector and keyword search |
| `app/Assistant/Leads` | Lead forwarding to RightAlly, Turnstile |
| `app/Assistant/Health` | `assistant:health` checks (local and `--live`) |
| `app/Filament` | Back office screens |
| `public/widget/widget.js` | The chat widget |

See `../docs/` for architecture, security, deployment and the admin guide.
