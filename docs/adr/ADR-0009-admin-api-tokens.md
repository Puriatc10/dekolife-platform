# ADR-0009: No API token for the admin role; tokens carry a minimal ability set

- **Status:** Accepted (agent decision, pending owner review)
- **Date:** 2026-12-06
- **Deciders:** Security reviewer; architecture owner; backend owner
- **Related:** REQ-IAM-004, REQ-ADM-001; ADR-0007; `../architecture/security-architecture.md` §3; `../api/error-model.md` §4.2

## Context

Sanctum tokens are issued by `POST /api/v1/auth/token` (mobile + password) and
`POST /api/v1/auth/otp-token` (mobile + SMS code) so the mobile client can talk to the same
accounts and roles as the web application (پیوست ۱: the backend also serves the app).

Two properties of that path collide with the contract:

1. **The admin panel is protected by a second factor** (پیوست ۱ بند ۷). The session guard
   enforces TOTP through `EnsureAdminTwoFactor`; a bearer token has no session and no
   challenge, so an admin who obtained a token would bypass the second factor for as long as
   the token lives.
2. **A token was issued with `['*']`.** Every endpoint added later is automatically inside the
   blast radius of a stolen phone, and a 30-day token is a long time to hold that.

A third, smaller hole: an account whose temporary password is still in force
(`must_change_password`, پیوست ۶ بند ۸) could mint a token and use the API while the web
session would have refused it.

## Decision

1. **Admin accounts are refused an API token.** Both issuing endpoints return `403` with
   `error.code = admin_token_forbidden`, after credentials/OTP are verified, and the refusal
   is written to the audit trail (`api.token.denied`). We chose the block over "verify 2FA,
   then issue" because the simpler rule is the one that cannot be misconfigured: there is no
   second-factor state to keep in sync between a session and a bearer token, no new
   challenge-token endpoint, and no window in which a token outlives a 2FA reset.
2. **`must_change_password` blocks issuing** with `error.code = password_change_required`,
   mirroring `EnsurePasswordIsChanged` for the session guard.
3. **Tokens are least-privilege.** `AuthTokenController::DEFAULT_ABILITIES` is the single
   place abilities are defined; today it is `identity:read` (what `GET /api/v1/me` needs). A
   new endpoint that needs more adds its ability there *and* checks it, rather than inheriting
   `['*']`. The ability list is returned in the token response and recorded in the audit row.

If the client later asks for an admin mobile client, the path is an addendum plus a
`two_factor_verified` short-lived token (or an OAuth device flow); it is not a relaxation of
this rule.

## Consequences

**Positive**

- The mandatory admin second factor cannot be sidestepped by a token, by construction.
- A stolen customer token reaches exactly one read-only endpoint, not every endpoint the
  account will ever be entitled to.
- The refusal is observable: the audit trail records who tried to obtain an admin token.

**Negative**

- The mobile app cannot be used with an admin account. Acceptable: the contract asks for an
  admin **panel**, and nothing in the appendices describes admin work on a phone.
- Every new API endpoint must update `DEFAULT_ABILITIES`; forgetting it produces a 403 in
  tests rather than a silent over-grant — the failure is loud.

**Neutral**

- The ability strings are ours, not the contract's; renaming them later is a breaking API
  change and needs the usual deprecation window (`docs/api/deprecations.md`).
- A user who is both admin and store owner is refused entirely, not "issued a store-only
  token". One account, one answer; splitting abilities per active role is a later decision.

## Alternatives considered

| Alternative | Why it lost |
|---|---|
| Issue a token only after a verified TOTP, then mark it 2FA-verified | Two sources of second-factor truth (session flag and token claim), a new challenge endpoint, and a revocation problem when the admin resets their authenticator |
| Keep `['*']` but check the role on every API route | The token still carries authority it should not have; one missing check is a full bypass |
| Issue a token with the admin role's permissions minus admin.* | Subtle: the user's *set* of roles is what the request is authorised against, so the token would still authenticate an admin session-less |
| Reject at the route with a middleware | The controller must verify the credential first, otherwise the 403 enumerates admin mobiles; the check belongs after authentication, in one place |

## References

- Contract page 5 / پیوست ۱ بند ۷ (2FA for the admin role), page 9 / پیوست ۶ بند ۸ (forced
  password change at first login), page 10 / پیوست ۹ بند ۳ (access control, API-key
  protection).
- `app/Modules/Identity/Http/Controllers/Api/AuthTokenController.php`,
  `app/Modules/Identity/routes/api.php`, `tests/Feature/Api/TokenTest.php`.
- `../api/error-model.md` §4.2 (`admin_token_forbidden`, `password_change_required`).
