# API Conventions

These conventions apply to every endpoint consumed by the Vue web client and
the future Flutter application.

## Versioning

- Every endpoint lives under `/api/v1`. `routes/api.php` mounts
  `routes/api/v1.php` with the `api.v1.` route-name prefix.
- A breaking change creates `/api/v2`; v1 keeps serving older app releases.
- Domain modules register their own v1 route files from their service
  providers (`IdentityAccess`, `Institute`).

## Successful responses

Resources are wrapped in `data`. Lists are paginated with Laravel's format:

```json
{
  "data": [ ... ],
  "links": { "first": "...", "last": "...", "prev": null, "next": "..." },
  "meta": { "current_page": 1, "last_page": 3, "per_page": 20, "total": 47, "from": 1, "to": 20 }
}
```

`page` starts at 1; `per_page` defaults to 20 and may not exceed 50.
Controllers never return raw Eloquent models.

## Error envelope

Every error under `/api` — including unknown routes and wrong methods — returns:

```json
{ "message": "যা খুঁজছেন তা পাওয়া যায়নি।", "code": "resource.not_found" }
```

Validation failures add `errors` (field → messages). Some refusals add
machine-readable fields such as `version`, `status` or `max_open_applications`.

- `code` is stable and language-independent. **Clients branch on `code`, never
  on `message`.** Values live in `App\Support\Api\ApiErrorCode` and are never
  renamed or repurposed within a version.
- `message` is localized from `lang/{locale}/api.php`.
- Internal details are never returned unless `APP_DEBUG=true`, and then only
  for 5xx responses.

| HTTP | Code | Meaning |
| --- | --- | --- |
| 401 | `auth.unauthenticated` | No valid session or token |
| 403 | `auth.forbidden` | Authenticated but not allowed (missing permission or token ability) |
| 403 | `auth.password_change_required` | A temporary password must be changed first |
| 403 | `institute.membership_inactive` | Own membership or its institute is not active |
| 403 | `institute_application.self_review_forbidden` | A reviewer acting on their own application |
| 404 | `resource.not_found` | Unknown route, missing record, or access denied without revealing existence |
| 405 | `http.method_not_allowed` | Method not supported for this path |
| 409 | `auth.already_authenticated` | Registration while signed in |
| 409 | `resource.conflict` | Stale `version`, or a concurrent write after bounded retries |
| 409 | `institute_application.invalid_transition` | Not allowed in the current status (`status` field) |
| 409 | `institute_application.upload_in_progress` | A document upload has not finished |
| 419 | `auth.csrf_token_mismatch` | Expired session / missing XSRF token (SPA) |
| 422 | `validation.failed` | Input failed validation; see `errors` |
| 422 | `institute_application.limit_reached` | Three open applications already |
| 422 | `institute_application.duplicate_open` | Same applicant already has an open application for this EIIN |
| 422 | `institute_application.applicant_ineligible` | Applicant account not active at approval |
| 422 | `institute.eiin_unavailable` | A registered institute already has this EIIN |
| 422 | `document.limit_reached` | Document limit reached (uploads in progress count) |
| 429 | `http.rate_limited` | Too many requests |
| 503 | `document.storage_failed` | The file could not be stored |
| 503 | `server.unavailable` | Maintenance or temporary outage |
| 5xx | `server.error` | Unexpected server failure |

The web client adds `client.network_error` and `client.unexpected_response`.

**Tenant safety:** records outside the caller's own applications or
memberships answer `resource.not_found`, so responses never reveal whether
another applicant's or institute's record exists.

## Language

Clients send `Accept-Language` (`bn` default, `en`); a signed-in account's
stored locale takes precedence. Responses carry `Content-Language`.

## Authentication and abilities

- Browser: Sanctum cookie session (`POST /api/v1/auth/session`), CSRF via
  `XSRF-TOKEN`. Sessions are not ability-restricted.
- Token clients: `POST /api/v1/auth/tokens` with `identifier`, `password`,
  `device_name` and optional `abilities`. Every token receives
  `account:read`, `account:update`, `account:password`, `tokens:manage`.
  Requestable: `institute-applications:read`, `institute-applications:write`,
  `institute:read`, `institute:write`, `platform:read`, `platform:write`
  (platform abilities are granted only when the account holds a platform role
  at that moment). The response lists the abilities actually granted.
- While a password change is required, tokens get `account:read` and
  `account:password` only.
- **Abilities never grow.** Issue a new token after a required password
  change, after becoming a Global Admin or an Institute Admin, or when a
  feature needs an ability the current token lacks.
- Token abilities and user permissions are both required.

## Endpoints (Phase 1D-A)

Authenticated routes use `auth:sanctum`, `account.active`, `account.locale`
and `password.current`. IDs are ULIDs; anything else is 404.

### Account

| Method | Path | Notes |
| --- | --- | --- |
| GET | `/me` | Adds `roles` (with scope), `memberships` (`usable`), `contexts`, `default_context`, `permissions` (per scope) and `applicant` |

### Applicant (own records only)

| Method | Path | Ability | Notes |
| --- | --- | --- | --- |
| POST | `/institute-applications/registrations` | — (guest, 5/hour per IP) | Account + draft; 201 with `application` and `session_started` |
| GET | `/institute-applications` | `institute-applications:read` | Paginated |
| POST | `/institute-applications` | `institute-applications:write` | Draft for the signed-in account (10/hour) |
| GET | `/institute-applications/{application}` | read | Fields, visible history, documents, `allowed_actions`, limits |
| PATCH | `/institute-applications/{application}` | write | Fields + `version`; draft or more-information only |
| POST | `/institute-applications/{application}/submit` | write | `version`, `declaration_accepted`, optional `response_note` |
| POST | `/institute-applications/{application}/withdraw` | write | `version`, optional `reason` |
| GET | `/institute-applications/{application}/documents` | read | Stored, not removed |
| POST | `/institute-applications/{application}/documents` | write | Multipart `file` (30/hour) |
| DELETE | `/institute-applications/{application}/documents/{document}` | write | Deletes unsubmitted; marks submitted as removed |
| GET | `/institute-applications/{application}/documents/{document}/download` | read | Private attachment |

### Global Admin (explicit platform permissions)

| Method | Path | Ability | Permission |
| --- | --- | --- | --- |
| GET | `/admin/institute-applications?status&q&institute_type&division&district&submitted_from&submitted_to&sort&page&per_page` | `platform:read` | `platform.institute_applications.view` |
| GET | `/admin/institute-applications/{application}` | `platform:read` | view (never-submitted → 404) |
| GET | `/admin/institute-applications/{application}/documents/{document}/download` | `platform:read` | `platform.institute_application_documents.view` (audited) |
| POST | `/admin/institute-applications/{application}/request-information` | `platform:write` | `…request_information`; `version`, `message` (10–2000), `internal_note?` |
| POST | `/admin/institute-applications/{application}/approve` | `platform:write` | `…decide`; `version`, `applicant_note?`, `internal_note?` |
| POST | `/admin/institute-applications/{application}/reject` | `platform:write` | `…decide`; `version`, `reason` (10–2000), `internal_note?` |
| GET | `/admin/institutes?q&status&division&district&page` | `platform:read` | `platform.institutes.view` |
| GET | `/admin/institutes/{institute}` | `platform:read` | `platform.institutes.view` |

### Institute Admin (institute in the path, own active membership)

| Method | Path | Ability | Permission |
| --- | --- | --- | --- |
| GET | `/institutes/{institute}` | `institute:read` | `institute.profile.view` |
| GET | `/institutes/{institute}/memberships` | `institute:read` | `institute.memberships.view` |
| GET | `/institutes/{institute}/application` | `institute:read` | `institute.application_history.view` (no internal notes) |
| POST | `/institutes/{institute}/setup/complete` | `institute:write` | `institute.setup.complete` (idempotent) |

## CORS

The SPA is same-origin and native apps are not subject to CORS, so no
cross-origin browser access is granted unless `CORS_ALLOWED_ORIGINS` lists
origins explicitly.

## Data formats

- Identifiers of domain records are ULID strings.
- Timestamps are ISO 8601 in UTC.
- Enumerations are lowercase snake_case strings.
- EIINs are digit strings (leading zeros kept) with `eiin_verification: "not_verified"`.

## Checklist for a new endpoint

1. Route in the owning module's `routes/api_v1.php`, named `api.v1.<module>.<action>`.
2. Form Request for input; Policy, gate or institute context for authorization;
   tenant context from the path and the authenticated membership only.
3. Action for the workflow, in `ConcurrentTransaction` when it writes several
   tables, following the documented lock order.
4. Resource or presenter for output.
5. Token ability middleware and a rate limiter where sensitive.
6. Feature tests: success, validation, unauthenticated, forbidden, token
   ability, cross-record and cross-institute access, Bangla and English messages.
