# Architecture

## Components

| Component | Where | Responsibility |
| --- | --- | --- |
| `Ai_bridge.php` | RightAlly (new file) | Reads the existing session; issues signed tokens (5-min chat, 60-s one-time SSO); for admins and agents also issues a 1-hour mobile API access token with the existing `Mobile_jwt_auth` library |
| Chat widget | `ai-service/public/widget/widget.js` | Floating chat in a closed shadow DOM; internal and public modes; booking form; Turnstile |
| AI service | `ai-service/` | Token checks, access policy, masking, Claude tool loop, tools, audit log, spend cap |
| Back office | `ai-service/app/Filament` | Knowledge base, access rules, settings, conversations, leads, overview |
| `homerock_ai` database | RightAlly MariaDB server | Assistant tables and the `ai_v_*` read-only views |

## Request flow (internal)

1. The widget calls `GET /ai_bridge/token` on RightAlly (same origin, `X-Requested-With`).
2. It posts the question with `Authorization: Bearer <token>` to `POST /api/v1/internal/chat`.
3. `AuthenticateBridgeToken` verifies HS256 signature, issuer, audience,
   purpose, lifetime and subject, and builds an `Actor`.
4. `ChatOrchestrator` loads the person's conversation (only theirs), masks the
   question, and asks Claude with **only the tools this actor may use**
   (`ToolRegistry::forActor` = role + `AccessPolicy` capabilities).
5. For each tool call: unknown or disallowed tools are refused and logged;
   allowed tools run with their own row scope; results are masked
   (`Masker`) before going back to Claude; every call is written to `tool_calls`.
6. The final answer has placeholders swapped back (`MaskMap::unmask`), is saved
   with sources, tokens and cost, and the daily usage is updated.

## Where answers come from

| Tier | Tools | Who | Notes |
| --- | --- | --- | --- |
| 1. Existing API | 13 `Tools/Api/*` | Admin, agent | Calls `/api/mobile/v1/*` as the user; RightAlly enforces role and tree checks |
| 2. Fixed view queries | 12 `Tools/Views/*` | Admin, staff, agent | Read-only connection; agent rows always filtered to the agent |
| 3. Open questions | `run_read_only_query` | Admin, permitted staff | `SqlGuard` + `ai_ro` user + statement timeout + row limit |
| Knowledge | `search_knowledge` | Everyone | Audience-filtered: visitors public only |
| Booking | `offer_booking` | Visitors | Shows a form; contact details never pass through Claude |

## Access model

- `Role`: admin, staff, agent, visitor.
- `Capability`: dashboard, transactions, agents, earnings, payouts, leads,
  open_questions, knowledge.
- Rules per subject: `admin`, `agent`, `flag:<RightAlly staff permission>`.
  A staff member gets a capability when any of their permission flags allows it.
- Agents never get open questions, whatever is stored.

## Data protection

- Views exclude credentials, government ids, bank, card, token and session columns.
- `Masker` drops secret fields and replaces names, emails, phones and addresses
  with placeholders before anything reaches Claude; free text is masked by
  pattern and by values already seen.
- Website leads are posted by the browser to our server and on to RightAlly;
  they are never part of a Claude request.

## Knowledge base

Upload → `TextExtractor` (PDF per page, DOCX, text) → `Chunker` (~220 words,
40 overlap) → `EmbeddingClient` (Voyage) → `VectorStore` (MariaDB `VECTOR`
with `VEC_DISTANCE_COSINE`; JSON + PHP cosine on other drivers) plus full-text
keyword search. Corrections rank first. Drafts, scheduled publishing,
replacement and review dates are handled by the back office and the scheduler.

## Decisions

| Decision | Why |
| --- | --- |
| Separate service, not inside CodeIgniter | No risk to the live app; modern PHP; reusable in the future Laravel platform |
| Mobile API first | Same numbers as dashboards; reuses existing permission checks |
| Views + read-only user | The database itself enforces what can be read |
| Masking with placeholders | Claude can reason about rows without seeing personal details |
| Filament back office | Standard Laravel admin framework, maintainable, same codebase |
| MariaDB vector search | Already on the server (11.8); no extra search service |
| Caddy | Automatic HTTPS on a single Droplet |
