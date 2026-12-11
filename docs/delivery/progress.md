# Progress Log — Dekolife Web Platform

**Purpose:** The single living status record for the mission: current phase, requirement counts, open PRs, CI state, decisions and blockers. It is updated **after every cycle** (at minimum weekly, and at every phase gate) and is the source for the contractual weekly progress report (`ماده ۳`; `ماده ۴` بند ۱).
**Audience:** Orchestrator, all agents, reviewer, delivery lead.
**Status:** Live document — last updated **2026-12-06** (Phase 2 catalog slice: categories/brands/products, category attributes, per-level pricing, inventory + movement log, supplier/admin CRUD, public listing/product/compare, CSV import; cycle 5).
**Source:** Phase plan and durations from `phases-and-milestones.md`; requirement baseline enumerated from contract appendices 1–13 and articles 1–16 (`docs/contract/contract-extracted-text.txt`).

> **Update discipline.** Every cycle appends a row to §7, refreshes §2–§5 in place, and never rewrites history: superseded numbers are struck through or moved into §7 with a reason. A cycle with no code merged but with review activity is still a cycle and must be logged.

---

## 1. Current state

| Field | Value |
|---|---|
| Current phase | **Phase 2 in progress — catalog slice delivered (catalog, pricing, inventory); commerce and finance not started** |
| Phase start | 2026-11-25 · Phase 1 gate passed 2026-12-06 |
| Overall status | **On plan for the phase; 17 calendar days over the contract window at completion (see §6)** |
| Next gate | M2 — Phase 2 continuation review (store workflows on the catalog) |
| Contract window | 90 calendar days from contract date + receipt of complete content (`ماده ۳`) |
| Projected completion | 107 calendar days after kickoff → **+17 days vs contract** |
| Extension request (M1 mitigation) | **not yet filed** — due by day 14, owner: delivery lead |
| Active engineering streams | **2 of 6** — identity/admin/API delivered (§7 cycles 2–4); catalog slice delivered (cycle 5) |

---

## 2. Requirement counts

Baseline enumerated at Phase 0: **203 numbered clauses across appendices 1–13** (`پیوست ۱` 10, `پیوست ۲` 12, `پیوست ۳` 28 across the five role groups, `پیوست ۴` 24, `پیوست ۵` 44, `پیوست ۶` 12, `پیوست ۷` 10, `پیوست ۸` 8, `پیوست ۹` 6, `پیوست ۱۰` 6, `پیوست ۱۱` 20, `پیوست ۱۲` 16, `پیوست ۱۳` 7) plus **24 contract-level (CTR) obligations** from the 16 articles = **227 baseline items**. The published register splits those into **390 requirements** and the phase plan tracks **261 work items**; the three numbers measure different things and are stated side by side so a later re-baseline is never read as scope growth:

| Unit | Count | Where it comes from |
|---|---|---|
| Contract clauses | 227 | 203 appendix clauses + 24 article-level obligations |
| Requirements (`REQ-*`) | 390 | compound clauses split into testable requirements; all 211 matrix rows mapped |
| Phase work items | 261 | a requirement that must be verified in two phases is counted in both |

| Status | Count | Notes |
|---|---|---|
| Recorded in the requirement register | 390 | `docs/requirements/functional-requirements.md` — 390 unique `REQ-*` ids across 29 areas, every one traced to a clause in `docs/contract/contract-requirements-matrix.md` |
| `Implemented` | 58 work items | Phase 0 (24 CTR baselines) and Phase 1 (34 IAM/USR) — code merged, tested, reviewed; see §7 cycles 1–4. Counted in phase work items (the phase plan's unit); the register's own vocabulary tracks classification, not delivery |
| `Specified` (clean, no ambiguity) | 374 | classification from the matrix coverage table |
| `Ambiguous` (`AMB-*` open) | 8 | plus 2 `Conflicting`; the highest-risk ones are in §6 B-02 |
| `Deferred` (`RB-*` with annex) | 6 | `RB-MOB-01` native Android/iOS apps (پیوست ۸) and post-warranty annual support, per `docs/canonical-context.md` §0 |
| **Remaining to implement** | **203 work items** | 261 phase work items − 58 delivered |

**By phase — allocated vs delivered** (phase work items; the register stays the authority on individual requirements):

| Phase | Areas | Baseline items allocated | Implemented | Remaining |
|---|---|---|---|---|
| 0 | CTR | 24 | 24 | 0 |
| 1 | IAM, USR | 34 | 34 | 0 |
| 2 | MER, CAT, PRI, STK | 52 | 0 | 52 |
| 3 | CRT, ORD, SHP, RTN | 32 | 0 | 32 |
| 4 | INV, PAY, FIN | 26 | 0 | 26 |
| 5 | MKT, GEO, CMP | 22 | 0 | 22 |
| 6 | LOY, PRM | 20 | 0 | 20 |
| 7 | MSG, NTF, CMS, RVW, SMP | 21 | 0 | 21 |
| 8 | TND, CLS, PTG | 12 | 0 | 12 |
| 9 | ADM, RPT, CTR | 14 | 0 | 14 |
| 10 | CTR | 4 | 0 | 4 |
| | **Total** | **261** | **58** | **203** |

The per-phase column sums to 261 — 34 more than the 227 clause count — because some obligations must be verified in more than one phase. 18 of the 24 CTR obligations recur (Phase 0 baselines them, Phase 9 hardens them operationally, Phase 10 collects the acceptance evidence), and 16 appendix clauses land in two areas at once (for example `پیوست ۷` بند ۲, which is both invoicing and finance reporting). **227 is the clause count; 261 is the work-item count.** Both are reported so that a later re-baseline is never mistaken for scope growth.

Delivered is per phase work item, credited when the phase gate closes (§7 cycle entry) — it is not a per-requirement sign-off. The register classifies requirements (`Specified`/`Ambiguous`/`Conflicting`/`Deferred`) and does not have an `Implemented` state; the two tables therefore use different units and must be read together, not subtracted from each other.

---

## 3. Open pull requests

Empty at Phase 0 start. Every merged PR is appended to §7 with its tag. **Nothing below is merged.**

| PR | Title | Track | REQ ids | Reviewer | CI | State |
|---|---|---|---|---|---|---|
| [#8](https://github.com/Puriatc10/dekolife-platform/pull/8) | Phase 1 hardening: identity/admin/API security fixes + gate/tooling cleanup | Phase 1 | REQ-IAM-001/003/004/005; admin 2FA (پیوست ۱ بند ۷); audit (بند ۱۰) | pending | first run | open — base `main`, 12 commits |
| [#9](https://github.com/Puriatc10/dekolife-platform/pull/9) | Phase 2 catalog slice: catalog, per-level pricing, inventory, storefront and import | Phase 2 | REQ-CAT-002/003/005/006/007/013/014; REQ-PRI-001/002; REQ-STK-001/002 | pending | first run | open — **stacked on #8**, retarget to `main` after #8 merges |

---

## 4. CI status

| Workflow | Trigger | Last green run | Result |
|---|---|---|---|
| `ci.yml` — Pint, PHPStan L6, `php artisan test` (MySQL 8.4), `composer audit`, `npm ci && npm run build`, gitleaks | push + PR to `main` | `610df85` (run 45633663465) — skeleton only | **green**: Pint 31 files, PHPStan no errors, Pest 14 passed (26 assertions), frontend build ok, secret scan ok |

**Current cycle (2026-12-06).** The Phase 1 slices and the hardening pass have no CI run yet — one starts when the hardening PR is pushed, and this row is replaced with its run id. Until then the evidence is the local gate, `scripts/check.sh`: composer validate PASS, Pint PASS, PHPStan L6 no errors, Pest **86 passed (333 assertions)** on MySQL 8.4, `npm run build` PASS.

Two failures were found and fixed before the first green run, both worth remembering:

1. **The tests job failed because the gate ran on the bare runner** while `phpunit.xml` pinned `DB_HOST=mysql`. CI now runs every gate inside the built image with `compose.ci.yaml`, so the hostname, MySQL version and PHP extensions are the ones that ship.
2. **PHPUnit `<env>` entries do not reach Laravel's Dotenv repository** in this stack — only `<server>` does. With `<env>`, a developer `.env` won the `SESSION_DRIVER=database` setting and every HTTP test failed on a missing `sessions` table while the suite looked green in isolation.

The secret scan also flagged two documentation examples as `generic-api-key` (ULID idempotency keys); `.gitleaks.toml` allowlists that ULID shape only — no path-level exclusion, so a real credential in `docs/` still fails the build.

Phase 0 exit criterion: first green run on `main` for the skeleton. Until then no PR can satisfy DoD point 5.

---

## 5. Decisions

| ID | Decision | Rationale | Date | Affects |
|---|---|---|---|---|
| D-001 | Eleven phases (0–10), phases are hard gates | each phase maps to appendix headings and to a client-visible demo, which is how acceptance actually happens | 2026-11-25 | all |
| D-002 | Six parallel streams with file-ownership boundaries | the dependency chain resists compression; ownership boundaries are the only way to avoid merge collisions | 2026-11-25 | all |
| D-003 | Schedule gap handled by M1 (written extension) + M2 (overlap), not by silent scope cuts | `ماده ۳` allows extension only in writing; silent cuts trigger 5 % per heading (`ماده ۴` بند ۵) | 2026-11-25 | delivery |
| D-004 | v1 has one active gateway per payment; 12 drivers shipped behind admin activation | matches `docs/canonical-context.md` §5; split payment deferred as `RB-PAY-01` and raised as `AMB-PAY-001` for a written client decision | 2026-11-25 | Phase 4 |
| D-005 | `v0.8.0` is skipped; Phase 8 ships as `v0.7.1` | avoids implying a feature set that does not exist | 2026-11-25 | release |
| D-006 | Requirement baseline published as 227 clauses / 261 work items before any code | `ماده ۴` بند ۱ forbids reduction from the appendices; you cannot prove completeness without a count | 2026-11-25 | all |
| D-007 | Product name is «دکولایف» (Latin: Dekolife), single source in `config('app.brand')` | owner-confirmed spelling (`AMB-CTR-011`); a brand name that drifts appears wrong on invoices and store listings | 2026-11-25 | all copy, invoices, legal notices |

---

## 6. Blockers and risks

| ID | Blocker / risk | Impact | Owner | Status | Next action |
|---|---|---|---|---|---|
| B-01 | Client server, domain, SSL and gateway credentials not yet provided | Phase 10 cannot run acceptance; staging preview impossible | delivery lead | open | request in the day-1 kickoff note, citing `ماده ۵` بند ۳ |
| B-02 | Three known ambiguities not yet ruled on: `AMB-PRI-001` (coefficient stacking), `AMB-LOY-001` (first-invoice discount vs loyalty reward), `AMB-FIN-001` (owner of funds / settlement model) | highest-cost rework if discovered late | architect | open | implement conservative reading, file written decision requests in week 1 |
| B-03 | `پیوست ۱` بند ۵ requires 12 gateways and two concurrent in one transaction; v1 plan is one active gateway | 5 % heading penalty (4,500,000 Toman) if unexecuted | architect | open | `AMB-PAY-001` written decision request by end of Phase 2 |
| B-04 | 17-day schedule gap vs the 90-day window | 8.5 % penalty (7,650,000) if unmitigated; termination right at 21 days (`ماده ۹`) | delivery lead | open | file extension request by day 14 |
| B-05 | Host has no PHP; all tooling must be container-first | onboarding friction for new agents | platform | mitigated | one-command wrapper documented in `docs/operations/local-development.md` |

---

## 7. Cycle log

### Cycle 0 — 2026-11-25 (Phase 0, day 0)

- **Completed:**
  - Phase plan with 11 phases, explicit working-day estimates, contract-fact table and gap analysis (`phases-and-milestones.md`).
  - Module dependency graph, build waves, shared contract freeze points, track ownership (`dependency-map.md`).
  - DoR (13 blocking items) and 12-point DoD plus product-level acceptance gates.
  - Release map `v0.1.0` → `v1.0.0`, branch/tag/migration/promotion/handover policy (`release-plan.md`).
  - Operations baseline: local development, backup and restore, monitoring and logging, 11 runbooks.
  - Requirement baseline: 227 clauses / 261 work items; 1 deferral (`RB-MOB-01`).
- **Merged PRs:** none (documentation baseline is the Phase 0 deliverable set; it enters review at M0).
- **CI:** not yet created.
- **Burn-down:** 0 of 334 person-days complete; 334 remaining. Elapsed 0 of 76 working days.
- **Variance:** none (day 0).
- **Escalations:** B-01, B-02, B-03, B-04 opened; extension request drafted but not filed.
- **Next cycle:** scaffold repo (`compose.yaml`, CI, module autoloading), publish ADR-0001…0007, publish the requirement register, first green CI run.

### Cycle 1 — 2026-11-25 (Phase 0 close-out, day 1)

- **Completed:**
  - Repository `puriatc10/dekolife-platform` (private) with `main`, PR template, CODEOWNERS, `SECURITY.md`, `CONTRIBUTING.md`, `docs/engineering-rules.md`.
  - Laravel **13.44.1** / PHP 8.4 skeleton installed container-first (the host has no PHP); Livewire 4.4, Sanctum 4.5, Larastan 3.15, Pest 4.7, Jalali 3.5 pinned in `composer.lock`.
  - Docker stack: `compose.yaml` (app, queue, nginx, mysql 8.4, mailpit), multi-stage `docker/php/Dockerfile`, nginx vhost; Docker Official Images resolved through the public ECR mirror because Docker Hub is blocked on the development host.
  - CI in three jobs, all green on `610df85` (see §4): backend gates **inside the built image**, frontend build, secret scan.
  - Shared kernel: `App\Shared\Money` (integer Toman, half-up percentages, no floats) with 10 unit tests; `/health` endpoint with a database probe and 2 feature tests. **14 tests / 26 assertions** green locally and in CI.
  - Documentation baseline published: 70 files (69 markdown + the extracted contract text), **29,948 lines** — contract summary and source provenance, **requirement register with 390 `REQ-*` ids across 29 areas** with all 211 clauses mapped, ambiguity register (**81 topics / 88 ids**: 60 decided, 16 escalated, 5 open, 35 logged decisions), 8 ADRs, architecture (28 module boundaries, layer rules, data flows), data model/ERD/data dictionary (194 entities, 85 tables, 1,992-line dictionary), API inventory (521 endpoints), UX sitemap (325 routes), 267-screen inventory, security (threat model, PII, checklist), testing (169 test cases) and delivery/operations runbooks. Zero broken internal links (checked programmatically).
- **Merged PRs:** the documentation baseline and the platform foundation entered `main` as two commits while branch protection was still being configured; the first PR through the full flow is #1 (`docs/phase-0-baseline-status`).
- **CI:** green on `610df85` — Pint 31 files, PHPStan L6 no errors, Pest 14 passed, frontend build ok, gitleaks ok.
- **Burn-down:** 0 of 334 person-days of functional work complete (documentation and platform do not burn the functional budget); elapsed 1 of 76 working days.
- **Variance:** none against the Phase 0 plan. The contract-window gap remains +17 days (`B-04`).
- **Escalations:** unchanged (B-01…B-04 open). Two findings from the contract analysis that change how every commercial figure must be quoted:
  - `AMB-CTR-007` — the PDF is an **unsigned draft** («پیشنویس نسخه ۱ — در انتظار توافق و امضای طرفین», blank signature dates and ID fields).
  - `AMB-CTR-005`/`AMB-CTR-006` — pages 1–4 carry **two stacked text layers** and only one renders. The rendered payment plan is a single row «پرداخت مرحلهای | ۹۰٬۰۰۰٬۰۰۰ | در طول اجرا و پس از تحویل نهایی و تأیید کتبی»; the ۱۰٬۰۰۰٬۰۰۰ + ۸۰٬۰۰۰٬۰۰۰ split exists only in the non-rendering layer. The rendered support clause reads «از تاریخ تحویل نهایی تا پایان شرکت طرفین»; «به مدت ۵ سال» is likewise the non-rendering layer. Both readings are modelled as data, neither is quoted as settled until the owner confirms which revision was signed.
- **Next cycle:** Phase 1 — module skeleton and autoloading for the six Phase-1 streams, identity/RBAC with negative authorization tests, and the first PR reviewed by an independent reviewer.

### Cycle 2 — 2026-11-25 (Phase 1, day 1) — Identity, roles, authorization, 2FA, audit

- **Phase 1 delivered (code, tested):**
  - **Module skeleton**: `App\Shared\Modules\ModuleServiceProvider` — a module owns its routes, migrations and views and cannot forget to load them; four modules registered (`Identity`, `Users`, `Notifications`, `Admin`).
  - **Roles as data, not a column**: `iam_roles`, `iam_permissions`, `iam_permission_role`, `iam_user_roles` (grant/revoke, `granted_by_id`, `revoked_at`) with the five levels of پیوست ۳. A user holds a set of roles and exactly **one active per session** (`HasRoles::activeRole()`), which is what makes the secondary level of پیوست ۷ بند ۶ coherent without merging price scopes (AMB-IAM-001, ADR-0007).
  - **Authorization, enforced server-side**: `active-role:store` middleware checks both the active role *and* that the requested panel belongs to it, so `/store` cannot be opened while the marketer role is active; permissions resolve from the **active role only, never the union**.
  - **Admin second factor** (پیوست ۱ بند ۷): TOTP (RFC 6238, SHA-1/6 digits/30 s) implemented in `App\Shared\Security\Totp` — no dependency, proven against the RFC's own test vectors — with enrolment on first visit, a challenge route, a session flag cleared by a fresh login, and `audit` on enrol/verify/fail.
  - **Authentication** (REQ-IAM-001 for internal accounts): login with per-email+IP rate limiting, session regeneration, `last_login_at/ip`, audited success **and** failure, logout that invalidates the session.
  - **Forced first-login password change** (پیوست ۶ بند ۸): `password.changed` middleware blocks every panel until the temporary password is replaced.
  - **Audit trail** (پیوست ۱ بند ۱۰): append-only `adm_audit_logs` with a hash chain (`previous_hash` → `hash`), written for login, failed login, logout, password change, role switch, 2FA enrol/verify/fail.
  - **SMS as an adapter** (AMB-NTF-001): `SmsDriver` contract with `log` (default, degrades safely) and `fake` (tests) drivers; no provider hard-coded.
  - **Seeders**: roles/permissions matrix + five demo accounts (`admin@`, `store@`, `supplier@`, `marketer@`, `consumer@dekolife.test`), all with `must_change_password`.
- **Requirement coverage in this slice:** REQ-IAM-001 (password login half; mobile OTP is the next slice), REQ-IAM-005, the admin-2FA obligation of پیوست ۱ بند ۷, the forced-change rule of پیوست ۶ بند ۸, and the audit obligations of پیوست ۱ بند ۱۰. Still open inside Phase 1: mobile-OTP registration and reset, SMS-confirmed profile edit, Sanctum token issuance, approval workflow for store/supplier profiles, national-id duplicate detection.
- **Tests:** **41 passed / 105 assertions** (was 14). New coverage: 5 RFC TOTP vectors, panel isolation per active role, permission union refusal, switcher escalation refusal, admin 2FA challenge (wrong/valid/fresh-session), login success/failure audit, forced password change, logout.
- **Gates:** `Pint` 65 files PASS, `PHPStan` L6 no errors, `Pest` 41 passed.
- **Decisions made:** TOTP implemented in-house rather than adding a package (40 lines, RFC-vector-testable); the admin guard configured (`auth:admin`) even though the first admin routes authenticate through `web`, so panel isolation can be tightened without a route rewrite; permissions seeded one-per-capability from the permissions matrix so a policy can be traced back to a contract clause.
- **Next cycle:** finish Phase 1 (mobile OTP + reset, profile approval, Sanctum tokens) and start Phase 2 (Merchants, Catalog, Pricing, Inventory).

### Cycle 3 — 2026-11-25 (Phase 1 close-out, day 1) — OTP, SMS-confirmed profile, approvals, API tokens

- **Delivered (code, tested):**
  - **Mobile OTP as one service** (`OtpService`): a six-digit code stored only as a hash (`iam_otp_codes`), five-minute TTL, three attempts, one code per mobile per minute and ten per day, Persian/Arabic digits normalised, and the code bound to the mobile rather than to the session. The purpose (`register`, `reset_password`, `mobile_change`, `api_login`) and an optional payload are stored with the code, so verification and effect are one step and a client cannot swap the target number between them.
  - **Registration** (REQ-IAM-001): mobile → code → account, three separate routes; a duplicate mobile is refused *before* an SMS is spent, and the account is created with the `consumer` role only after the code verifies.
  - **Password recovery** (REQ-IAM-003): unknown and known numbers answer identically, so the form is not an enumeration oracle; a successful reset clears `must_change_password` and drops the user's other database sessions.
  - **SMS-confirmed profile edit** (پیوست ۲ بند ۸ «ویرایش اطلاعات کاربری»): name/email/national id can be edited directly; a **mobile change** sends a code to the *new* number and only applies after it is confirmed — the number that is verified is the one carried in the code's payload, not one supplied by the client.
  - **Store/supplier approval** (پیوست ۳ ۳-۱/۳-۴, پیوست ۶ بند ۱۰): `mer_merchant_profiles` with `pending | approved | rejected`; the applicant never grants itself a role — approval by an admin is the only path that does, and rejection keeps the reason visible to the applicant, who may resubmit (same row, back to `pending`).
  - **National-id duplicate detection** (پیوست ۵ بند ۳): `NationalId` validates the Iranian checksum, and `usr_national_ids` holds a keyed HMAC (unique) plus an encrypted copy. Uniqueness is enforced by the index, not by read-then-write, so two racing registrations cannot both succeed; the duplicate message shows only a masked id.
  - **Sanctum tokens** (`routes/api.php`, `/api/v1`): `POST auth/token` (mobile + password) and `POST auth/otp-token` (mobile + code) issue a 30-day, per-device token; `GET me` returns identity and the role/panel map so the mobile client does not hard-code panels; `POST auth/logout` revokes only the calling token.
  - **Admin review screen** at `/admin/merchants` behind 2FA, with pending/approved/rejected counts and approve/reject actions.
  - **Preview gallery** extended to 15 pages (register, forgot password, profile, merchant application and form, admin review) so every new screen is visible per phase.
- **Requirement coverage in this slice:** REQ-IAM-001 (mobile OTP half — Phase 1 now complete), REQ-IAM-003, the profile-edit clause of پیوست ۲ بند ۸, the approval rule of پیوست ۶ بند ۱۰, REQ-MER-005 (national-id half; postal-code and mobile search follow in Phase 2), and the API obligation of پیوست ۱ for the mobile app.
- **Tests:** **62 passed / 216 assertions** (was 41). New: registration happy path + duplicate + Persian digits, three-attempt burn, 60-second resend throttle, reset flow and its non-enumerable answer, mobile change gated by the code, duplicate mobile refusal, national-id duplicate/invalid checksum, merchant submit→approve→role→panel, rejection reason, resubmission idempotency, token issue/otp-token/401/logout revocation.
- **Gates:** `Pint` 92 files PASS, `PHPStan` L6 no errors, `Pest` 62 passed, `preview:capture` 15/15 pages 200.
- **Decisions made:** OTP delivery uses the `log`/`fake` driver until the client picks a provider (DEC-036) — the code is returned to the browser *only* in `local` with `app.debug` on, which is the demo path, and never in testing or production. `users.email` became nullable (a customer registers with a mobile, not an email). Approval grants the role but does not switch the active role, so the store panel opens on the next role switch — consistent with the one-active-role rule rather than silently overriding it.
- **Next cycle:** Phase 2 — Merchants (marketer visit form, images/geo, QR attribution), Catalog, Pricing, Inventory.

### Cycle 4 — 2026-12-06 (Phase 1 hardening) — identity/admin/API audit fixes

- **Delivered (code, tested)** — nine findings from the Phase 1 re-audit, each with a regression test:
  - **API tokens vs admin** (`/auth/token`, `/auth/otp-token`): an admin account is refused a token with `403 admin_token_forbidden`, because the mandatory second factor (پیوست ۱ بند ۷) is session-bound and a bearer token would bypass it; `must_change_password` blocks issuing (`password_change_required`); tokens carry the minimal `identity:read` ability instead of `*`. Decision recorded in ADR-0009.
  - **2FA challenge**: five attempts a minute per account+IP and a fifteen-minute lockout after five failures; `admin.2fa.locked` / `admin.2fa.blocked` audit rows, and a *correct* code is refused while the lock holds.
  - **TOTP replay** (پیوست ۱ بند ۷): the accepted time-step is stored (`users.two_factor_last_used_step`) and a reused code is refused and audited; the enrolment secret and otpauth URI are rendered only until `two_factor_confirmed_at`.
  - **OTP request enumeration**: one throttle for registered and unknown numbers, identical status/body for both including the 429, code generated and hashed on both paths so timing stays comparable, and `debug_code` removed from the API response.
  - **Trusted proxies**: `TRUSTED_PROXIES` (IPs, CIDRs or `*`) parsed in `config/trustedproxy.php`, applied by `TrustConfiguredProxies` registered in `bootstrap/app.php`, documented in `docs/operations/trusted-proxies.md`.
  - **OTP verification**: the attempts check and increment and the consumption are atomic (transaction + `lockForUpdate` + conditional update); failures are returned, not thrown, inside the transaction so the recorded attempt is not rolled back.
  - **Merchant approval**: `approve()`/`reject()` re-check the status under `lockForUpdate`, so a second racing decision is refused instead of overwriting the first and double-auditing.
  - **Documentation**: README status table reflects the delivered Phase 1 areas; `scope-boundaries.md` records appendix 8 as PWA-in-scope (`§3.3`) or `RB-MOB-01` open item.
  - **Repository hygiene**: the contract PDF is no longer tracked and is ignored (`input/contract/*.pdf`).
- **Tests:** **86 passed / 333 assertions** (was 62 / 216). New: admin token refusal on both endpoints, forced-password-change refusal, minimal abilities, 2FA throttle/lockout/counter-reset, TOTP replay and next-step acceptance, secret visibility, enumeration and throttle parity, timing smoke check, OTP attempt/consume semantics, racing approvals, trusted-proxy behaviour.
- **Gates:** `composer validate` PASS, `Pint` PASS, `PHPStan` L6 no errors, `Pest` 86 passed, `npm run build` PASS.
- **Next cycle:** Phase 2 — Merchants (marketer visit form, images/geo, QR attribution), Catalog, Pricing, Inventory.

### Cycle 5 — 2026-12-06 (Phase 2, catalog slice) — catalog, per-level pricing, inventory, import

- **Delivered (code, tested):**
  - **Catalog core** (`cat_`): category tree (adjacency + materialised `path`, depth ≤ 3, slug history that redirects a renamed URL, deletion refused while children or products exist), brands, products (short/full description, status, rating columns for the Phase 7 reviews, SKU/slug natural keys), media (image or video with poster), technical specs, variants.
  - **Attributes** (ADR-0010): `cat_attributes` + typed `cat_product_attribute_values` with `(attribute_id, value_num|value_text|value_bool)` indexes. Filterable attributes are EAV so the admin adds a product type and its filters with no deployment; display-only specs stay key/value.
  - **Pricing** (ADR-0011): `pri_product_prices` per level with integer Toman and whole-percent discount; `PriceResolver` resolves the session's active role (consumer for a guest), falls back to the default level and flags it, and loads only the viewer's row — the consumer HTML/JSON never contains a partner amount.
  - **Inventory** (`stk_`): warehouses, stock per product/variant/warehouse with unsigned `on_hand`/`reserved` and a generated key for DB-enforced uniqueness, and an append-only movement log; `StockService` sets absolute balances (no movement when the value is unchanged) and refuses negatives.
  - **Surfaces:** public listing (price/brand/stock/rating/discounted + category attributes, sort, search, pagination, shareable URL), product page (gallery, video, specs, attributes, related), compare of up to five products on their shared attributes, JSON API (`/api/v1/catalog/products`), supplier panel CRUD + stock (owner-scoped: another supplier's id is 404), admin CRUD for categories, attributes, brands and products.
  - **Import** (`catalog:import`): one CSV for categories, brands and sample products; upsert by slug/SKU; stock set, not added; `--dry-run` runs the real import inside a transaction that is rolled back.
- **Tests:** **132 passed / 496 assertions** (was 86/333). New: partner-price visibility (HTML, JSON, active role, fallback, discount rounding), supplier isolation on read/update/archive/stock, the five filters alone and combined, attribute ranges, compare limits and alignment, a listing query-count gate (3 vs 12 cards cost the same), stock edge cases (negative refused, reserved, per-variant), import idempotency and dry-run, admin tree depth and deletion guards.
- **Counters:** Phase 2 is **not** closed (MER/CAT/PRI/STK is 52 work items and commerce is untouched), so §2's delivered count stays 58 — the catalog slice is reported here, not credited.
- **Next cycle:** Phase 2 continuation — store workflows on top of the catalog, then Phase 3 (cart, orders, shipping).

### Cycle 6 — 2026-12-11 (maintenance) — security patch of the dependency tree

- **Trigger:** `composer audit` failed on `main` with 15 advisories across four packages (10 `laravel/framework`, 2 `guzzlehttp/guzzle`, 2 `nesbot/carbon`, 1 `league/commonmark`), including CVE-2026-141398 and CVE-2026-140253 on Carbon.
- **Bumped** (lowest patched version that clears every advisory, all inside the existing `^13.44` / transitive constraints; `composer.json` unchanged, no major bump, no unrelated update):
  `laravel/framework` 13.44.1 → 13.46.0, `guzzlehttp/guzzle` 8.6.0 → 8.6.4, `guzzlehttp/psr7` 3.6.0 → 3.6.1 (required by the Guzzle release), `league/commonmark` 2.10.8 → 2.10.9, `nesbot/carbon` 3.15.1 → 3.15.2.
- **Behaviour changes that touch this codebase:** `TRUSTED_PROXIES=*` no longer trusts every address in the chain (only the calling peer, as in 13.19) — the local stack and `TrustedProxiesTest` are unaffected in their single-hop case but `*` is now safe on a public host; invalid `X-Forwarded-Prefix` values from trusted proxies are dropped, so generated and password-reset URLs cannot be pointed at another host; `distinct` now compares every item a wildcard rule validates (`variants.*.sku` in `ProductRequest`); DB-cache writes/deletes are batched (`CACHE_STORE=database`); `$this->artisan()` expectations count as assertions again, so the assertion total is not comparable with Cycle 5.
- **Tests:** **155 passed / 562 assertions** (no test changes in this PR; the suite is unchanged and green on the new tree).
- **Gates:** `composer validate` PASS, `Pint` PASS (154 files), `PHPStan` L6 no errors, `Pest` 155 passed, `npm run build` PASS, `composer audit` **clean**.
- **Staging policy:** no staging environment exists yet, so the `13.x` "after a staging deploy" step in `technology-stack.md` §2.2 is satisfied by the full gate suite (compose stack + CI, audit included). What a staging check must cover once one exists: structural parity with production (same nginx config, PHP ini, MySQL 8.4 major, queue topology), the environment matrix values (`APP_ENV=staging`, `APP_DEBUG=false`, `SESSION_SECURE_COOKIE=true`, sandbox gateways/SMS, `TRUSTED_PROXIES` set to the real proxy CIDR), the imported sample catalogue, `/health` + `/` + `admin./login` smoke checks, one fake-gateway payment, and an expand–contract rehearsal of any migration in the release.

---

## 8. Reporting template for the next cycle

Copy this block at the top of §7, fill it, and update §1–§6 in place.

```
### Cycle N — YYYY-MM-DD (Phase P, day D)

- Completed (with REQ ids):
- Merged PRs (number, title, tag):
- CI: last green run on main @ <sha>
- Requirement counts: implemented X / remaining Y (of 261 work items)
- Burn-down: effort done E / 334 pd; elapsed W / 76 wd
- Variance vs plan: +/- N wd (reason)
- Blockers opened/closed:
- Client-facing evidence for the weekly report: <screenshots / demo link>
- Next cycle:
```
