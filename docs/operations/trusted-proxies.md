# Trusted Proxies — Client Addresses Behind nginx, a Load Balancer or a CDN

| | |
|---|---|
| **Purpose** | Explain why `TRUSTED_PROXIES` exists, what it must be set to in each environment, and how to verify it — because the wrong value either breaks per-IP throttling (too narrow) or lets anyone spoof their address (too wide). |
| **Audience** | Whoever deploys this application: the operator, the platform agent, the client's technical team after handover. |
| **Status** | Baseline v1 — Phase 1 (identity/API throttling and the audit trail depend on it). |
| **Source** | `پیوست ۹` بند ۳ (brute-force and spam protection), `پیوست ۱` بند ۱۰ (audit trail records the acting IP). |

---

## 1. What it controls

Every request arrives with a socket peer address (`REMOTE_ADDR`). In front of this application
there is always at least one proxy — nginx in `compose.yaml`, the client's load balancer or a
CDN in production — so `REMOTE_ADDR` is the **proxy's** address, and the real client address is
only in `X-Forwarded-For`.

Trusting that header from *anyone* is a vulnerability: a caller can set
`X-Forwarded-For: 1.2.3.4` and walk around every per-IP limit (login, 2FA, OTP request). So the
application trusts the header **only** from the addresses listed in `TRUSTED_PROXIES`.

| Setting | Meaning |
|---|---|
| `TRUSTED_PROXIES=` (empty) | Trust no proxy; `REMOTE_ADDR` is the client. Safe default. |
| `TRUSTED_PROXIES=10.0.0.5,10.0.0.6` | Trust those exact peers (nginx replicas, LB nodes). |
| `TRUSTED_PROXIES=10.0.0.0/24` | Trust that subnet (CIDR is supported). |
| `TRUSTED_PROXIES=*` | Trust every peer. Only inside a private network where nothing can reach the app except the proxy. |

## 2. Where it is wired

| Piece | File | Why there |
|---|---|---|
| Parsing / default | `config/trustedproxy.php` | Reads `TRUSTED_PROXIES` once, at config load, so `config:cache` freezes a consistent value |
| Middleware | `app/Http/Middleware/TrustConfiguredProxies.php` | Applies the value per request |
| Registration | `bootstrap/app.php` (`$middleware->replace(...)`) | Replaces Laravel's `TrustProxies` in the global stack |

`bootstrap/app.php` deliberately does **not** call `trustProxies(at: env(...))`: that callback
runs while the HTTP kernel is resolved, before the environment and configuration are loaded, so
`env()`/`config()` there are null and the setting would silently trust nobody. The config file
is the env-driven source of truth; the middleware reads it at request time.

## 3. Per environment

| Environment | Value | Why |
|---|---|---|
| Local (`compose.yaml`) | `*` (set in the `app` service) | nginx is the only other container on the private bridge network; the app port is not published |
| CI | unset | Tests drive the kernel directly; no proxy in the request path |
| Staging / production | the proxy's IP(s) or CIDR, e.g. `10.20.0.10` | Never `*` on a host reachable from the internet |

Find the proxy's address from inside the app container:

```bash
docker compose exec app sh -c 'ip route | awk "/default/ {print \$3}"'   # gateway = proxy
# or, from the proxy itself:
docker compose exec nginx sh -c 'hostname -i'
```

## 4. Verification

The value is only proven by a request that carries a header:

```bash
# 1. Trigger an audited event through the proxy, then read the address the app recorded.
docker compose exec mysql mysql -udekolife -p dekolife -e \
  'select event, ip from adm_audit_logs order by id desc limit 5;'
```

With the proxy listed, the recorded `ip` is the client address from `X-Forwarded-For`. With
`TRUSTED_PROXIES` empty, the same request records the proxy's address — that is the proof the
header is being ignored rather than trusted. To see the header itself, hit `/health` with
`curl -H 'X-Forwarded-For: 203.0.113.9'` and compare the audit row for the following login.

An automated check lives in `tests/Feature/Http/TrustedProxiesTest.php`.

## 5. Failure modes

| Symptom | Cause | Fix |
|---|---|---|
| Every request looks like it comes from one IP; throttles trip for all users at once | `TRUSTED_PROXIES` empty or missing the proxy | Add the proxy address and redeploy |
| A caller can bypass per-IP limits by rotating `X-Forwarded-For` | `TRUSTED_PROXIES=*` on a public host | Restrict to the proxy CIDR |
| Change had no effect | config cache from before the change | `php artisan config:cache` (the deploy runbook does this) |
| Real IP correct, but scheme/port wrong (`http://` instead of `https://`) | Proxy does not forward `X-Forwarded-Proto`/`-Port` | Fix the proxy; the middleware trusts those headers by default |

## 6. Related

- `docs/operations/runbooks.md` — deploy procedure (config cache step).
- `docs/architecture/security-architecture.md` — where address-based throttling fits.
- `tests/Feature/Http/TrustedProxiesTest.php` — the behavioural contract of this setting.
