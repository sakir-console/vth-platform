# API Conventions

These conventions apply to every endpoint consumed by the Vue web client and
the future Flutter application.

## Versioning

- Every endpoint lives under `/api/v1`. `routes/api.php` mounts
  `routes/api/v1.php` with the `api.v1.` route-name prefix.
- A breaking change creates `/api/v2`; v1 keeps serving older app releases.
- Domain modules register their own v1 route files from their service
  providers when their phase starts.

## Current endpoints (Phase 1A)

| Method | Path | Name | Purpose |
| --- | --- | --- | --- |
| GET | `/api/v1/meta` | `api.v1.meta` | API version, current, default and supported locales |
| GET | `/sanctum/csrf-cookie` | `sanctum.csrf-cookie` | Issues `XSRF-TOKEN` for the SPA (Sanctum) |
| GET | `/up` | — | Health check |

## Successful responses

Resources are wrapped in `data`:

```json
{ "data": { "api_version": "v1", "locale": "bn", "default_locale": "bn", "supported_locales": [ ... ] } }
```

Collections will add `meta` and `links` (pagination format is defined with the
first paginated endpoint in Phase 1D). Controllers always return API Resources
or explicit arrays — never raw Eloquent models.

## Error envelope

Every error under `/api` — including unknown routes and wrong methods — returns:

```json
{
  "message": "যা খুঁজছেন তা পাওয়া যায়নি।",
  "code": "resource.not_found"
}
```

Validation failures add field errors:

```json
{
  "message": "দেওয়া তথ্যে ভুল আছে। অনুগ্রহ করে দেখে আবার চেষ্টা করুন।",
  "code": "validation.failed",
  "errors": { "name": ["name দিতে হবে।"] }
}
```

- `code` is stable and language-independent. **Clients branch on `code`, never
  on `message`.** Values are defined in `App\Support\Api\ApiErrorCode` and must
  not be renamed or repurposed within a version.
- `message` is localized from `lang/{locale}/api.php`.
- Internal details (exception class, file, trace) are never returned unless
  `APP_DEBUG=true`, and then only for 5xx responses under a `debug` key.
- Protocol headers such as `Retry-After` and `Allow` are preserved.

| HTTP | Code | Meaning |
| --- | --- | --- |
| 401 | `auth.unauthenticated` | No valid session or token |
| 403 | `auth.forbidden` | Authenticated but not allowed |
| 404 | `resource.not_found` | Unknown route, missing record, or access denied without revealing existence |
| 405 | `http.method_not_allowed` | Method not supported for this path |
| 419 | `auth.csrf_token_mismatch` | Expired session / missing XSRF token (SPA) |
| 422 | `validation.failed` | Input failed validation; see `errors` |
| 429 | `http.rate_limited` | Too many requests |
| 503 | `server.unavailable` | Maintenance or temporary outage |
| 5xx | `server.error` | Unexpected server failure |
| other 4xx | `http.error` | Other client error |

The web client adds two client-side codes that never come from the server:
`client.network_error` (no response) and `client.unexpected_response`
(a response without a valid envelope).

**Tenant safety:** a missing model and an authorization denied "as not found"
both map to `resource.not_found`, so responses never reveal whether another
institute's record exists.

## Language

- Clients send `Accept-Language`. Supported: `bn` (default) and `en`
  (`config/vth.php`). Region tags reduce to the language (`bn-BD` → `bn`).
  Missing, empty, wildcard or unsupported values resolve to Bangla.
- Responses carry `Content-Language` and `Vary: Accept-Language`.
- A stored per-user language preference takes precedence once accounts exist
  (Phase 1C).

## Authentication (foundation only)

- `statefulApi()` is enabled: browser requests from `SANCTUM_STATEFUL_DOMAINS`
  receive session and CSRF handling. The SPA calls `/sanctum/csrf-cookie`
  before its first state-changing request and sends `X-XSRF-TOKEN`.
- Token clients (Flutter) will authenticate with `Authorization: Bearer`.
- No authentication endpoints exist yet (Phase 1C).

## CORS

The SPA is same-origin and native apps are not subject to CORS, so no
cross-origin browser access is granted unless `CORS_ALLOWED_ORIGINS` lists
origins explicitly.

## Data formats (from Phase 1C)

- Identifiers of domain records are ULID strings.
- Timestamps are ISO 8601 in UTC.
- Enumerations are lowercase snake_case strings.

## Checklist for a new endpoint

1. Route in the owning module's `routes/api_v1.php`, named `api.v1.<module>.<action>`.
2. Form Request for input; Policy for authorization; tenant context from the
   authenticated membership only.
3. Action or Service for the workflow, in a transaction when it writes several tables.
4. API Resource for output.
5. Rate limiter for sensitive endpoints.
6. Feature tests: success, validation (`validation.failed`), unauthenticated,
   forbidden, cross-institute access, Bangla and English messages.
