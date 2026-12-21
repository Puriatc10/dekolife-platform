package com.dekolife.app;

import android.content.pm.ApplicationInfo;
import android.graphics.Color;
import android.os.Bundle;
import android.view.View;
import android.webkit.WebView;
import androidx.activity.EdgeToEdge;
import androidx.activity.OnBackPressedCallback;
import androidx.appcompat.app.AppCompatDelegate;
import androidx.core.graphics.Insets;
import androidx.core.view.ViewCompat;
import androidx.core.view.WindowCompat;
import androidx.core.view.WindowInsetsCompat;
import androidx.core.view.WindowInsetsControllerCompat;
import com.getcapacitor.Bridge;
import com.getcapacitor.BridgeActivity;
import com.getcapacitor.BridgeWebViewClient;
import org.json.JSONObject;

/**
 * Thin native shell around the existing Laravel PWA (contract appendix 8).
 *
 * The web app is loaded from APP_URL (baked into capacitor.config.json by `cap sync`);
 * no screen is reimplemented here. This class adds the native behaviours the WebView does
 * not provide on its own: brand status/navigation bar with safe-area padding, RTL layout,
 * debug-only WebView inspection, back = web history / exit on home, and the APP_URL needed
 * by the bundled offline page to retry.
 */
public class MainActivity extends BridgeActivity {

    private static final String BRAND_COLOR = "#2563eb";
    private static final String OFFLINE_PAGE = "offline.html";

    @Override
    protected void onCreate(Bundle savedInstanceState) {
        // The PWA is light-only; keep the native chrome consistent with it.
        AppCompatDelegate.setDefaultNightMode(AppCompatDelegate.MODE_NIGHT_NO);
        super.onCreate(savedInstanceState);

        EdgeToEdge.enable(this);
        configureWindowChrome();

        WebView webView = getBridge().getWebView();
        // WebView debugging is a debug-build-only feature; release builds must not expose it.
        WebView.setWebContentsDebuggingEnabled(isDebuggable());

        getBridge().setWebViewClient(new ShellWebViewClient(getBridge()));

        // Back navigates the PWA history; on the first page (or the offline page) it exits.
        getOnBackPressedDispatcher().addCallback(this, new OnBackPressedCallback(true) {
            @Override
            public void handleOnBackPressed() {
                WebView current = getBridge() != null ? getBridge().getWebView() : null;
                if (current == null) {
                    finish();
                    return;
                }
                String url = current.getUrl();
                if (url != null && url.contains(OFFLINE_PAGE)) {
                    finish();
                } else if (current.canGoBack()) {
                    current.goBack();
                } else {
                    finish();
                }
            }
        });
    }

    private boolean isDebuggable() {
        return (getApplicationInfo().flags & ApplicationInfo.FLAG_DEBUGGABLE) != 0;
    }

    private void configureWindowChrome() {
        int brand = Color.parseColor(BRAND_COLOR);
        // Pre-Android 15 colouring; Android 15+ draws edge-to-edge, so the content root is
        // painted brand and padded by the system-bar insets below.
        getWindow().setStatusBarColor(brand);
        getWindow().setNavigationBarColor(brand);
        getWindow().getDecorView().setLayoutDirection(View.LAYOUT_DIRECTION_RTL);

        WindowInsetsControllerCompat controller =
            WindowCompat.getInsetsController(getWindow(), getWindow().getDecorView());
        controller.setAppearanceLightStatusBars(false);
        controller.setAppearanceLightNavigationBars(false);

        View root = findViewById(android.R.id.content);
        root.setBackgroundColor(brand);
        ViewCompat.setOnApplyWindowInsetsListener(root, (view, windowInsets) -> {
            Insets bars = windowInsets.getInsets(WindowInsetsCompat.Type.systemBars());
            Insets ime = windowInsets.getInsets(WindowInsetsCompat.Type.ime());
            view.setPadding(bars.left, bars.top, bars.right, Math.max(bars.bottom, ime.bottom));
            return windowInsets;
        });
    }

    /**
     * Capacitor already redirects a failed main-frame load to server.errorPath; this subclass
     * only hands the bundled offline page the configured APP_URL so its retry button works.
     */
    private static class ShellWebViewClient extends BridgeWebViewClient {

        private final Bridge bridge;

        ShellWebViewClient(Bridge bridge) {
            super(bridge);
            this.bridge = bridge;
        }

        @Override
        public void onPageFinished(WebView view, String url) {
            super.onPageFinished(view, url);
            if (url != null && url.contains(OFFLINE_PAGE)) {
                view.evaluateJavascript(
                    "window.__DEKOLIFE_APP_URL__ = " + JSONObject.quote(bridge.getAppUrl()) + ";",
                    null
                );
            }
        }
    }
}
