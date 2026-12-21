# Android shell (Capacitor)

`mobile/` wraps the existing Laravel PWA in a Capacitor 9 Android shell (contract appendix 8).
No screen is rewritten: the app loads `APP_URL` inside the WebView, and the shell only adds
native behaviour (splash, adaptive icon, RTL, status bar colour, safe-area insets, back button,
external links in the browser, file/camera upload, Persian offline screen, minimal permissions).

## Get the debug APK on a phone (no Android SDK needed)

1. Open the pull request on GitHub (mobile **Checks** → **Android** run, or Actions → Android).
2. Scroll to **Artifacts** → download `android-debug-apk` (kept **7 days**). It contains
   `app-debug.apk`.
3. On the phone: download the artifact ZIP, extract `app-debug.apk`, open it and allow
   "Install unknown apps" for the browser/files app when Android asks.
4. Debug builds load the `ANDROID_APP_URL` repository variable, or `https://example.com` when
   it is not set. Debug builds may use `http://`; **release builds require `https://`** and
   fail otherwise.

## Release signing (owner only)

Create the keystore **once** on a trusted machine — never inside the repository:

```bash
keytool -genkeypair -v -keystore dekolife-release.jks -alias dekolife \
  -keyalg RSA -keysize 2048 -validity 10000
```

**BACKUP WARNING:** the keystore and its passwords are the app's identity. Losing them means
you cannot publish an update to the same Play listing and users must reinstall. Keep at least
two offline backups (encrypted drive + password manager), never commit them, never paste them
in chat or logs. `.gitignore` already blocks `*.jks`, `*.keystore` and `google-services.json`.

## Secrets the repository OWNER must add

Only **Puriatc10** (owner) can do this: GitHub → repository → **Settings → Secrets and
variables → Actions**. Collaborators cannot add repository secrets or variables.

| Secret (Secrets tab) | Value |
| --- | --- |
| `ANDROID_KEYSTORE_BASE64` | `base64 -w0 dekolife-release.jks` (macOS: `base64 -i dekolife-release.jks`) |
| `ANDROID_KEYSTORE_PASSWORD` | keystore password |
| `ANDROID_KEY_ALIAS` | e.g. `dekolife` |
| `ANDROID_KEY_PASSWORD` | key password |
| `GOOGLE_SERVICES_JSON_BASE64` *(optional)* | `base64 -w0 google-services.json` |

| Variable (Variables tab) | Value |
| --- | --- |
| `ANDROID_APP_URL` | production PWA URL, e.g. `https://dekolife.example` (**https**) |
| `ANDROID_APP_ID` *(optional)* | override `com.dekolife.app` |

Build a release: **Actions → Android → Run workflow** (`app_url` optional, defaults to
`ANDROID_APP_URL`; `version_name`, `version_code`). The workflow fails with a clear message if
a required secret is missing and never prints secret values. Outputs: `android-release`
artifact with `app-release.aab` + `app-release.apk`, kept **1 day**.

## Push (FCM)

Push is behind a feature flag and **OFF** until a Firebase config exists: without
`mobile/android/app/google-services.json` the google-services plugin is not applied and no
push token can be obtained. To enable: create the Firebase Android app for `com.dekolife.app`,
download `google-services.json`, add the `GOOGLE_SERVICES_JSON_BASE64` secret and run the
release workflow.

## Publishing

- **Google Play:** upload the signed AAB from the release artifact (Play App Signing).
- **Cafe Bazaar / Myket:** upload the signed APK (same keystore for every update).
- **Direct APK:** distribute the signed APK; users allow "Install unknown apps".

## What the shell does NOT do

No native screens or rewritten UI (native screens = Phase 2), no offline business data or
prices (only the bundled Persian offline page), no iOS build, and no server-side push sending.
