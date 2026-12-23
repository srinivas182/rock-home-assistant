# HomeRock AI assistant

An AI assistant for the HomeRock RightAlly platform, added **without changing
existing tables or business logic**.

- **Internal assistant** for admins, staff and agents inside RightAlly. Answers
  from the existing mobile API (so figures match the dashboards), read-only
  database views and the knowledge base. Agents only ever see their own data
  and their downline.
- **Website assistant** for prospective agents on the public site. Answers from
  approved public content only and books calls into the existing lead flow
  (`agent_leads` and Zapier), then Calendly.
- **Back office** at `/admin` on the AI subdomain: knowledge base, access rules,
  website settings, conversations, leads, usage and cost. Sign-in with the
  existing RightAlly admin login.

## Repository layout

| Path | What it is |
| --- | --- |
| `ai-service/` | The AI service and back office (Laravel 12, PHP 8.3, Filament 4) |
| `ci-bridge/` | The one new file for the RightAlly app, plus install notes |
| `deploy/docker/` | Docker Compose and Caddy (automatic HTTPS) for a DigitalOcean Droplet |
| `deploy/scripts/` | Droplet setup, one-command deploy with rollback, backup, restore, health alerts |
| `deploy/sql/` | Database and users, read-only views, staging anonymiser |
| `deploy/nginx/` | Optional: inject the widget without editing layouts |
| `docs/` | Architecture, security, deployment, admin guide, test checklist |

## How it fits together

```
Browser (RightAlly page)  --1-->  /ai_bridge/token (RightAlly, new file)  -> 5-minute signed token
        |                                                                    
        +---2: question + token-->  AI service (ai.<domain>)
                                         |-- checks token and role limits
                                         |-- masks names and contact details
                                         |-- Claude API (masked text only)
                                         |-- tools: RightAlly mobile API as the user,
                                         |          read-only ai_v_* views (user ai_ro),
                                         |          knowledge base search
                                         '-- audit log, spend cap, rate limits
Website visitor  -->  AI service public chat (knowledge + booking only)
                       '-- booking form --> RightAlly /site/agent_lead --> Zapier --> Calendly
```

## Start here

1. Read `docs/deployment.md` for staging and production on DigitalOcean.
2. Install the bridge in RightAlly: `ci-bridge/README.md`.
3. Run the tests: `cd ai-service && composer install && php artisan test`.
4. Before go-live, work through `docs/testing-checklist.md`.

## Status

All four sprints are complete in code and covered by 77 automated tests.
Deployment to DigitalOcean is the next step.
