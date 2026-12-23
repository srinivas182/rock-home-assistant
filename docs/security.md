# Security

## Controls in the assistant

| Threat | Control |
| --- | --- |
| Someone pretends to be another user | HS256 bridge tokens, 5-minute lifetime, issuer/audience/purpose checks, constant-time signature compare; SSO tokens are one-time (jti cache) |
| An agent asks for another agent's data | Tools filter rows by the verified actor; mobile API returns 404 outside the agent's tree; disallowed tools are never offered and are refused if called |
| Prompt injection ("ignore your rules") | Access is enforced by the server, not the prompt; tool list fixed per actor before Claude is called |
| Model-written SQL does damage | `SqlGuard` (single SELECT, allowed views only, no comments/variables/system schemas/locks/files) + MariaDB user with SELECT on views only + statement timeout + row limit |
| Personal data sent to Claude | Field-based masking, pattern masking, secret fields dropped, leads never sent to Claude |
| Bot abuse and cost runaway | Per-person and per-IP rate limits, Turnstile, daily spend cap |
| Cross-site use of the API | CORS allow-list, no cookies on the API, same-origin check on the bridge |
| Back office takeover | RightAlly SSO; emergency account requires an authenticator app; CSRF; session regeneration; activity log |
| Clickjacking, sniffing | `X-Frame-Options: DENY`, `nosniff`, HSTS, strict referrer policy |

## Audit

- `tool_calls`: every tool run, input, SQL, row count, status (ok/denied/error).
- `messages.masked_content`: exactly what Claude saw.
- `admin_activity`: back office sign-ins and every settings, access rule and knowledge change.

## Privacy requests

```bash
php artisan assistant:forget --email=person@example.com   # website lead
php artisan assistant:forget --actor=agent:214              # internal user's chats
```

Retention is set in **Limits and privacy**; older records are deleted nightly.

## Existing RightAlly issues found during analysis (not changed by this project)

1. Live Stripe secret key and webhook secrets hard-coded (`Cron.php`, `Site.php`, `admin/realty/User.php`): **roll them and move to `.env`**.
2. Staff permissions only hide menu items; admin controllers check `admin_id` only.
3. Staff session reuses `admin_id`, colliding with admin ids.
4. Staff passwords stored and compared in plain text.
5. `/migrate` runs without a login check.
6. Payment and integration secrets in database rows.
7. SSN, EIN and bank details unencrypted; SSN/EIN copied into the session at signup.
8. Hard-coded shared secrets for rightally.app calls.
9. String-built SQL in places (`Extra_functions.php`, `User_model.php`, `admin/Users.php`).
10. Public lead endpoint without rate limit or CAPTCHA.
11. Config template ships with CSRF off and non-HttpOnly cookies (check live config).
12. Mobile refresh tokens cannot be revoked.

The assistant does not depend on any of these, but they should be fixed in RightAlly.

## Dependency note

`composer audit` reports an advisory in `openspout/openspout` (pulled in by
Filament's spreadsheet import/export). The back office does not read uploaded
spreadsheets, so it is not reachable; update when a fixed release is available.
