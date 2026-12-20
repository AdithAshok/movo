package com.wenzaholidays.movo;

import android.Manifest;
import android.app.Activity;
import android.content.Intent;
import android.content.pm.PackageManager;
import android.net.Uri;
import android.os.Build;
import android.os.Bundle;
import android.os.PowerManager;
import android.provider.Settings;
import android.widget.Toast;

/**
 * Opened from the driver's duty page (intent://share?code=…&duty=…&url=…). Takes this duty's code, asks Android
 * for what sharing needs (notifications, location "While using the app", no battery saving) one at a time,
 * then starts {@link TrackingService} and goes back to MOVO.
 */
public class ShareActivity extends Activity {
    /** Positions only ever go to MOVO's own server, whatever link opened this screen. */
    static final String SERVER = "https://app.wenzaholidays.com/";

    private static final int ASK_NOTIFICATIONS = 1;
    private static final int ASK_LOCATION = 2;
    private static final int ASK_BATTERY = 3;

    private boolean askedNotifications;
    private boolean askedBattery;

    @Override
    protected void onCreate(Bundle state) {
        super.onCreate(state);
        Uri link = getIntent().getData();
        String code = link == null ? null : link.getQueryParameter("code");
        String url = link == null ? null : link.getQueryParameter("url");
        if (code == null || code.length() < 20 || url == null || !url.startsWith(SERVER)) {
            finish();
            return;
        }
        TrackingService.remember(this, code, link.getQueryParameter("duty"), url);
        next();
    }

    private void next() {
        if (Build.VERSION.SDK_INT >= 33 && !askedNotifications && !granted(Manifest.permission.POST_NOTIFICATIONS)) {
            askedNotifications = true;
            requestPermissions(new String[] {Manifest.permission.POST_NOTIFICATIONS}, ASK_NOTIFICATIONS);
            return;
        }
        if (!granted(Manifest.permission.ACCESS_FINE_LOCATION) && !granted(Manifest.permission.ACCESS_COARSE_LOCATION)) {
            requestPermissions(new String[] {Manifest.permission.ACCESS_FINE_LOCATION, Manifest.permission.ACCESS_COARSE_LOCATION}, ASK_LOCATION);
            return;
        }
        PowerManager power = (PowerManager) getSystemService(POWER_SERVICE);
        if (!askedBattery && power != null && !power.isIgnoringBatteryOptimizations(getPackageName())) {
            askedBattery = true;
            try {
                startActivityForResult(new Intent(Settings.ACTION_REQUEST_IGNORE_BATTERY_OPTIMIZATIONS, Uri.parse("package:" + getPackageName())), ASK_BATTERY);
                return;
            } catch (RuntimeException e) {
                // Some phones have no such screen: carry on without it.
            }
        }
        TrackingService.start(this);
        Toast.makeText(this, granted(Manifest.permission.ACCESS_FINE_LOCATION)
                ? "Sharing your location until you end the duty."
                : "Sharing, but not exact: turn on Precise location for MOVO in Settings.", Toast.LENGTH_LONG).show();
        finish();
    }

    @Override
    public void onRequestPermissionsResult(int request, String[] permissions, int[] results) {
        super.onRequestPermissionsResult(request, permissions, results);
        if (request == ASK_LOCATION && !granted(Manifest.permission.ACCESS_FINE_LOCATION) && !granted(Manifest.permission.ACCESS_COARSE_LOCATION)) {
            Toast.makeText(this, "MOVO needs location \"While using the app\" to share the trip. Nothing is shared.", Toast.LENGTH_LONG).show();
            TrackingService.forget(this);
            finish();
            return;
        }
        next();
    }

    @Override
    protected void onActivityResult(int request, int result, Intent data) {
        super.onActivityResult(request, result, data);
        next();
    }

    private boolean granted(String permission) {
        return checkSelfPermission(permission) == PackageManager.PERMISSION_GRANTED;
    }
}
