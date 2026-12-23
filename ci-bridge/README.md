# CI bridge: changes to the existing RightAlly app

These are the only changes the assistant needs in the existing CodeIgniter app.
No existing table, model or business logic changes. Removing them returns the
app to its current state.

## 1. Add the bridge controller (new file)

Copy `application/controllers/Ai_bridge.php` into the app's
`application/controllers/` folder. CodeIgniter's default routing serves it at
`/ai_bridge/token` and `/ai_bridge/sso`, so `routes.php` is untouched.

## 2. Add two keys to the app's `.env`

```env
AI_BRIDGE_SECRET=<64 random hex characters, same value as the AI service>
AI_SERVICE_URL=https://ai.homerockrealty.com
```

Generate the secret once with `openssl rand -hex 32` and put the same value in
the AI service's `.env` as `AI_BRIDGE_SECRET`.

The bridge also needs `RIGHTALLY_MOBILE_JWT_SECRET` to be set already (it is
for the mobile app). Without it, admins and agents still get answers from the
read-only views, but not from the mobile API tools.

## 3. Load the widget (one line per layout)

Add this line just before `</body>` in:

- `application/views/right_ally/admin/default/base.php` (admin and staff)
- `application/views/right_ally/member/default/base.php` (agents)

```html
<script src="https://ai.homerockrealty.com/widget/widget.js" data-mode="internal" data-bridge="<?= site_url('ai_bridge/token') ?>" defer></script>
```

And on the public website, `application/views/templates/homerock/index.php`:

```html
<script src="https://ai.homerockrealty.com/widget/widget.js" data-mode="public" defer></script>
```

**No-edit alternative (Nginx):** inject the same tags with `sub_filter`; see
`deploy/nginx/inject-widget.conf.example`.

## Rollback

Delete `Ai_bridge.php`, remove the script lines and the two `.env` keys.
