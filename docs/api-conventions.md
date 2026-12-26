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
| 403 | `instructor_application.self_review_forbidden` | An Institute Admin acting on their own instructor application |
| 403 | `student_application.self_review_forbidden` | An Institute Admin acting on their own student application |
| 403 | `guardian_link.self_review_forbidden` | An Institute Admin deciding their own guardian link, or adding themselves as a guardian |
| 403 | `guardian_link.inactive` | The guardian's link is no longer verified, or the child's membership is not usable |
| 403 | `institute.feature_disabled` | The permission is authorised but its institute feature is off (`feature` field); applicant submissions answer 422 with the same code |
| 403 | `permission_grant.self_forbidden` | An Institute Admin changing their own permissions |
| 404 | `resource.not_found` | Unknown route, missing record, or access denied without revealing existence |
| 405 | `http.method_not_allowed` | Method not supported for this path |
| 409 | `auth.already_authenticated` | Registration while signed in |
| 409 | `resource.conflict` | Stale `version`, or a concurrent write after bounded retries |
| 409 | `institute_application.invalid_transition` | Not allowed in the current status (`status` field) |
| 409 | `institute_application.upload_in_progress` | A document upload has not finished |
| 409 | `instructor_application.invalid_transition` | Not allowed in the current status (`status` field) |
| 409 | `instructor_account.temporary_password_unavailable` | The account's temporary password may not be replaced |
| 409 | `student_application.invalid_transition` | Not allowed in the current status (`status` field) |
| 409 | `guardian_link.invalid_transition` | Not allowed in the link's current status (`status` field) |
| 409 | `student_account.password_unavailable` | The child's password is already set; this endpoint never replaces it |
| 409 | `student_account.temporary_password_unavailable` | The student's temporary password may not be replaced |
| 419 | `auth.csrf_token_mismatch` | Expired session / missing XSRF token (SPA) |
| 422 | `validation.failed` | Input failed validation; see `errors` |
| 422 | `institute_application.limit_reached` | Three open applications already |
| 422 | `institute_application.duplicate_open` | Same applicant already has an open application for this EIIN |
| 422 | `institute_application.applicant_ineligible` | Applicant account not active at approval |
| 422 | `institute.eiin_unavailable` | A registered institute already has this EIIN |
| 422 | `document.limit_reached` | Document limit reached (uploads in progress count) |
| 422 | `auth.current_password_incorrect` | The signed-in user's own password confirmation is wrong |
| 422 | `instructor_application.limit_reached` | Three open instructor applications already (`max_open_applications`) |
| 422 | `instructor_application.duplicate_open` | Already an open application to this institute |
| 422 | `instructor_application.already_instructor` | Already an instructor at this institute |
| 422 | `instructor_application.membership_unavailable` | The membership of this institute is suspended or revoked |
| 422 | `instructor_application.applicant_ineligible` | Applicant account not active at approval (`account_status`) |
| 422 | `instructor_application.institute_unavailable` | The institute is not active or its setup is not complete |
| 422 | `student_application.institute_unavailable` | The institute is not active or its setup is not complete (student and guardian workflows) |
| 422 | `student_application.limit_reached` | Five open student applications already (`max_open_student_applications`) |
| 422 | `student_application.applicant_ineligible` | The guardian's account is not active at approval |
| 422 | `guardian.account_ineligible` | A student account cannot act as a guardian |
| 422 | `guardian_link.duplicate_request` | An unresolved request for this institute and username already exists |
| 422 | `guardian_link.limit_reached` | Five open link requests already |
| 422 | `guardian_link.guardian_limit_reached` | The child already has four verified guardians (`max_verified_guardians`) |
| 422 | `guardian_link.student_unavailable` | No active Student member of this institute matches, or the child's membership is not usable |
| 422 | `guardian_link.already_linked` | The guardian already has a live link to this child |
| 422 | `permission_grant.not_delegable` | The permission cannot be delegated to Instructors |
| 422 | `permission_grant.target_ineligible` | The target is not an active Instructor member of this institute |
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
  `instructor-applications:read`, `instructor-applications:write`,
  `guardian:read`, `guardian:write`,
  `institute:read`, `institute:write`, `platform:read`, `platform:write`
  (platform abilities are granted only when the account holds a platform role
  at that moment). The response lists the abilities actually granted.
- While a password change is required, tokens get `account:read` and
  `account:password` only.
- **Abilities never grow.** Issue a new token after a required password
  change, after becoming a Global Admin or an Institute Admin, or when a
  feature needs an ability the current token lacks.
- Token abilities and user permissions are both required. Abilities are a
  ceiling, never a permission.
- **Browser-only endpoints (Phase 5, D-233).** The child-level staff
  endpoints T1, T2 and T12–T15 refuse any personal access token, whatever its
  abilities (403 `auth.forbidden`); they serve signed-in browser sessions
  only. No new token ability was added in Phases 2–5.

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

`GET /institutes/{institute}/memberships` adds `temporary_password_reissuable`
per member (a display hint; the reissue endpoint re-checks everything) and,
for viewers holding `institute.guardian_links.view`, `verified_guardians` on
Student rows (verified guardian links of this institute).

## Endpoints (Phase 1D-B)

Request bodies that contain access, ownership or status fields (`role`,
`roles`, `permissions`, `institute_id`, `membership_id`, `user_id`, `status`,
`origin`, `must_change_password`, …) are refused with 422. `GET /me` adds
`roles` to institute contexts and `instructor_applicant`
(`applications`, `open_applications`, `max_open_applications`, `can_apply`).

### Instructor applicant (own records only)

| Method | Path | Ability | Notes |
| --- | --- | --- | --- |
| GET | `/institute-directory?q=` | — (public, 60/minute per IP) | Active, set-up institutes by name or exact normalised EIIN; at most 20; no EIIN or contacts in results |
| POST | `/instructor-applications/registrations` | — (guest, 5/hour per IP) | Account + application: `display_name`, `phone?`/`email?`, `password`, `password_confirmation`, `locale?`, `requested_institute_id`, `designation?`, `applicant_message?`, `declaration_accepted`; 201 with `application` and `session_started` |
| GET | `/instructor-applications` | `instructor-applications:read` | Paginated |
| POST | `/instructor-applications` | `instructor-applications:write` | `requested_institute_id`, `designation?`, `applicant_message?`, `declaration_accepted` (10/hour) |
| GET | `/instructor-applications/{application}` | read | Institute, visible history, `feedback`, `allowed_actions` |
| POST | `/instructor-applications/{application}/resubmit` | write | `version`, `response_note` (10–2000), `designation?`, `declaration_accepted` |
| POST | `/instructor-applications/{application}/withdraw` | write | `version`, `reason?` |

### Institute Admin (institute in the path, own active membership)

| Method | Path | Ability | Permission |
| --- | --- | --- | --- |
| GET | `/institutes/{institute}/instructor-applications?status&q&page&per_page` | `institute:read` | `institute.instructor_applications.view` (`status` = `open` by default; masked contacts) |
| GET | `/institutes/{institute}/instructor-applications/{application}` | `institute:read` | view (full contacts, internal notes, `existing_membership`, `allowed_actions`) |
| POST | `/institutes/{institute}/instructor-applications/{application}/request-information` | `institute:write` | `…request_information`; `version`, `message` (10–2000), `internal_note?` |
| POST | `/institutes/{institute}/instructor-applications/{application}/approve` | `institute:write` | `…decide`; `version`, `applicant_note?`, `internal_note?` |
| POST | `/institutes/{institute}/instructor-applications/{application}/reject` | `institute:write` | `…decide`; `version`, `reason` (10–2000), `internal_note?` |
| POST | `/institutes/{institute}/instructors` | `institute:write` | `institute.instructor_accounts.create` (20/hour); `current_password`, `display_name`, `phone?`/`email?`, `designation?`, `locale?`; 201 with `membership`, `application`, `credentials` (`temporary_password`, `expires_at`), `Cache-Control: no-store` |
| POST | `/institutes/{institute}/memberships/{membership}/temporary-password` | `institute:write` | `institute.instructor_credentials.reissue` (10/hour); `current_password`; `credentials`, `Cache-Control: no-store` |

### Instructor

| Method | Path | Ability | Permission |
| --- | --- | --- | --- |
| GET | `/institutes/{institute}/instructor-workspace` | `institute:read` | `institute.instructor_workspace.view` (institute, own profile with masked identifiers, membership, approval) |

## Endpoints (Phase 1D-C)

Access, ownership and status fields in request bodies are refused with 422 as
in Phase 1D-B. `GET /me` adds `guardian` (`student_applications`,
`open_student_applications`, `max_open_student_applications`, `can_apply`,
`open_link_requests`, `pending_invitations`, `verified_children` — counts
only); the Guardian role appears as a role with scope `account`, a
`{ "type": "guardian", "key": "guardian" }` context and `account` permissions.

### Guardian (own records only; a child only through a verified link)

| Method | Path | Ability | Notes |
| --- | --- | --- | --- |
| POST | `/guardian-accounts/registrations` | — (guest, 5/hour per IP) | `display_name`, `phone`, `email?`, `password`, `password_confirmation`, `locale?`; 201 with `session_started` |
| GET | `/guardian/overview` | `guardian:read` | Any signed-in account: `is_guardian`, `children` (verified links only), `invitations` (institute and relationship only), `link_requests`, `applications`, `limits` |
| GET | `/guardian/children/{student}` | `guardian:read` | `guardian.children.view` + own verified link (else 404) + usable membership (else 403 `guardian_link.inactive`): student, credentials state, institute, membership, link, `is_last_verified_guardian` |
| GET | `/guardian-links` | `guardian:read` | Own links, paginated |
| GET | `/student-applications` | `guardian:read` | Own applications, paginated |
| GET | `/student-applications/{application}` | `guardian:read` | Visible history, `feedback`, `allowed_actions`, `student` (only while the own link is verified) |
| POST | `/student-applications` | `guardian:write` | `requested_institute_id`, `student_display_name`, `relationship`, `applicant_message?`, `declaration_accepted`, `submission_key` (UUID) (10/hour); 201, or 200 with `Idempotent-Replayed: true` for a repeated key |
| POST | `/student-applications/{application}/resubmit` | `guardian:write` | `version`, `response_note` (10–2000), `student_display_name?`, `relationship?`, `declaration_accepted` |
| POST | `/student-applications/{application}/withdraw` | `guardian:write` | `version`, `reason?` |
| POST | `/student-applications/{application}/student-password` | `guardian:write` | Applying guardian only (10/hour); `current_password`, `password`, `password_confirmation`; sets the child's first password once |
| POST | `/guardian-links` | `guardian:write` | `requested_institute_id`, `student_username`, `relationship`, `declaration_accepted` (10/hour); 202, same shape whether or not the username exists |
| POST | `/guardian-links/{link}/withdraw\|accept\|decline\|revoke` | `guardian:write` | `version`; revoke adds `remaining_verified_guardians` |

### Institute Admin (institute in the path, own active membership)

| Method | Path | Ability | Permission |
| --- | --- | --- | --- |
| GET | `/institutes/{institute}/student-applications?status&q&page&per_page` | `institute:read` | `institute.student_applications.view` (`status` = `open` by default; masked contacts) |
| GET | `/institutes/{institute}/student-applications/{application}` | `institute:read` | view (full contacts, internal notes, `possible_duplicates`, `student`, `allowed_actions`) |
| POST | `/institutes/{institute}/student-applications/{application}/request-information` | `institute:write` | `…request_information`; `version`, `message` (10–2000), `internal_note?` |
| POST | `/institutes/{institute}/student-applications/{application}/approve` | `institute:write` | `…decide`; `version`, `applicant_note?`, `internal_note?` |
| POST | `/institutes/{institute}/student-applications/{application}/reject` | `institute:write` | `…decide`; `version`, `reason` (10–2000), `internal_note?` |
| GET | `/institutes/{institute}/guardian-links?status&q&page&per_page` | `institute:read` | `institute.guardian_links.view` (`status` = `pending` by default) |
| GET | `/institutes/{institute}/memberships/{membership}/guardians` | `institute:read` | `institute.guardian_links.view`; Student members of this institute only (else 404); `student` and verified `guardians` (`link_id`, `display_name`, `relationship`, `is_primary`, `verified_at`, masked `phone`), primary first; no notes, reasons, pending or revoked links; `Cache-Control: no-store` |
| POST | `/institutes/{institute}/guardian-links/{link}/verify\|make-primary` | `institute:write` | `institute.guardian_links.decide`; `version` |
| POST | `/institutes/{institute}/guardian-links/{link}/reject\|revoke` | `institute:write` | `institute.guardian_links.decide`; `version`, `reason` (10–500), `internal_note?` |
| POST | `/institutes/{institute}/students` | `institute:write` | `institute.student_accounts.create` (+ `guardian_accounts.create` with a guardian) (30/hour); `current_password`, `display_name`, `locale?`, `guardian?` {`display_name`, `phone?`/`email?`, `relationship`}; 201 with `membership`, `username`, `credentials`, `guardian` {`state`: `created`\|`invited`, `link`, `credentials`}, `Cache-Control: no-store` |
| POST | `/institutes/{institute}/memberships/{membership}/guardians` | `institute:write` | `institute.guardian_accounts.create` (30/hour); `current_password`, `locale?`, `guardian`; 201 with `state`, `link`, `credentials`, `no-store` |
| POST | `/institutes/{institute}/memberships/{membership}/temporary-password` | `institute:write` | Student targets need `institute.student_credentials.reissue` and the strict student conditions |

### Student

| Method | Path | Ability | Permission |
| --- | --- | --- | --- |
| GET | `/institutes/{institute}/student-workspace` | `institute:read` | `institute.student_workspace.view` (institute, own profile and username, membership, verified guardians by name and relationship) |

## Endpoints (Phase 1D-D)

Every institute endpoint now checks effective permissions (decision D-093):
an authorised permission whose feature is off answers 403
`institute.feature_disabled` with `feature`; applicant submissions,
resubmissions, link requests and invitation acceptance answer 422 with the
same code. `GET /me` institute contexts add `disabled_features` and
`paused_permissions`. `GET /institutes/{institute}` (Institute Admin view) adds
`features` [{`key`, `enabled`}]. Applicant instructor and student applications
and guardian links add `paused`. `GET /institute-directory` accepts
`purpose` = `instructor` (default) | `student` | `guardian_link` and lists only
institutes whose matching feature is on. A reviewer without `…decide` receives
the restricted instructor-application resource (`restricted: true`).

### Global Admin

| Method | Path | Ability | Permission |
| --- | --- | --- | --- |
| GET | `/admin/institutes/{institute}/features` | `platform:read` | `platform.institute_features.view`; each feature: `key`, `enabled`, `default_enabled`, `version` (0 before the first change), `reason`, `changed_at`, `changed_by`, `permissions` |
| PUT | `/admin/institutes/{institute}/features/{feature}` | `platform:write` | `platform.institute_features.manage`; `enabled`, `version`, `reason` (10–500, required when disabling); stale version → 409 `resource.conflict` with `version`; unknown feature → 404; returns the list |

### Institute Admin

| Method | Path | Ability | Permission |
| --- | --- | --- | --- |
| GET | `/institutes/{institute}/memberships/{membership}/permissions` | `institute:read` | `institute.instructor_permissions.view`; `membership`, `self`, `eligible`, `can_manage`, `revision`, `permissions` (each delegable key: `feature`, `feature_enabled`, `granted`, `effective`, `granted_at`, `granted_by`) |
| PATCH | `/institutes/{institute}/memberships/{membership}/permissions` | `institute:write` | `institute.instructor_permissions.manage`; `revision` (64 hex, SHA-256), `changes` {key: bool} (1–3 keys). Only listed keys change; stale revision → 409 with `revision`; granting needs the feature on and the permission in the granter's own effective set; audited per grant and revocation |

## Endpoints (Phase 2)

Academic endpoints live in the `Academic` module and are gated by the
`academics` feature (D-104), so an authorised permission whose feature is off
answers 403 `institute.feature_disabled`. Every write runs in
`ConcurrentTransaction` and rechecks the actor's account, membership,
institute, feature and permission under locks
(`InstituteAuthority::recheck`) before it applies. Writes against a closed
session, or an ended or cancelled record, are refused rather than ignored
(D-112). A student's and a guardian's own reads do not pass through the
feature gate.

### Global Admin

| Method | Path | Ability | Permission |
| --- | --- | --- | --- |
| GET | `/admin/academic-catalog` | `platform:read` | `platform.academic_catalog.view`; levels with their subjects |

### Institute — reads

| Method | Path | Ability | Permission |
| --- | --- | --- | --- |
| GET | `/institutes/{institute}/academic-catalog` | `institute:read` | `institute.academic_structure.view` |
| GET | `/institutes/{institute}/academic-sessions` | `institute:read` | `institute.academic_structure.view`; paginated |
| GET | `/institutes/{institute}/academic-sessions/{session}` | `institute:read` | `institute.academic_structure.view`; classes with sections and subjects, live counts and `allowed_actions` |
| GET | `/institutes/{institute}/session-classes/{class}` | `institute:read` | `institute.academic_structure.view`; sections, subjects and the subjects still available at that level |
| GET | `/institutes/{institute}/class-sections/{section}` | `institute:read` | `institute.academic_structure.view` |
| GET | `/institutes/{institute}/class-sections/{section}/enrollments` | `institute:read` | `institute.enrollments.view`; `status` = `live` (default) or `ended`; paginated roster |
| GET | `/institutes/{institute}/academic-sessions/{session}/unenrolled-students` | `institute:read` | `institute.enrollments.view`; active students with no live enrolment in the session; `current_enrollment` = `none` \| `this_institute` \| `elsewhere` (the other institute is never named) |
| GET | `/institutes/{institute}/enrollments/{enrollment}` | `institute:read` | `institute.enrollments.view`; detail with the latest 10 history entries and the total |
| GET | `/institutes/{institute}/enrollments/{enrollment}/events` | `institute:read` | `institute.enrollments.view`; the full history, paginated |
| GET | `/institutes/{institute}/academic-sessions/{session}/instructor-assignments` | `institute:read` | `institute.instructor_assignments.view`; `status` = `live` \| `ended` |
| GET | `/institutes/{institute}/academic-sessions/{session}/assignable-instructors` | `institute:read` | `institute.instructor_assignments.view` |

### Institute — writes

| Method | Path | Ability | Permission |
| --- | --- | --- | --- |
| POST | `/institutes/{institute}/academic-sessions` | `institute:write` | `institute.academic_structure.manage`; `name`, `starts_on`, `ends_on` (defaults 1 Jan – 31 Dec, D-110) |
| PATCH | `/institutes/{institute}/academic-sessions/{session}` | `institute:write` | `institute.academic_structure.manage`; pinned `version`; draft sessions only |
| POST | `/institutes/{institute}/academic-sessions/{session}/activate` | `institute:write` | `institute.academic_structure.manage`; atomic; 422 `academic_session.activation_conflicts` with `conflicts` (≤ 50) and `conflict_count`; 422 `academic_session.active_exists` when another session is active |
| POST | `/institutes/{institute}/academic-sessions/{session}/close` | `institute:write` | `institute.academic_structure.manage`; completes active enrolments, cancels planned ones, ends live assignments; irreversible |
| POST | `/institutes/{institute}/academic-sessions/{session}/classes` | `institute:write` | `institute.academic_structure.manage`; `academic_level_id` from the catalog |
| POST | `/institutes/{institute}/session-classes/{class}/sections` | `institute:write` | `institute.academic_structure.manage`; `name` unique within the class |
| POST | `/institutes/{institute}/session-classes/{class}/subjects` | `institute:write` | `institute.academic_structure.manage`; 422 `academic_structure.subject_not_offered` when the subject is not offered at that level |
| PATCH | `/institutes/{institute}/class-sections/{section}` | `institute:write` | `institute.academic_structure.manage`; rename, pinned `version` |
| POST | `/institutes/{institute}/session-classes/{class}/archive`, `/class-sections/{section}/archive`, `/class-subjects/{subject}/archive` | `institute:write` | `institute.academic_structure.manage`; pinned `version`; 422 `academic_structure.in_use` while a live enrolment or assignment uses it (D-117) |
| POST | `/institutes/{institute}/enrollments` | `institute:write` | `institute.enrollments.manage`; `membership_id`, `class_section_id`, `roll_number` (optional). Planned in a draft session, active in the active one (D-102) |
| PATCH | `/institutes/{institute}/enrollments/{enrollment}` | `institute:write` | `institute.enrollments.manage`; roll change, pinned `version`; previous value kept in the history (D-116) |
| POST | `/institutes/{institute}/enrollments/{enrollment}/move` | `institute:write` | `institute.enrollments.manage`; closes the enrolment as `moved` and creates the new one, linked both ways |
| POST | `/institutes/{institute}/enrollments/{enrollment}/end` | `institute:write` | `institute.enrollments.manage`; `status` = `withdrawn` \| `transferred_out`, `reason` (10–500). Records the fact only (D-105) |
| POST | `/institutes/{institute}/enrollments/{enrollment}/cancel` | `institute:write` | `institute.enrollments.manage`; planned enrolments only; frees the roll |
| POST | `/institutes/{institute}/instructor-assignments` | `institute:write` | `institute.instructor_assignments.manage`; `membership_id`, `class_section_id`, `class_subject_id`; one instructor per subject of a section |
| POST | `/institutes/{institute}/instructor-assignments/{assignment}/end` | `institute:write` | `institute.instructor_assignments.manage`; optional `reason`; the roster closes on the instructor's next request (D-118) |
| POST | `/institutes/{institute}/instructor-assignments/{assignment}/cancel` | `institute:write` | `institute.instructor_assignments.manage`; planned assignments only |

### Instructor, Student and Guardian

| Method | Path | Ability | Permission |
| --- | --- | --- | --- |
| GET | `/institutes/{institute}/my-classes` | `institute:read` | `institute.assigned_classes.view`; the active session's own assignments with student counts |
| GET | `/institutes/{institute}/my-classes/{assignment}/students` | `institute:read` | `institute.assigned_classes.view`; name, roll and status only (D-106); the assignment is re-resolved on every request |
| GET | `/institutes/{institute}/my-enrollment` | `institute:read` | `institute.student_workspace.view`; the student's own class, section, roll, session and subjects; `upcoming` lists planned enrolments in a session that has not started (never part of the history); bounded `history` of earlier enrolments |
| GET | `/guardian/children/{student}/academic` | `guardian:read` | `guardian.children.view` through a verified link (`guardian.child` middleware); the same card for the child |

### Error codes added in Phase 2

`academic_session.active_exists`, `academic_session.invalid_transition`,
`academic_session.closed`, `academic_session.activation_conflicts`,
`academic_structure.duplicate`, `academic_structure.in_use`,
`academic_structure.archived`, `academic_structure.mismatch`,
`academic_structure.subject_not_offered`,
`enrollment.student_already_enrolled`, `enrollment.current_elsewhere`,
`enrollment.roll_taken`, `enrollment.student_ineligible`,
`enrollment.invalid_transition`, `instructor_assignment.duplicate`,
`instructor_assignment.instructor_ineligible`,
`instructor_assignment.invalid_transition` — 17 codes, each with a Bangla and
an English message. Clients branch on the code; a client that renders a code
it does not know must fall back to a readable sentence rather than print the
code (the session page keeps an allow-list with a generic fallback).

## Endpoints (Phase 3)

Staff endpoints live under `/admin` and use `platform:read` / `platform:write`
(no new ability, D-126); the institute library uses `institute:read` with the
`institute.member` middleware and needs both `academics` and `content_library`
(403 `institute.feature_disabled` when either is paused). Every writer runs in
`ConcurrentTransaction`, re-checks the actor with `PlatformAuthority` and
follows the Phase 3 lock order. Routes are named
`api.v1.<area>.<resource>.<action>`; record parameters that are not ULIDs
answer 404. Refusals follow a fixed precedence: middleware (401, ability 403),
Form Request (403 `auth.forbidden`, then 422), then in the Action authority
403, missing 404, ownership 403, status 409 `…invalid_transition` + `status`,
`version` 409 `resource.conflict` + `version`, database validation 422, domain
refusals.

Lists (`content-staff`, `contents`, `media`, `…/events`, `learning-concepts`)
use `PageResponse` (`data`, `links`, `meta` without `path` or `links`),
`page` ≥ 1 and `per_page` 1–50 (default 20). Plain-text fields are cleaned
(control and bidi characters removed, NFC, trimmed) before they are validated,
so a length rule counts what is stored and a text made only of such characters
is refused on its field.

### Content staff (Global Admin)

| Method | Path | Ability | Permission |
| --- | --- | --- | --- |
| GET | `/admin/content-staff` | `platform:read` | `platform.content_staff.view`; `status` = `active` (default) \| `revoked` \| `all`, `q` |
| POST | `/admin/content-staff` | `platform:write` | `platform.content_staff.manage`; `current_password`, `display_name`, `email`, `roles` (1–2 of `content_author`, `content_reviewer`), `locale`; 201 with the temporary password once and `Cache-Control: no-store`; throttle `content-staff-accounts` |
| PATCH | `/admin/content-staff/{staffUser}` | `platform:write` | `platform.content_staff.manage`; `current_password`, `revision` (SHA-256), `changes` (role → boolean); 409 `resource.conflict` + `revision`; 422 `platform_role.target_ineligible` for every ineligible target |

### Curricula (content staff; Global Admin reads)

| Method | Path | Ability | Permission |
| --- | --- | --- | --- |
| GET | `/admin/curricula` | `platform:read` | `platform.curriculum.view`; every catalog offering with its curriculum and allowed actions |
| POST | `/admin/curricula` | `platform:write` | `platform.curriculum.author`; `academic_level_id`, `subject_id`; 422 `curriculum.duplicate` + `curriculum_id` |
| GET | `/admin/curricula/{curriculum}` | `platform:read` | `platform.curriculum.view` |
| POST | `/admin/curricula/{curriculum}/versions` | `platform:write` | `platform.curriculum.author`; `textbook_edition`, `textbook_title`, `section_term`; 422 `curriculum_version.open_exists` + `open_version_id` |
| GET | `/admin/curriculum-versions/{curriculumVersion}` | `platform:read` | `platform.curriculum.view`; the outline, concepts, prerequisites, problems, latest 10 events and `allowed_actions` |
| PUT | `/admin/curriculum-versions/{curriculumVersion}/document` | `platform:write` | `platform.curriculum.author`, the author only; the whole outline pinned to `version`; body ≤ 4 MiB (413); throttle `content-documents` |
| POST | `…/{curriculumVersion}/submit`, `…/publish` | `platform:write` | author, or `platform.curriculum.review` (not the author); `version`; throttle `content-transitions` |
| POST | `…/{curriculumVersion}/request-changes` | `platform:write` | `platform.curriculum.review`, not the author; `version`, `message` 10–2000 |
| POST | `…/{curriculumVersion}/discard` | `platform:write` | author or reviewer; `version`, `reason` (required unless the author discards their own draft) |
| GET | `…/{curriculumVersion}/events` | `platform:read` | `platform.curriculum.view`; newest first |
| GET | `/admin/learning-concepts` | `platform:read` | `platform.curriculum.view`; `subject_id`, `q` |
| GET | `/admin/curricula/{curriculum}/coverage` | `platform:read` | `platform.content.view`; topics and concepts of the current version × lessons and variants |

### Lessons and media (content staff; Global Admin reads)

| Method | Path | Ability | Permission |
| --- | --- | --- | --- |
| GET | `/admin/contents` | `platform:read` | `platform.content.view`; `curriculum_id`, `status`, `kind`, `anchor`, `q`, `sort` (`submitted` only with `status=in_review`) |
| POST | `/admin/contents` | `platform:write` | `platform.content.author`; `curriculum_id`, `kind`, `anchor`, `curriculum_topic_id`, `curriculum_exercise_id`, `learning_concept_ids` (distinct, case-insensitive), `title`; 422 `curriculum_version.no_published` |
| POST | `/admin/contents/{content}/versions` | `platform:write` | `platform.content.author`; `curriculum_topic_id`; 422 `content_version.open_exists` + `open_version_id`, `content_version.anchor_unavailable` |
| GET | `/admin/content-versions/{contentVersion}` | `platform:read` | `platform.content.view` |
| PUT | `/admin/content-versions/{contentVersion}/document` | `platform:write` | `platform.content.author`, the author only; the whole lesson pinned to `version`; re-pins to the current curriculum version; body ≤ 4 MiB (413) |
| POST | `…/submit`, `…/publish` | `platform:write` | author, or `platform.content.review` (not the author); publish refuses 409 `content_version.curriculum_outdated` + `current_curriculum_version_id` and `…document_changed` |
| POST | `…/request-changes` | `platform:write` | `platform.content.review`, not the author; `message` 10–2000 |
| POST | `…/withdraw` | `platform:write` | `platform.content.review` (the author may withdraw); `reason` 10–2000 |
| POST | `…/discard` | `platform:write` | as for curricula |
| GET | `…/events`, `…/preview` | `platform:read` | `platform.content.view`; `preview` takes `locale` and answers a `LessonDelivery` with Studio media URLs |
| GET | `/admin/media` | `platform:read` | `platform.content.view`; stored media only; `kind`, `q` |
| POST | `/admin/media` | `platform:write` | `platform.content.author`; multipart `file` (PNG, JPEG ≤ 5 MB or MP3 ≤ 4 MB) and `label` 1–120; 503 `media.storage_failed` when the library is full or the file cannot be stored; throttle `content-media-uploads` |
| GET | `/admin/media/{mediaAsset}/file` | `platform:read` | `platform.content.view`; streamed with ETag and Range; throttle `content-media-streams` |

### Institute library

| Method | Path | Ability | Permission |
| --- | --- | --- | --- |
| GET | `/institutes/{institute}/content-library` | `institute:read` | `institute.content_library.view`; class subjects of draft and active sessions with their current curriculum |
| GET | `/institutes/{institute}/content-library/class-subjects/{classSubject}` | `institute:read` | the same; the current curriculum tree with placed lessons; `textbook_page` (1–999, Bengali digits accepted) |
| GET | `…/class-subjects/{classSubject}/lessons/{content}` and `…/media/{mediaAsset}` | `institute:read` | the same; placed published lessons only, media only when that version references it |
| GET | `/institutes/{institute}/my-classes/{instructorAssignment}/curriculum` | `institute:read` | `institute.assigned_content.view`; own active assignment in the active session |
| GET | `…/my-classes/{instructorAssignment}/lessons/{content}` and `…/media/{mediaAsset}` | `institute:read` | the same |

Media URLs in a `LessonDelivery` are relative and point at the route of the
page that delivered the lesson (Studio, Institute Admin library or instructor).

### Error codes added in Phase 3

`curriculum.duplicate`, `curriculum_version.open_exists`,
`curriculum_version.invalid_transition`, `curriculum_version.author_only`,
`curriculum_version.self_review_forbidden`, `curriculum_version.incomplete`,
`curriculum_version.prerequisite_cycle`, `curriculum_version.document_changed`,
`curriculum_version.no_published`, `content_version.open_exists`,
`content_version.invalid_transition`, `content_version.author_only`,
`content_version.self_review_forbidden`, `content_version.incomplete`,
`content_version.curriculum_outdated`, `content_version.anchor_unavailable`,
`content_version.document_changed`, `media.unavailable`,
`media.storage_failed`, `platform_role.target_ineligible` — 20 codes, each with
a Bangla and an English message in `lang/*/api.php`. Extra fields:
`open_version_id`, `curriculum_id`, `status`, `problems` and `problem_count`
(at most 50 problems, the count is the total), `cycle`,
`current_curriculum_version_id`, `field`, `media_id`. A body above the
document limit answers 413 with the existing `http.error`.

## Endpoints (Phase 4)

Learner endpoints live under **I** = `/institutes/{institute}/learning`
(routes in `app/Modules/Learning/routes/api_v1.php`, named
`api.v1.institutes.learning.…`). Middleware in order: `auth:sanctum`,
`account.active`, `account.locale`, `password.current`, `institute.member`,
then `ability:institute:read` + `throttle:learning-reads` (GET) or
`ability:institute:write` + `throttle:learning-writes` (POST; per minute and
per day, keyed by the user). No new token ability. Every Form Request
authorises `institute.learning.use` (403 `auth.forbidden`, or 403
`institute.feature_disabled` with `feature: "learning"` while the feature is
paused, which is its default), then validates (422), then resolves the
student's own current enrolment scope (404). Writers re-check the permission
inside their transaction.

Learner conventions:

- **Idempotency.** Every learner POST carries `request_key`, a UUID lower-cased
  by the Form Request (`start_key` on the stored run or walk). It is a
  per-tap command key, not a form submission (`submission_key` stays the
  Phase 1D-C name). A repeat of the same key and payload answers the stored
  result with `Idempotent-Replayed: true` (first responses `false`); the same
  key with another payload answers 422 `learning.key_reused`. L4, L5 and L13
  share one run key space. L8 and L14 are state-idempotent and send no header.
- **No client scope.** `student_user_id`, `institute_id`, enrolment,
  `content_version_id`, `curriculum_version_id`, `status`, `outcome`,
  `is_correct`, `is_evidence`, `state`, `kind`, `mode`, `version`,
  `option_id`, `item_id`, `positions`, `reason`, `amount`, `badge_key`,
  `stars` and a `class_subject_id` already in the path are **prohibited**
  (422). Learners answer by the shown keys only.
- **Caching.** Every learner and guardian JSON response is `{data: …}` with
  `Cache-Control: no-store, private` and `Pragma: no-cache`. Learner media (L10)
  keep the Phase 3 stream headers (`private, no-cache`, ETag, Range).
- **No answer leaks.** Before a question is answered nothing in a response
  carries its correctness, answer, hint, explanation or feedback; after it,
  only `answer.correct` and the chosen option's feedback (or the hint). The
  end-of-run `review` appears only for a completed `lesson` or `review` run on
  the Asia/Dhaka date it ended, minus questions waiting in another open run
  (`review_withheld` counts them). Option and item row ids, lineages and
  positions never appear. A run whose pinned version was withdrawn answers
  `content_withdrawn: true` with no texts or answers of that version.
- **Refusal precedence** (every learner write): middleware (401, account or
  password 403, membership 404/403, ability 403), Form Request (403, 422),
  then in the Action: profile lock, authority re-check (403), current enrolment
  (404), start-key replay (L4, L5, L11, L13), record in scope (404), key
  replay (L7, L9), run or walk usability (409), already answered (L9), state
  (409 `learning_run.invalid_step`), database validation (422), domain
  refusals. A stale walk is ended and committed before the 409.

### Learner (signed-in student; `institute.learning.use`)

| # | Method | Path | Ability | Notes |
| --- | --- | --- | --- | --- |
| L1 | GET | **I** | `institute:read` | `LearningHome`: current class, subjects, the open run to continue, due refreshers (≤ 3 plus the total), active walks and foundation offers, the child's reward summary; `current_class: null` without a current enrolment |
| L2 | GET | **I**`/class-subjects/{classSubject}` | `institute:read` | `LearnerSubject`: the curriculum tree with lesson statuses, refreshers, walk or offer; `textbook_page` 1–999 (Bengali digits accepted) |
| L3 | GET | **I**`/progress` | `institute:read` | `LearnerProgress`: per subject, lessons finished of placed and concept states |
| L4 | POST | **I**`/class-subjects/{classSubject}/lessons/{content}/runs` | `institute:write` | `request_key`; starts or resumes a lesson run of a placed lesson; 201 new, 200 resumed or replayed |
| L5 | POST | **I**`/class-subjects/{classSubject}/reviews` | `institute:write` | `request_key`, `learning_concept_id`; starts or resumes a refresher run for a due concept; 409 `learning_review.not_due` + `due_on`, 409 `learning.no_material` |
| L6 | GET | **I**`/runs/{learningRun}` | `institute:read` | `LearningRun`: state, delivered variants with decks, the open round, result, same-day review |
| L7 | POST | **I**`/runs/{learningRun}/confusions` | `institute:write` | "I didn't understand": `request_key`, `from_variant`, `block_lineage_id?`; allowed while `explaining`, and while `checking` for `full` runs; answers the next variant with its deck |
| L8 | POST | **I**`/runs/{learningRun}/checks` | `institute:write` | "Got it? Then show me": `request_key`, `round_number` (1–2); opens the round, or completes a question-less lesson as `read` after its minimum reading time |
| L9 | POST | **I**`/runs/{learningRun}/answers` | `institute:write` | `request_key`, `run_question_id` and exactly one of `option_key` (1–4), `number` (Bengali digits accepted) or `arrangement` (3–5 keys); answers `AnswerResult` with the graded answer, the run, the next variant after a failed round and the `rewards` written; 409 `learning_run.question_answered` + `run_question_id` |
| L10 | GET | **I**`/runs/{learningRun}/media/{mediaAsset}` | `institute:read` | streams a picture, narration or Lottie JSON of the run's pinned, non-withdrawn version only; throttle `content-media-streams` |
| L11 | POST | **I**`/class-subjects/{classSubject}/remediations` | `institute:write` | starts a foundation walk: `request_key`, `learning_concept_id`; 201 created, 200 existing or replayed; 422 `learning_remediation.not_needed` + `reason`, 409 `learning_remediation.active_exists` + `remediation_id` |
| L12 | GET | **I**`/remediations/{learningRemediation}` | `institute:read` | `Remediation`: path, steps, pointer, `stale` |
| L13 | POST | **I**`/remediations/{learningRemediation}/runs` | `institute:write` | `request_key`; starts or resumes the walk's next probe or lesson run (201 / 200), or answers `run: null` when the walk ended; 409 `learning_remediation.inactive` + `status` |
| L14 | POST | **I**`/remediations/{learningRemediation}/leave` | `institute:write` | `request_key`; ends the walk (`abandoned` / `left`); an ended walk answers 200 |
| L16 | GET | **I**`/rewards` | `institute:read` | `LearnerRewards`: the child's own star total, this week, recent stars, streak (current, best, the last 7 days with rest days) and badges; works without a current class |

Actors: an Instructor or Institute Admin gets 403 `auth.forbidden` on L1–L14
and L16; a Global Admin or content staff member (no membership) and a student
of another institute get 404; a student without a current enrolment gets 200
with empty lists on L1, L3 and L16 and 404 elsewhere.

### Guardian

| # | Method | Path | Ability | Notes |
| --- | --- | --- | --- | --- |
| L15 | GET | `/guardian/children/{student}/learning` | `guardian:read` | `guardian.child` middleware + `guardian.children.view`, like the child's class card (D-104); not feature-gated (`paused: true` instead); `available`, this week's active days and lessons finished, ≤ 3 "doing well" and ≤ 3 "needs help" concept names per subject, refreshers waiting, this week's stars and ≤ 3 badges, all recorded at the link's institute only; throttle `learning-reads` |

### Changed Phase 3 endpoints (same routes and names)

- `PUT /admin/content-versions/{contentVersion}/document` accepts two
  optional keys: `check_questions` (the whole list; absent = unchanged; types
  `choice`, `number`, `match`, `order`, `blank`, with `options` or `items`)
  and `slides` (pre-made slides per variant; absent = unchanged). A variant
  holding both blocks and slides is refused (422
  `content.validation.variant_mixed`).
- Every response that returns `ContentVersionDetail` (POST `/admin/contents`,
  POST `/admin/contents/{content}/versions`, GET
  `/admin/content-versions/{contentVersion}`, the document PUT, and POST
  `…/submit`, `…/request-changes`, `…/publish`, `…/withdraw`, `…/discard`) adds
  `check_questions` (with answers, for staff) and `slides` per variant, and
  lists slide media under `media`. Draft `problems` gain the new check and
  slide problem codes.
- POST `…/withdraw` also accepts a `superseded` version, and
  `allowed_actions.withdraw` is true for it (reviewers), so a faulty old
  version can be taken away from open learner runs.
- GET `…/preview` answers `LessonPreview`: a `LessonDelivery` whose variants
  carry `deck` and whose media carry `duration_ms`, plus `check_questions`
  with answers, feedback, hints and the correct pairs or order (staff only).
- GET `/admin/media` accepts `kind=lottie`; GET and POST `/admin/media`
  answer `MediaAsset` with `duration_ms` (null except for Lottie); POST
  accepts a `.json` Lottie (≤ 1 MiB, validated by `LottieValidator`; a
  refusal is 422 `validation.failed` on `file` with one of the 22
  `media.lottie.<reason>` messages). `.lottie` archives and PDFs are never
  uploaded: the Studio converts them in the browser. The upload limit is 600
  an hour (60 in Phase 3, 300 for PDF decks, 600 since O-16 so that a
  PowerPoint scene deck of up to 150 pictures can be imported).
- GET `/admin/media/{mediaAsset}/file` and the two library media routes stream
  Lottie as `application/json`.
- GET `/institutes/{institute}/content-library/class-subjects/{classSubject}/lessons/{content}`
  and GET `/institutes/{institute}/my-classes/{instructorAssignment}/lessons/{content}`
  answer `LessonDelivery` with `deck` on every variant (pre-made slide variants
  now appear, with `blocks: []`) and `duration_ms` on media.
- Values only: the Studio contents list, the coverage view and the library
  subject pages count slide variants in their `variants` lists.
- A save or publish whose referenced stored Lottie fails the current rules
  answers the existing 422 `media.unavailable` with `media_id`, `field` and
  `reason`.
- `content_version.saved` audit entries gain `question_count` and
  `slide_count`. Every other Phase 3 response is unchanged.

### Error codes added in Phase 4

| Code | HTTP | Extra fields |
| --- | --- | --- |
| `learning_run.unavailable` | 409 | `reason` (`enrollment_changed`, `class_subject_unavailable`, `content_withdrawn`, `remediation_ended`, `content_unplaced`, `idle`) |
| `learning_run.invalid_step` | 409 | `status`, `current_variant` |
| `learning_run.question_answered` | 409 | `run_question_id` |
| `learning.key_reused` | 422 | — |
| `learning.no_material` | 409 | — |
| `learning_review.not_due` | 409 | `due_on` (null when the concept has no mastery row) |
| `learning_remediation.not_needed` | 422 | `reason` (`not_in_curriculum`, `not_struggling`, `no_prerequisites`, `no_material`, `cooldown`) |
| `learning_remediation.active_exists` | 409 | `remediation_id` |
| `learning_remediation.inactive` | 409 | `status` |

Nine codes (`App\Support\Api\ApiErrorCode`), each with a Bangla (তুমি) and an
English message in `lang/*/api.php`. Reused codes: `resource.not_found`,
`resource.conflict`, `auth.*`, `validation.failed`,
`institute.feature_disabled`, `institute.membership_inactive`,
`guardian_link.inactive`, `http.rate_limited`, `media.unavailable` (now with
`reason` for a stored Lottie). Mini-game answers, slide documents and Lottie
uploads are refused by field validation, never by new codes, and rewards are
never a refusal. The web client maps the nine codes to camelCase message keys
through an allow-list (`LEARNING_ERROR_KEYS` in `resources/js/utils/learning.ts`)
with a generic fallback; the codes only a stale screen can meet reload the
record and explain gently instead of refusing.

### Interactive slides (O-16): the `scene` slide

A PowerPoint file is converted in the author's browser into an inert **scene**
(format and limits: `docs/interactive-slides.md`; TypeScript contract:
`resources/js/components/slides/scene/types.ts`). No new endpoint and no new
error code: the scene travels in the existing document PUT and the existing
deliveries.

**Document input.** A slide of `slides.<variant>[n]` may have `type: 'scene'`
with `hold_seconds: null`, `loop: false`, `still_frame: null` (anything else is
422 `content.validation.scene_no_timing` at the field). Each language row
(`translations.bn` required; `en` all-or-nothing like every slide, D-187) is

```
{ "visual_media_id": <the start slide's base picture>,
  "alt": <the start slide's alt, cleaned, cut at 250 characters (code points), trimmed>,
  "caption": null, "transcript": null, "audio_media_id": null,
  "scene": { "v": 1, "size": {"w", "h"}, "start": <slide key>,
             "slides": [ { "key", "alt", "altAuto", "base": <media id>,
                           "layers": [ {"key", "media", "x", "y", "w", "h", "label", "hidden"} ],
                           "hotspots": [ {"key", "x", "y", "w", "h", "label", "jump", "steps", "layer"} ],
                           "animations": [ {"layer", "effect": scale | fade | rotate} ],
                           "onEnter": [ {"at", "op", "layer"} ] } ] } }
```

`scene` is refused on any other slide type (`scene_not_here`) and required on a
scene row (`scene_missing`). A scene row has no caption, transcript or
narration (`scene_row_plain`); its picture must be the start slide's base
(`scene_poster_mismatch`) and its alt text the start slide's (`scene_alt_mismatch`:
the server cuts the *cleaned* text). A variant that holds a scene row holds
only that row (`scene_alone`), and never blocks as well (`variant_mixed`). A
scene counts as one slide in the 30-per-variant and 60-per-version limits, and
as the slides it plays in the small-steps minimum and in the refresher and
practice-set length limits (`refresher_too_long`, `practice_too_long`).

**Normalisation.** What the server stores, hashes and delivers is the scene
after validation: texts cleaned (control and bidi characters removed, NFC),
media ids lower-cased, keys in the contract's order, whole floats as integers
and any other number kept to 15 significant digits (the JSON column reads more
back one step off). The 200 KiB limit is measured on that stored form, so a
saved scene always validates again.

**Scene problems (422 `validation.failed`).** One entry per problem at
`slides.<variant>.<n>.translations.<lang>.scene` plus the path inside the scene
(`.slides.2.hotspots.0.jump.to`), each with the message
`content.validation.scene_<code>` in the request's language, at most 20 per
scene. The codes: `shape`, `unknown_key`, `required`, `version`, `size_range`,
`number_type`, `number_range`, `text_type`, `text_length`, `text_markup` (a web
address or `<` `>` in a text), `alt_empty` / `label_empty` (no visible
character), `bool_type`, `enum`, `key_pattern`, `key_duplicate`, `media_ref`,
`start_unknown`, `jump_unknown`, `jump_shape`, `layer_unknown` (also a
hotspot's `layer`), `hotspot_inert`, `box_small`, `box_outside`,
`offsets_order`, `offsets_edge` (a fade or rotate must start at 0 and end at 1),
`by_shape`, `keyframe_shape`, `keyframes_few` (fewer than 2), `repeat` (not a
whole number 1…1000 or `"indefinite"`), `cycle_short` (an effect that runs more
than once with a cycle under 400 ms), `flash_rate` (the fades of one picture, and
its `onEnter` show/hide steps, flash more than 3 times a second; path
`.slides.<s>.animations.<i>.effect` or `.slides.<s>.onEnter`), `shake_rate` (the
rotations and size changes of one picture shake or pulse more than 3 times a
second; path `….animations.<i>.effect`), `steps_dense` (one step list, `onEnter`
or `hotspots.<h>.steps`, shows and hides one picture more than 6 times in a
second; path the list), `slides_empty`, `limit_slides`,
`limit_layers`, `limit_hotspots`, `limit_steps` (per hotspot 16, `onEnter` 32),
`limit_animations`, `limit_keyframes` (more than 8), `limit_media` (more than
150 distinct pictures), `limit_bytes`. The three motion codes (D-244, D-248) are
decided per picture of a slide, not per effect or per scene: in any window of
1000 ms at most 6 fade swings, 6 rotate or size swings and, in one step list, 6
toggles; each is reported once per timeline or list, and the message gets the
limit in plain words (`:max` is 3 times a second, or 6 times in a second for the
steps). The algorithm and the shared test vectors are in
`docs/interactive-slides.md` "Flicker and shake". A scene node of more than 50 000 entries
or 12 nesting levels is refused before any rule runs, at the scene's path, with
`curriculum.validation.too_many_entries` / `too_deep`.

**Pictures.** Every picture of a scene (each base and layer) must be a stored
image the author may use; otherwise the existing 422 `media.unavailable` names
`media_id` and `field` (the scene path of the picture) and `reason`. They are
part of the version's media closure: the pinned media of the lesson, the
content hash (the scene as canonical JSON and each picture's id and bytes),
the publish re-check, the library, the Studio preview and the learner media
route all include them. A learner's media request is decided per request (the
run's owner, the version not withdrawn, the file stored); only the list of
media ids of a published or superseded version is remembered (cache key
`content-media-ids:<version id>:<document sha256>`).

**Submit and publish.** A stored scene that no longer follows the current rules
(a draft saved under older rules, a poster or alt text that no longer matches)
is the draft problem `scene_invalid` with `variant`, `slide_id`, `locale` and
`reason` (a scene code, or `poster` / `alt` for the row), shown in
`problems` of the detail and in the 422 `content_version.incomplete` of
`…/submit`.

**Delivery.** In a `LessonDelivery` deck (Studio preview, both library lessons,
the learner run) a scene is one slide
`{ kind: 'scene', index, key, hold_ms: 0, alt, scene }`, where `scene` is the
stored scene plus `media`, a map of every picture id to its `DeliveredMedia`
(URLs of that surface's media route). A scene that names a picture that cannot
be shown is left out of the deck. A question-less lesson whose primary deck is
a scene waits as many times the 3-second slide floor as the scene has slides,
at most 60 s (`read_wait_ms`), like the same deck as pictures.

Twenty-six new endpoints in two new modules and two existing ones: the
Assessment routes (`app/Modules/Assessment/routes/api_v1.php`: T3–T16,
S1–S5), the Analytics routes (`app/Modules/Analytics/routes/api_v1.php`: T1,
T2, O1, O2, G1), the practice start in the Learning routes (P1) and the Studio
catalogue in the Content routes (C1). Middleware: `auth:sanctum`,
`account.active`, `account.locale`, `password.current`, `institute.member`
(institute paths), then the ability and a per-user limiter:
`analytics-reads` (`vth.analytics.reads_per_minute`) for teacher and admin
reads, `assessment-writes` (`vth.assessment.writes_per_minute`) for teacher
writes, and the Phase 4 `learning-reads` / `learning-writes` for the
student's and guardian's routes. No new token ability.

**TI** = `/institutes/{institute}/my-classes/{instructorAssignment}`;
**SA** = `/institutes/{institute}/my-assessments`.

Phase 5 conventions:

- **Features.** `class_insights` (T1–T3, O1) and `assessments` (T4–T16, O2,
  S1–S5) are off by default (O-11); while off a route answers 403
  `institute.feature_disabled` with `feature`. Teacher and admin routes also
  need `academics`. P1 is part of `learning`; G1 is not feature-gated and
  reports `paused` (a feature switched off after being on) and
  `learning_started` instead.
- **Children named by enrolment.** Staff responses and staff paths name a
  child by the **current enrolment id** (`enrollment_id`, `{enrollment}`),
  never the user id; lists of children are in the Phase 2 roster order.
- **Browser session only.** T1, T2, T12, T13, T14 and T15 (child-level staff
  data) refuse a personal access token whatever its abilities: 403
  `auth.forbidden` (`ChildDataChannel`, D-233). The bank, builder, prints,
  aggregates and the student's and guardian's own routes stay available to
  tokens.
- **Audit, fail-closed.** T1, T2, T12, T13, T14, T15 and the lifecycle writes
  (T6, T8–T11) write one audit row before the response; if it fails the
  request answers 500 with no data. A row of a read that lists children
  carries `enrollment_ids`.
- **Private JSON.** Every Phase 5 response (`PrivateJson`) is `{data: …}`, or
  `{data: [...], meta: {...}}` plus pinned sibling keys for the paginated
  lists (T4 adds `curriculum_available` and `filters`, O2 adds
  `min_group_size`), with `Cache-Control: no-store, private` and `Pragma:
  no-cache`; replayable writes add `Idempotent-Replayed: true|false`.
- **Query allow-lists.** Every GET accepts exactly its listed query keys and
  answers 422 `validation.failed` (`prohibited`) at any other key, including
  `sort`, `order` and every id. T1, T2, T3, T7, T12, T13, T14, O1, S1 and S2
  take no query key; T4 takes `topic_lineage_id`, `learning_concept_id`,
  `learning_misconception_id`, `type`, `paper_only` (`0` or `1`), `page`,
  `per_page`; T5 `status`, `page`, `per_page`; O2 `page`, `per_page`; T16
  `copy` (`questions` or `key`); G1 `week`; C1 `curriculum_id`,
  `curriculum_version_id`.
- **No client scope or free text.** Every write body prohibits
  `institute_id`, `class_section_id`, `class_subject_id`,
  `instructor_assignment_id`, `student_user_id`, `enrollment_id`,
  `student_enrollment_id`, `status`, `is_correct`, `correct`, `item_count`,
  `curriculum_version_id`, `option_id`, `score`, `rank`, `sort`, `order`,
  `note`, `comment`, `remark` and `reason` (422). The assessment title is the
  only teacher free text (≤ 80, plain; a title naming a child of the section
  is refused).
- **Answer secrecy.** Student assessment responses never carry correctness,
  correct numbers or orders, feedback, hints, explanations, misconceptions or
  option and item row ids beyond the item id, before or after the end. After
  the end a child sees "N of M right" only while at least 3 items are not
  voided.
- **Suppression.** Institute Admin counts are `CountBand {value, suppressed}`
  with `min_group_size` (5, configurable, never below 3), which O1 and O2
  return; T1 returns `stuck_spot_min_students`.

### Teacher (active assignment; `institute.class_insights.view` / `institute.assessments.manage`)

| # | Method | Path | Notes |
| --- | --- | --- | --- |
| T1 | GET | **TI**`/insights` | `ClassInsights`: concept states, recurring mistakes with names and teacher tips, mistakes in class tests, study days, stuck spots, `data_since`, `stuck_spot_min_students`; audited; browser only |
| T2 | GET | **TI**`/insights/students/{enrollment}` | `StudentInsight` of one child of the section; audited; browser only |
| T3 | GET | **TI**`/misconceptions/{learningMisconception}/practice-sheet` | `PracticeSheet`: printable practice for one misconception (no child data) |
| T4 | GET | **TI**`/question-bank` | `BankPage`: question-set questions placed under the class subject's current curriculum version, with `used_in_ended_checks` |
| T5 | GET | **TI**`/assessments` | `Paginated<TeacherAssessmentRow>`, newest first |
| T6 | POST | **TI**`/assessments` | `create_key`, `title`, `delivery`; 201 new, 200 replayed |
| T7 | GET | **TI**`/assessments/{assessment}` | `TeacherAssessment` with items and problems |
| T8 | PUT | **TI**`/assessments/{assessment}` | draft save: `version`, `title`, `delivery`, `opens_on`, `closes_on`, `question_ids` (≤ 20, in order) |
| T9 | POST | **TI**`/assessments/{assessment}/publish` | `version`; 422 `assessment.incomplete` + `problems`, 422 `assessment.open_limit` |
| T10 | POST | **TI**`/assessments/{assessment}/close` | `version` |
| T11 | POST | **TI**`/assessments/{assessment}/cancel` | `version`; 409 `assessment.has_responses` once answers or marks exist |
| T12 | GET | **TI**`/assessments/{assessment}/results` | `AssessmentResults`: per question, per letter with the misconception behind each wrong letter, per child in roll order; audited; browser only |
| T13 | GET | **TI**`/assessments/{assessment}/paper-sheets` | `PaperSheetRoster`; audited; browser only |
| T14 | GET | **TI**`/assessments/{assessment}/paper-sheets/{enrollment}` | `PaperSheet`; audited; browser only |
| T15 | PUT | **TI**`/assessments/{assessment}/paper-sheets/{enrollment}` | `version` (null for the first save), `absent`, `marks` (per item exactly one of `option_letter` A–D, `number`, `no_answer`); audited with counts only; browser only |
| T16 | GET | **TI**`/assessments/{assessment}/print` | `PrintableAssessment`; `copy=questions` or `copy=key` (no child data) |

An assignment an Institute Admin made for themselves answers 404 on T1–T16
(D-234). Every assessment path is scoped to the assignment's section and
class subject (404 otherwise).

### Institute Admin (`institute.learning_overview.view` / `institute.assessments.oversee`)

| # | Method | Path | Notes |
| --- | --- | --- | --- |
| O1 | GET | `/institutes/{institute}/oversight/learning` | `InstituteLearningOverview`: the active session's classes and subjects, sections merged, CountBands, `min_group_size`; no names or child ids |
| O2 | GET | `/institutes/{institute}/oversight/assessments` | `Paginated<AssessmentOversightRow>` plus `min_group_size`: published, closed and cancelled checks with participation bands per section; no results |

### Student (`institute.assessments.take`, practice under `institute.learning.use`)

| # | Method | Path | Notes |
| --- | --- | --- | --- |
| P1 | POST | `/institutes/{institute}/learning/class-subjects/{classSubject}/practice-runs` | `request_key`, `learning_misconception_id`; starts or resumes a practice run (201 / 200); 409 `learning_practice.not_offered` + `reason` (`not_recurring`, `practised_today`, `daily_limit`) |
| S1 | GET | **SA** | `StudentAssessments` of the current enrolment's section |
| S2 | GET | **SA**`/{assessment}` | `StudentAssessmentView` |
| S3 | POST | **SA**`/{assessment}/attempt` | `request_key`; starts or resumes the attempt (201 / 200) |
| S4 | POST | **SA**`/{assessment}/attempt/answers` | `request_key`, `item_id`, exactly one of `option_key`, `number`, `arrangement`; answers without correctness |
| S5 | POST | **SA**`/{assessment}/attempt/submit` | `request_key`; hands in (state-idempotent) |

A child who moved section sees the old section's checks as 404, also on a
replay.

### Guardian and content staff

| # | Method | Path | Notes |
| --- | --- | --- | --- |
| G1 | GET | `/guardian/children/{student}/weekly-summary` | `guardian:read`, `guardian.child`; `GuardianWeeklySummary` of the week `week` (one of this week and the three before, else 422 `analytics.validation.week_unavailable`); facts only, at the link's institute |
| C1 | GET | `/admin/misconceptions` | `platform:read`; `platform.curriculum.view` or `platform.content.view`; the catalogue of a curriculum version with usage counts and `no_practice_set` / `few_links` warnings; no learner-derived data |

### Changed endpoints (same routes and names)

- Curriculum version responses add `misconceptions`; the document PUT accepts
  `misconceptions` (absent = unchanged); new problem codes
  `misconception_texts_missing` and `english_incomplete`.
- `POST` and `GET /admin/contents` accept the kinds `practice` and
  `question_set`; content version responses add `practice_target`,
  `available_misconceptions`, `learning_misconception_id` on every option and
  `wrong_numbers` on every question; the document PUT accepts them; the
  preview adds `misconception`, `wrong_numbers` and `practice_target`.
- L1 adds `practice_offers` (≤ 3); L2 adds `mistakes`; run states may be of
  kind `practice` and add `focus_misconception`; a `NextStep` may be a
  `practice_offer`.
- `/me` institute contexts add `never_enabled_features`; the institute's own
  `features` add `never_enabled` (O-11).
- Library, coverage, L3 and L15 are unchanged (placement defaults exclude the
  new kinds).

### Error codes added in Phase 5

| Code | HTTP | Extra fields |
| --- | --- | --- |
| `assessment.invalid_transition` | 409 | `status` |
| `assessment.not_open` | 409 | `phase`, `opens_on`, `closes_on` |
| `assessment.attempt_closed` | 409 | `status` |
| `assessment.item_answered` | 409 | `item_id` |
| `assessment.item_unavailable` | 409 | `item_id` |
| `assessment.has_responses` | 409 | — |
| `assessment.open_limit` | 422 | `max` |
| `assessment.incomplete` | 422 | `problems` |
| `assessment.draft_limit` | 422 | `max` |
| `learning_practice.not_offered` | 409 | `reason` |

Ten codes (`App\Support\Api\ApiErrorCode`) with Bangla and English messages
in `lang/*/api.php` (child-facing codes use তুমি, staff-facing আপনি). Reused:
`validation.failed`, `resource.not_found`, `resource.conflict`, `auth.*`,
`institute.feature_disabled`, `institute.membership_inactive`,
`guardian_link.inactive`, `http.rate_limited`, `learning.no_material`,
`learning.key_reused`, `learning_run.*`, `curriculum_version.no_published`.
The client maps them through allow-lists (`resources/js/utils/assessments.ts`,
`resources/js/utils/learning.ts`); `practised_today` and `daily_limit` read
as encouragement, never as an error.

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

1. Route in the owning module's `routes/api_v1.php`, named `api.v1.<module>.<action>`
   (since Phase 3: `api.v1.<area>.<resource>.<action>`, for example
   `api.v1.admin.content-versions.publish`).
2. Form Request for input; Policy, gate or institute context for authorization;
   tenant context from the path and the authenticated membership only.
3. Action for the workflow, in `ConcurrentTransaction` when it writes several
   tables, following the documented lock order.
4. Resource or presenter for output.
5. Token ability middleware and a rate limiter where sensitive.
6. Feature tests: success, validation, unauthenticated, forbidden, token
   ability, cross-record and cross-institute access, Bangla and English messages.
