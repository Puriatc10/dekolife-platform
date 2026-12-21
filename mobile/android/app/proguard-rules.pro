# Project-specific ProGuard rules. Plugin classes are loaded by name from
# assets/capacitor.plugins.json, and Capacitor's own consumer rules keep the plugin
# annotations/methods; this file keeps the shell's manifest-declared entry points.

-keep class com.dekolife.app.MainActivity { *; }
-keep class com.dekolife.app.** { *; }

# ML Kit barcode scanning uses reflection internally.
-keep class com.google.mlkit.** { *; }
-keep class com.google.android.gms.internal.mlkit_vision_barcode.** { *; }
