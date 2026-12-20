package com.wenzaholidays.movo;

import android.annotation.SuppressLint;
import android.app.Notification;
import android.app.NotificationChannel;
import android.app.NotificationManager;
import android.app.PendingIntent;
import android.app.Service;
import android.content.Context;
import android.content.Intent;
import android.content.SharedPreferences;
import android.content.pm.ServiceInfo;
import android.location.Location;
import android.location.LocationListener;
import android.location.LocationManager;
import android.os.Build;
import android.os.Bundle;
import android.os.Handler;
import android.os.IBinder;
import android.os.Looper;

import org.json.JSONArray;
import org.json.JSONObject;

import java.io.BufferedReader;
import java.io.File;
import java.io.FileReader;
import java.io.FileWriter;
import java.io.IOException;
import java.io.OutputStream;
import java.net.HttpURLConnection;
import java.net.URL;
import java.nio.charset.StandardCharsets;
import java.util.ArrayList;
import java.util.List;
import java.util.concurrent.ExecutorService;
import java.util.concurrent.Executors;

/**
 * Shares the driver's location with MOVO during one duty. A notice shows the whole time. Fixes wait in a file on
 * the phone and go up every 30 seconds, so nothing is lost without signal. MOVO answers 410 when the duty has
 * ended (or consent was withdrawn, or a newer code replaced this one): the service then stops by itself.
 */
public class TrackingService extends Service implements LocationListener {
    private static final String PREFS = "sharing";
    private static final String CHANNEL = "sharing";
    private static final String STOP = "com.wenzaholidays.movo.STOP";
    private static final int NOTICE = 1;
    private static final long UPLOAD_EVERY_MS = 30_000;
    private static final long STANDING_EVERY_MS = 60_000;   // while standing still, one fix a minute is enough
    private static final float MOVED_METRES = 10;
    private static final int BATCH = 300;

    private final ExecutorService uploads = Executors.newSingleThreadExecutor();
    private final Handler handler = new Handler(Looper.getMainLooper());
    private LocationManager locations;
    private Location lastQueued;
    private File queue;
    private final Runnable uploadLoop = new Runnable() {
        @Override
        public void run() {
            uploads.execute(TrackingService.this::upload);
            handler.postDelayed(this, UPLOAD_EVERY_MS);
        }
    };

    static void remember(Context context, String code, String duty, String url) {
        prefs(context).edit().putString("code", code).putString("duty", duty == null ? "" : duty).putString("url", url).apply();
    }

    static void forget(Context context) {
        prefs(context).edit().clear().apply();
    }

    static void start(Context context) {
        Intent intent = new Intent(context, TrackingService.class);
        if (Build.VERSION.SDK_INT >= 26) {
            context.startForegroundService(intent);
        } else {
            context.startService(intent);
        }
    }

    private static SharedPreferences prefs(Context context) {
        return context.getSharedPreferences(PREFS, MODE_PRIVATE);
    }

    @Override
    public void onCreate() {
        super.onCreate();
        queue = new File(getFilesDir(), "positions.jsonl");
        locations = (LocationManager) getSystemService(LOCATION_SERVICE);
    }

    @Override
    @SuppressLint("MissingPermission")   // ShareActivity got the permission; a SecurityException below stops sharing
    public int onStartCommand(Intent intent, int flags, int startId) {
        String code = prefs(this).getString("code", null);
        showNotice();
        if ((intent != null && STOP.equals(intent.getAction())) || code == null) {
            stopSharing();
            return START_NOT_STICKY;
        }
        try {
            locations.removeUpdates(this);
            locations.requestLocationUpdates(LocationManager.GPS_PROVIDER, 5_000, 0, this, Looper.getMainLooper());
            if (locations.isProviderEnabled(LocationManager.NETWORK_PROVIDER)) {
                locations.requestLocationUpdates(LocationManager.NETWORK_PROVIDER, 30_000, 0, this, Looper.getMainLooper());
            }
        } catch (SecurityException | IllegalArgumentException e) {
            stopSharing();   // permission taken away (or restarted from the background without it): the driver taps again
            return START_NOT_STICKY;
        }
        handler.removeCallbacks(uploadLoop);
        handler.postDelayed(uploadLoop, UPLOAD_EVERY_MS);
        return START_STICKY;
    }

    private void showNotice() {
        NotificationManager manager = (NotificationManager) getSystemService(NOTIFICATION_SERVICE);
        Notification.Builder builder;
        if (Build.VERSION.SDK_INT >= 26) {
            manager.createNotificationChannel(new NotificationChannel(CHANNEL, "Location sharing on duty", NotificationManager.IMPORTANCE_LOW));
            builder = new Notification.Builder(this, CHANNEL);
        } else {
            builder = new Notification.Builder(this);
        }
        String duty = prefs(this).getString("duty", "");
        PendingIntent open = PendingIntent.getActivity(this, 0, getPackageManager().getLaunchIntentForPackage(getPackageName()), PendingIntent.FLAG_IMMUTABLE);
        PendingIntent stop = PendingIntent.getService(this, 1, new Intent(this, TrackingService.class).setAction(STOP), PendingIntent.FLAG_IMMUTABLE);
        Notification notice = builder
                .setSmallIcon(android.R.drawable.ic_menu_mylocation)
                .setContentTitle("Sharing your location")
                .setContentText((duty.isEmpty() ? "On duty" : "Duty " + duty) + ", until you end the duty")
                .setContentIntent(open)
                .setOngoing(true)
                .addAction(new Notification.Action.Builder(null, "Stop sharing", stop).build())
                .build();
        if (Build.VERSION.SDK_INT >= 29) {
            startForeground(NOTICE, notice, ServiceInfo.FOREGROUND_SERVICE_TYPE_LOCATION);
        } else {
            startForeground(NOTICE, notice);
        }
    }

    @Override
    public void onLocationChanged(Location location) {
        // Moving: every fix (about every 5 s). Standing: one a minute, so the office still sees "sent just now".
        if (lastQueued != null && location.distanceTo(lastQueued) < MOVED_METRES && location.getTime() - lastQueued.getTime() < STANDING_EVERY_MS) {
            return;
        }
        if (lastQueued != null && location.getAccuracy() > 100 && location.getTime() - lastQueued.getTime() < STANDING_EVERY_MS) {
            return;   // a rough network fix while GPS works: skip it
        }
        lastQueued = location;
        try {
            JSONObject fix = new JSONObject()
                    .put("t", location.getTime())
                    .put("lat", location.getLatitude())
                    .put("lng", location.getLongitude())
                    .put("acc", location.hasAccuracy() ? location.getAccuracy() : 999);
            if (location.hasSpeed()) fix.put("spd", location.getSpeed());
            if (location.hasBearing()) fix.put("hdg", location.getBearing());
            synchronized (this) {
                try (FileWriter out = new FileWriter(queue, true)) {
                    out.write(fix.toString() + "\n");
                }
            }
        } catch (Exception e) {
            // one lost fix; the next comes in seconds
        }
    }

    /** Sends what is waiting, oldest first; keeps it for later when there is no signal. Runs on the upload thread. */
    private void upload() {
        String code = prefs(this).getString("code", null);
        String url = prefs(this).getString("url", null);
        if (code == null || url == null || !url.startsWith(ShareActivity.SERVER)) return;
        List<String> lines = new ArrayList<>();
        synchronized (this) {
            if (!queue.exists()) return;
            try (BufferedReader in = new BufferedReader(new FileReader(queue))) {
                for (String line; (line = in.readLine()) != null && lines.size() < BATCH; ) {
                    if (!line.isEmpty()) lines.add(line);
                }
            } catch (IOException e) {
                return;
            }
        }
        if (lines.isEmpty()) return;
        try {
            JSONArray fixes = new JSONArray();
            for (String line : lines) fixes.put(new JSONObject(line));
            HttpURLConnection http = (HttpURLConnection) new URL(url).openConnection();
            http.setConnectTimeout(15_000);
            http.setReadTimeout(15_000);
            http.setRequestMethod("POST");
            http.setDoOutput(true);
            http.setRequestProperty("Content-Type", "application/json");
            http.setRequestProperty("Accept", "application/json");
            http.setRequestProperty("Authorization", "Bearer " + code);
            try (OutputStream out = http.getOutputStream()) {
                out.write(new JSONObject().put("fixes", fixes).toString().getBytes(StandardCharsets.UTF_8));
            }
            int status = http.getResponseCode();
            http.disconnect();
            if (status == 410) {
                handler.post(this::stopSharing);   // the duty ended: stop by itself
            } else if (status >= 200 && status < 300) {
                dropSent(lines.size());
            }
            // anything else (no signal, server busy): keep the fixes and try again in 30 s
        } catch (Exception e) {
            // offline: try again later
        }
    }

    private synchronized void dropSent(int count) throws IOException {
        List<String> rest = new ArrayList<>();
        try (BufferedReader in = new BufferedReader(new FileReader(queue))) {
            int skipped = 0;
            for (String line; (line = in.readLine()) != null; ) {
                if (line.isEmpty()) continue;
                if (skipped < count) skipped++;
                else rest.add(line);
            }
        }
        try (FileWriter out = new FileWriter(queue, false)) {
            for (String line : rest) out.write(line + "\n");
        }
    }

    private void stopSharing() {
        handler.removeCallbacks(uploadLoop);
        if (locations != null) locations.removeUpdates(this);
        forget(this);
        synchronized (this) {
            if (queue != null) queue.delete();
        }
        if (Build.VERSION.SDK_INT >= 24) {
            stopForeground(STOP_FOREGROUND_REMOVE);
        } else {
            stopForeground(true);
        }
        stopSelf();
    }

    @Override
    public void onDestroy() {
        handler.removeCallbacks(uploadLoop);
        if (locations != null) locations.removeUpdates(this);
        uploads.shutdown();
        super.onDestroy();
    }

    @Override
    public IBinder onBind(Intent intent) {
        return null;
    }

    // Older Android versions call these; nothing to do.
    @Override public void onStatusChanged(String provider, int status, Bundle extras) {}
    @Override public void onProviderEnabled(String provider) {}
    @Override public void onProviderDisabled(String provider) {}
}
