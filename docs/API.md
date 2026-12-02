# REST API (v1)

The existing SubjectsPlus 4.x API, documented from the code (`lib/SubjectsPlus/API/`). OpenAPI 3.1
description: [api/openapi.yaml](api/openapi.yaml). Off by default: `$api_enabled = TRUE;`.

**Authentication:** per-application keys created in *Admin → API Clients* (shown once; only a hash is
stored; each key has a rate limit and allowed services). Send `X-API-Key: <key>` or
`Authorization: Bearer <key>`. A key in the URL (`…/key/<key>`) still works but ends up in logs.
Rate limits: `$api_rate_limit` per key per minute (default 120), `$api_rate_limit_failed` per IP for
bad keys (default 20); responses carry `X-RateLimit-*`; over the limit: 429 with `Retry-After`.
Errors are JSON: `{"error":{"status":403,"message":"…"}}`. CORS: `$api_cors_origins`.

**Format:** `GET /api/<service>/<param>/<value>[/<param>/<value>…][/output/json|xml]`

| Service | Parameters |
|---|---|
| `database` | `letter` (A–Z, `num`, `all`), `search`, `subject_id`, `type`, `vendor`, `max` |
| `guides` | `subject_id`, `shortform`, `subject`, `type`, `active`, `author`, `collection`, `course_guide`, `topic_guide`, `max` |
| `staff` | `email`, `department`, `personnel`, `max` |
| `faq` | `department`, `email`, `max` |
| `talkback` | `tag`, `startdate`, `enddate`, `max` |

Example: `curl -H "X-API-Key: sp_…" https://library.example.org/api/database/letter/A`

**Not implemented in 4.8** (see KNOWN-ISSUES.md): a versioned v2 API, OAuth client credentials,
token expiry/rotation endpoints, webhooks, write operations. Events are available as iCalendar
(`subjects/events-ics.php`), not yet through the REST API.
