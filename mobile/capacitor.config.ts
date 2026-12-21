import type { CapacitorConfig } from '@capacitor/cli';

// The shell loads the existing Laravel PWA; nothing is rewritten or bundled from the web app.
// APP_URL is baked into android/app/src/main/assets/capacitor.config.json by `cap sync`.
const appId = process.env.APP_ID?.trim() || 'com.dekolife.app';
const rawUrl = process.env.APP_URL?.trim() || 'https://example.com';
const appUrl = rawUrl.replace(/\/+$/, '');

if (!/^https?:\/\/[^/\s]+/i.test(appUrl)) {
  throw new Error(`APP_URL must be an absolute http(s) URL, got: ${rawUrl}`);
}

// Release builds must never point at cleartext HTTP; the workflow checks this too.
if (process.env.RELEASE_BUILD === 'true' && !/^https:\/\//i.test(appUrl)) {
  throw new Error(`Release builds require an https APP_URL, got: ${rawUrl}`);
}

const config: CapacitorConfig = {
  appId,
  appName: 'دکولایف',
  webDir: 'www',
  server: {
    url: appUrl,
    androidScheme: 'https',
    // Cleartext is enabled only by android/app/src/debug/AndroidManifest.xml.
    cleartext: false,
    // Shown by BridgeWebViewClient when the remote page cannot be reached.
    errorPath: 'offline.html',
    // Empty on purpose: only the APP_URL host loads inside the WebView, every other
    // origin is handed to the system browser by Capacitor's launchIntent().
    allowNavigation: [],
  },
  android: {
    allowMixedContent: false,
    backgroundColor: '#f7f7f8',
  },
  plugins: {
    // Splash is drawn by the Android launch theme; no JS call is needed.
    SplashScreen: {
      launchShowDuration: 0,
      launchAutoHide: true,
    },
    // MainActivity handles the hardware back button (web history, exit on home).
    App: {
      disableBackButtonHandler: true,
    },
  },
};

export default config;
