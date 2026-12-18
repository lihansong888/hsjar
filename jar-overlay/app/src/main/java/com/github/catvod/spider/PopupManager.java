package com.github.catvod.spider;

import android.app.Activity;
import android.app.Application;
import android.app.AlertDialog;
import android.content.Context;
import android.content.Intent;
import android.content.SharedPreferences;
import android.graphics.Bitmap;
import android.graphics.BitmapFactory;
import android.graphics.Color;
import android.graphics.drawable.GradientDrawable;
import android.net.Uri;
import android.view.Gravity;
import android.widget.Button;
import android.widget.EditText;
import android.widget.ImageView;
import android.widget.LinearLayout;
import android.widget.ScrollView;
import android.widget.TextView;
import org.json.JSONObject;
import java.io.BufferedReader;
import java.io.InputStream;
import java.io.InputStreamReader;
import java.io.OutputStream;
import java.net.HttpURLConnection;
import java.net.URL;
import java.util.UUID;
import java.util.concurrent.ExecutorService;
import java.util.concurrent.Executors;

public final class PopupManager {
    // HSJAR backend API.
    private static final String API_BASE = "https://tvboxjar.lihansong.top/backend/api/";
    private static final String PREF = "hsjar_popup";
    private static final ExecutorService IO = Executors.newSingleThreadExecutor();
    private static volatile boolean registered, showing, fetching;
    private static volatile Activity current;

    private PopupManager() {}

    public static void start(Context context) {
        if (context == null || registered) return;
        Context app = context.getApplicationContext();
        if (!(app instanceof Application)) return;
        synchronized (PopupManager.class) {
            if (registered) return;
            registered = true;
            ((Application) app).registerActivityLifecycleCallbacks(new Application.ActivityLifecycleCallbacks() {
                public void onActivityCreated(Activity a, android.os.Bundle b) {}
                public void onActivityStarted(Activity a) {}
                public void onActivityResumed(Activity a) { current = a; fetchAndShow(a); }
                public void onActivityPaused(Activity a) { if (current == a) current = null; }
                public void onActivityStopped(Activity a) {}
                public void onActivitySaveInstanceState(Activity a, android.os.Bundle b) {}
                public void onActivityDestroyed(Activity a) { if (current == a) current = null; showing = false; }
            });
        }
        if (context instanceof Activity) fetchAndShow((Activity) context);
    }

    private static String deviceId(Context c) {
        SharedPreferences p = c.getSharedPreferences(PREF, Context.MODE_PRIVATE);
        String id = p.getString("device_id", null);
        if (id == null) {
            id = UUID.randomUUID().toString();
            p.edit().putString("device_id", id).apply();
        }
        return id;
    }

    private static JSONObject post(String endpoint, JSONObject data) throws Exception {
        if (API_BASE.contains("YOUR-DOMAIN")) return null;
        HttpURLConnection c = (HttpURLConnection) new URL(API_BASE + endpoint).openConnection();
        c.setRequestMethod("POST");
        c.setConnectTimeout(8000);
        c.setReadTimeout(8000);
        c.setDoOutput(true);
        c.setRequestProperty("Content-Type", "application/json; charset=utf-8");
        OutputStream out = c.getOutputStream();
        out.write(data.toString().getBytes("UTF-8"));
        out.close();
        InputStream in = c.getResponseCode() < 400 ? c.getInputStream() : c.getErrorStream();
        BufferedReader reader = new BufferedReader(new InputStreamReader(in, "UTF-8"));
        StringBuilder b = new StringBuilder();
        String line;
        while ((line = reader.readLine()) != null) b.append(line);
        reader.close();
        c.disconnect();
        return new JSONObject(b.toString());
    }

    private static void fetchAndShow(Activity a) {
        if (a == null || a.isFinishing() || showing || fetching || API_BASE.contains("YOUR-DOMAIN")) return;
        fetching = true;
        final String id = deviceId(a);
        IO.execute(() -> {
            try {
                JSONObject req = new JSONObject();
                req.put("deviceId", id);
                JSONObject cfg = post("config.php", req);
                if (cfg == null || !cfg.optBoolean("ok", false)) return;
                String version = cfg.optString("announcementVersion", "1");
                boolean authorized = cfg.optBoolean("authorized", false);
                SharedPreferences p = a.getSharedPreferences(PREF, Context.MODE_PRIVATE);
                if (authorized && version.equals(p.getString("shown_version", ""))) return;
                Activity target = current;
                if (target == null || target.isFinishing()) return;
                target.runOnUiThread(() -> show(target, id, cfg, version));
            } catch (Exception ignored) {
            } finally {
                fetching = false;
            }
        });
    }

    private static void show(Activity a, String id, JSONObject cfg, String version) {
        if (showing || a.isFinishing()) return;
        showing = true;

        LinearLayout root = new LinearLayout(a);
        root.setOrientation(LinearLayout.VERTICAL);
        root.setPadding(22, 18, 22, 16);
        root.setBackground(round(Color.WHITE));

        TextView title = new TextView(a);
        title.setText(cfg.optString("title", "公告"));
        title.setTextColor(Color.BLACK);
        title.setTextSize(20);
        title.setGravity(Gravity.CENTER);
        root.addView(title, new LinearLayout.LayoutParams(-1, -2));

        String imageUrl = cfg.optString("image", "");
        LinearLayout body = new LinearLayout(a);
        body.setOrientation(LinearLayout.HORIZONTAL);
        LinearLayout.LayoutParams bodyParams = new LinearLayout.LayoutParams(-1, 0, 1);
        bodyParams.topMargin = 10;
        root.addView(body, bodyParams);

        TextView content = new TextView(a);
        content.setText(cfg.optString("content", ""));
        content.setTextColor(Color.DKGRAY);
        content.setTextSize(15);
        content.setPadding(8, 8, 8, 8);
        ScrollView scroll = new ScrollView(a);
        scroll.addView(content);

        if (imageUrl.startsWith("https://")) {
            int imageWidth = Math.max(10, Math.min(60, cfg.optInt("imageWidth", 28)));
            int imageHeight = Math.max(60, Math.min(360, cfg.optInt("imageHeight", 180)));
            ImageView image = new ImageView(a);
            image.setAdjustViewBounds(true);
            image.setScaleType(ImageView.ScaleType.FIT_CENTER);
            LinearLayout.LayoutParams ip = new LinearLayout.LayoutParams(0, imageHeight, imageWidth);
            ip.gravity = Gravity.CENTER_VERTICAL;
            body.addView(image, ip);
            String imageLink = cfg.optString("imageLink", "");
            if (imageLink.startsWith("https://") || imageLink.startsWith("http://")) {
                image.setOnClickListener(v -> {
                    try { a.startActivity(new Intent(Intent.ACTION_VIEW, Uri.parse(imageLink))); }
                    catch (Exception ignored) {}
                });
            }
            IO.execute(() -> {
                try {
                    HttpURLConnection c = (HttpURLConnection) new URL(imageUrl).openConnection();
                    c.setConnectTimeout(7000);
                    c.setReadTimeout(7000);
                    Bitmap bitmap = BitmapFactory.decodeStream(c.getInputStream());
                    c.disconnect();
                    if (bitmap != null && !a.isFinishing()) a.runOnUiThread(() -> image.setImageBitmap(bitmap));
                } catch (Exception ignored) {}
            });
            LinearLayout.LayoutParams cp = new LinearLayout.LayoutParams(0, -1, 100 - imageWidth);
            body.addView(scroll, cp);
        } else {
            body.addView(scroll, new LinearLayout.LayoutParams(-1, -1));
        }

        boolean need = cfg.optBoolean("requireVerify", true);
        boolean authorized = cfg.optBoolean("authorized", false);
        LinearLayout verifyArea = new LinearLayout(a);
        verifyArea.setOrientation(LinearLayout.VERTICAL);
        EditText code = new EditText(a);
        code.setSingleLine(true);
        code.setHint("请输入验证码");
        Button verify = new Button(a);
        verify.setText("验证并继续");
        if (need && !authorized) {
            verifyArea.addView(code, new LinearLayout.LayoutParams(-1, -2));
            verifyArea.addView(verify, new LinearLayout.LayoutParams(-1, -2));
            root.addView(verifyArea);
        }

        LinearLayout actions = new LinearLayout(a);
        actions.setGravity(Gravity.CENTER);
        actions.setOrientation(LinearLayout.HORIZONTAL);

        String buttonText = cfg.optString("buttonText", "");
        String buttonUrl = cfg.optString("buttonUrl", "");
        if (cfg.optBoolean("buttonEnabled", true) && !buttonText.trim().isEmpty()) {
            Button jump = new Button(a);
            jump.setText(buttonText);
            LinearLayout.LayoutParams jp = new LinearLayout.LayoutParams(0, -2, 1f);
            jp.rightMargin = 6;
            actions.addView(jump, jp);
            jump.setOnClickListener(v -> {
                if (buttonUrl.startsWith("https://") || buttonUrl.startsWith("http://")) {
                    try { a.startActivity(new Intent(Intent.ACTION_VIEW, Uri.parse(buttonUrl))); }
                    catch (Exception ignored) {}
                }
            });
        }
        Button close = new Button(a);
        close.setText("知道了");
        LinearLayout.LayoutParams closeParams = new LinearLayout.LayoutParams(0, -2, 1f);
        closeParams.leftMargin = 6;
        actions.addView(close, closeParams);
        root.addView(actions);

        AlertDialog dialog = new AlertDialog.Builder(a).setView(root).setCancelable(false).create();
        verify.setOnClickListener(v -> {
            String value = code.getText().toString().trim();
            IO.execute(() -> {
                try {
                    JSONObject req = new JSONObject();
                    req.put("deviceId", id);
                    req.put("code", value);
                    JSONObject result = post("verify.php", req);
                    a.runOnUiThread(() -> {
                        if (result != null && result.optBoolean("ok", false)) {
                            root.removeView(verifyArea);
                        } else {
                            code.setError("验证码错误");
                        }
                    });
                } catch (Exception e) {
                    a.runOnUiThread(() -> code.setError("验证失败，请重试"));
                }
            });
        });
        close.setOnClickListener(v -> {
            if (need && !authorized && verifyArea.getParent() == root) return;
            a.getSharedPreferences(PREF, Context.MODE_PRIVATE).edit().putString("shown_version", version).apply();
            dialog.dismiss();
        });
        dialog.setOnDismissListener(d -> showing = false);
        dialog.show();
        if (dialog.getWindow() != null) dialog.getWindow().setBackgroundDrawableResource(android.R.color.transparent);
    }

    private static android.graphics.drawable.Drawable round(int color) {
        GradientDrawable d = new GradientDrawable();
        d.setColor(color);
        d.setCornerRadius(18);
        return d;
    }
}
