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
import android.util.DisplayMetrics;
import android.view.Gravity;
import android.view.View;
import android.view.Window;
import android.view.WindowManager;
import android.widget.Button;
import android.widget.EditText;
import android.widget.ImageView;
import android.widget.LinearLayout;
import android.widget.ScrollView;
import android.widget.TextView;
import android.os.Handler;
import android.os.Looper;
import com.github.catvod.crawler.SpiderDebug;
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
    private static final String API_BASE = "https://tvboxjar.lihansong.top/backend/api/";
    private static final String PREF = "hsjar_popup";
    private static final ExecutorService IO = Executors.newSingleThreadExecutor();
    private static volatile boolean registered, showing, fetching;
    private static volatile Activity current;

    private PopupManager() {}
    private static int dp(Context c, float value) {
        return (int)(value * c.getResources().getDisplayMetrics().density + 0.5f);
    }

    public static void start(Context context) {
        if (context == null || registered) return;
        Context app = context.getApplicationContext();
        if (!(app instanceof Application)) return;
        synchronized (PopupManager.class) {
            if (registered) return;
            registered = true;
            ((Application)app).registerActivityLifecycleCallbacks(new Application.ActivityLifecycleCallbacks() {
                public void onActivityCreated(Activity a, android.os.Bundle b) {}
                public void onActivityStarted(Activity a) {}
                public void onActivityResumed(Activity a) { current = a; fetchAndShow(a); }
                public void onActivityPaused(Activity a) { if (current == a) current = null; }
                public void onActivityStopped(Activity a) {}
                public void onActivitySaveInstanceState(Activity a, android.os.Bundle b) {}
                public void onActivityDestroyed(Activity a) { if (current == a) current = null; showing = false; }
            });
        }
        // JarLoader normally calls Init.init(Application) after the host Activity
        // is already resumed. A lifecycle callback registered at that point will
        // miss the current onActivityResumed event, so actively locate the visible
        // Activity and retry once shortly after registration.
        Handler main = new Handler(Looper.getMainLooper());
        Runnable locateAndFetch = () -> {
            Activity active = current;
            if (active == null) {
                try { active = Init.getActivity(); }
                catch (Throwable error) {
                    SpiderDebug.log("HSJAR popup: cannot locate current Activity: " + error);
                }
            }
            if (active != null && !active.isFinishing()) {
                current = active;
                fetchAndShow(active);
            }
        };
        main.post(locateAndFetch);
        main.postDelayed(locateAndFetch, 1200);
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
        HttpURLConnection c = (HttpURLConnection)new URL(API_BASE + endpoint).openConnection();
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
        if (a == null || a.isFinishing() || showing || fetching) return;
        fetching = true;
        final String id = deviceId(a);
        IO.execute(() -> {
            try {
                JSONObject req = new JSONObject();
                req.put("deviceId", id);
                JSONObject cfg = post("config.php", req);
                if (cfg == null || !cfg.optBoolean("ok", false)) {
                    SpiderDebug.log("HSJAR popup: config API returned invalid response: " + cfg);
                    return;
                }
                String version = cfg.optString("announcementVersion", "1");
                boolean authorized = cfg.optBoolean("authorized", false);
                // Admin switch: announcement off. Devices that still must verify keep the gate.
                if (!cfg.optBoolean("popupEnabled", true) && (authorized || !cfg.optBoolean("requireVerify", true))) return;
                SharedPreferences p = a.getSharedPreferences(PREF, Context.MODE_PRIVATE);
                if (authorized) {
                    if (version.equals(p.getString("shown_version", ""))) return;
                    // Mark the announcement as presented before opening it. This
                    // prevents Activity changes during playback/navigation from
                    // reopening the same announcement repeatedly.
                    p.edit().putString("shown_version", version).apply();
                }
                Activity target = current;
                if (target == null || target.isFinishing()) return;
                target.runOnUiThread(() -> show(target, id, cfg, version));
            } catch (Exception error) {
                SpiderDebug.log("HSJAR popup: config API request failed: " + error);
            } finally {
                fetching = false;
            }
        });
    }

    private static class SquareImageView extends ImageView {
        SquareImageView(Context c) { super(c); }
        protected void onMeasure(int widthMeasureSpec, int heightMeasureSpec) {
            int width = MeasureSpec.getSize(widthMeasureSpec);
            super.onMeasure(MeasureSpec.makeMeasureSpec(width, MeasureSpec.EXACTLY),
                    MeasureSpec.makeMeasureSpec(width, MeasureSpec.EXACTLY));
        }
    }

    private static class LimitedScrollView extends ScrollView {
        private final int maxHeight;
        LimitedScrollView(Context c, int max) { super(c); maxHeight = max; }
        protected void onMeasure(int widthMeasureSpec, int heightMeasureSpec) {
            int h = MeasureSpec.getSize(heightMeasureSpec);
            if (h > maxHeight) heightMeasureSpec = MeasureSpec.makeMeasureSpec(maxHeight, MeasureSpec.AT_MOST);
            super.onMeasure(widthMeasureSpec, heightMeasureSpec);
        }
    }

    private static void openUrl(Activity a, String url) {
        if (url == null || !(url.startsWith("https://") || url.startsWith("http://"))) return;
        try { a.startActivity(new Intent(Intent.ACTION_VIEW, Uri.parse(url))); }
        catch (Exception ignored) {}
    }

    // Flat button: no fill. Focus/press (TV remote, touch) shows a light highlight.
    private static void flat(Button b) {
        GradientDrawable normal = new GradientDrawable();
        normal.setColor(Color.TRANSPARENT);
        normal.setCornerRadius(12);
        GradientDrawable active = new GradientDrawable();
        active.setColor(0x221769D2);
        active.setCornerRadius(12);
        active.setStroke(2, 0xFF1769D2);
        android.graphics.drawable.StateListDrawable sl = new android.graphics.drawable.StateListDrawable();
        sl.addState(new int[]{android.R.attr.state_focused}, active);
        sl.addState(new int[]{android.R.attr.state_pressed}, active);
        sl.addState(new int[]{}, normal);
        b.setBackground(sl);
        b.setTextColor(0xFF1769D2);
        b.setAllCaps(false);
        b.setMinHeight(0);
        b.setMinimumHeight(0);
        b.setPadding(b.getPaddingLeft(), 10, b.getPaddingRight(), 10);
        if (android.os.Build.VERSION.SDK_INT >= 21) {
            b.setStateListAnimator(null);
            b.setElevation(0f);
        }
    }

    private static Button makeButton(Activity a, JSONObject cfg, String textKey, String urlKey) {
        String label = cfg.optString(textKey, "").trim();
        String url = cfg.optString(urlKey, "");
        if (label.length() == 0) return null;
        Button button = new Button(a);
        button.setText(label);
        flat(button);
        button.setOnClickListener(v -> openUrl(a, url));
        return button;
    }

    // Equal-width cell whose content is pinned left, centre or right, so the
    // custom buttons sit near the dialog edges and the verify button stays centred.
    private static void addCell(Activity a, LinearLayout row, View view, int gravity) {
        android.widget.FrameLayout cell = new android.widget.FrameLayout(a);
        if (view != null) {
            if (view instanceof Button) ((Button) view).setMinWidth(dp(a, 110));
            cell.addView(view, new android.widget.FrameLayout.LayoutParams(-2, -2, gravity));
        }
        row.addView(cell, new LinearLayout.LayoutParams(0, -2, 1f));
    }

    private static void show(Activity a, String id, JSONObject cfg, String version) {
        if (showing || a.isFinishing()) return;
        showing = true;
        DisplayMetrics dm = a.getResources().getDisplayMetrics();
        // Size by screen proportion. Portrait keeps the original 86% width; a wide
        // (landscape / TV) screen gets a narrower, shorter dialog instead of filling it.
        final boolean land = dm.widthPixels > dm.heightPixels;
        int dialogWidth = land
                ? Math.min((int)(dm.widthPixels * 0.58f), dp(a, 600))
                : Math.min((int)(dm.widthPixels * 0.86f), dp(a, 720));

        LinearLayout root = new LinearLayout(a);
        root.setOrientation(LinearLayout.VERTICAL);
        int pad = land ? dp(a, 16) : Math.max(dp(a, 14), Math.min(dp(a, 24), dialogWidth / 24));
        root.setPadding(pad, pad, pad, pad * 2 / 3);
        root.setBackground(round(Color.WHITE));

        TextView title = new TextView(a);
        title.setText(cfg.optString("title", "公告"));
        title.setTextColor(Color.BLACK);
        title.setTextSize(20);
        title.setGravity(Gravity.CENTER);
        root.addView(title, new LinearLayout.LayoutParams(-1, -2));

        LinearLayout body = new LinearLayout(a);
        body.setOrientation(LinearLayout.HORIZONTAL);
        LinearLayout.LayoutParams bodyParams = new LinearLayout.LayoutParams(-1, -2);
        bodyParams.topMargin = dp(a, 10);
        root.addView(body, bodyParams);

        TextView content = new TextView(a);
        content.setText(cfg.optString("content", ""));
        content.setTextColor(Color.DKGRAY);
        content.setTextSize(15);
        content.setPadding(dp(a, 8), dp(a, 8), dp(a, 8), dp(a, 8));
        LimitedScrollView scroll = new LimitedScrollView(a, (int)(dm.heightPixels * (land ? 0.26f : 0.58f)));
        scroll.addView(content);

        String imageUrl = cfg.optString("image", "");
        if (imageUrl.startsWith("https://")) {
            int imageWidth = Math.max(10, Math.min(60, cfg.optInt("imageWidth", 28)));
            SquareImageView image = new SquareImageView(a);
            image.setScaleType(ImageView.ScaleType.FIT_CENTER);
            LinearLayout.LayoutParams ip = new LinearLayout.LayoutParams(0, -2, imageWidth);
            if (land) {
                // Keep the picture proportional to screen height, not to the wide dialog.
                int side = Math.min(dialogWidth * imageWidth / 100, (int)(dm.heightPixels * 0.26f));
                ip = new LinearLayout.LayoutParams(side, -2);
            }
            ip.gravity = Gravity.CENTER_VERTICAL;
            body.addView(image, ip);
            IO.execute(() -> {
                try {
                    HttpURLConnection c = (HttpURLConnection)new URL(imageUrl).openConnection();
                    c.setConnectTimeout(7000);
                    c.setReadTimeout(7000);
                    Bitmap bitmap = BitmapFactory.decodeStream(c.getInputStream());
                    c.disconnect();
                    if (bitmap != null && !a.isFinishing()) a.runOnUiThread(() -> image.setImageBitmap(bitmap));
                } catch (Exception ignored) {}
            });
            body.addView(scroll, land ? new LinearLayout.LayoutParams(0, -2, 1f) : new LinearLayout.LayoutParams(0, -2, 100 - imageWidth));
        } else {
            body.addView(scroll, new LinearLayout.LayoutParams(-1, -2));
        }

        boolean need = cfg.optBoolean("requireVerify", true);
        boolean authorized = cfg.optBoolean("authorized", false);
        final boolean[] authorizedNow = {authorized};
        LinearLayout verifyArea = new LinearLayout(a);
        verifyArea.setOrientation(LinearLayout.VERTICAL);
        EditText code = new EditText(a);
        code.setSingleLine(true);
        code.setHint("请输入验证码");
        Button verify = new Button(a);
        verify.setText("验证并继续");
        flat(verify);
        final boolean mustVerifyNow = need && !authorized;
        if (mustVerifyNow) {
            verifyArea.addView(code, new LinearLayout.LayoutParams(-1, -2));
            LinearLayout.LayoutParams vp = new LinearLayout.LayoutParams(-1, -2);
            vp.topMargin = dp(a, land ? 18 : 22);
            root.addView(verifyArea, vp);
        }

        // One bottom row: [custom button 1] [verify] [custom button 2].
        // Verify sits in the middle; once verified it is hidden (not removed),
        // so the custom buttons keep their left and right positions.
        LinearLayout actions = new LinearLayout(a);
        actions.setGravity(Gravity.CENTER);
        actions.setOrientation(LinearLayout.HORIZONTAL);
        Button b1 = makeButton(a, cfg, "button1Text", "button1Url");
        Button b2 = makeButton(a, cfg, "button2Text", "button2Url");
        if (mustVerifyNow) {
            addCell(a, actions, b1, Gravity.START | Gravity.CENTER_VERTICAL);
            addCell(a, actions, verify, Gravity.CENTER);
            addCell(a, actions, b2, Gravity.END | Gravity.CENTER_VERTICAL);
        } else {
            if (b1 != null) addCell(a, actions, b1, b2 != null ? (Gravity.START | Gravity.CENTER_VERTICAL) : Gravity.CENTER);
            if (b2 != null) addCell(a, actions, b2, b1 != null ? (Gravity.END | Gravity.CENTER_VERTICAL) : Gravity.CENTER);
        }
        if (actions.getChildCount() > 0) {
            LinearLayout.LayoutParams ap = new LinearLayout.LayoutParams(-1, -2);
            ap.topMargin = dp(a, land ? 18 : 24);
            root.addView(actions, ap);
        }

        // A device that has not passed verification must not dismiss the
        // gate with Back or an outside tap.
        final boolean mustVerify = need && !authorized;
        AlertDialog dialog = new AlertDialog.Builder(a).setView(root).setCancelable(!mustVerify).create();
        dialog.setCanceledOnTouchOutside(!mustVerify);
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
                            authorizedNow[0] = true;
                            a.getSharedPreferences(PREF, Context.MODE_PRIVATE).edit()
                                    .putString("shown_version", version).apply();
                            // Verification is now complete; allow normal dismissal.
                            dialog.setCancelable(true);
                            dialog.setCanceledOnTouchOutside(true);
                            root.removeView(verifyArea);
                            verify.setVisibility(View.INVISIBLE);
                            verify.setEnabled(false);
                        }
                        else code.setError("验证码错误");
                    });
                } catch (Exception e) {
                    a.runOnUiThread(() -> code.setError("验证失败，请重试"));
                }
            });
        });
        dialog.setOnDismissListener(d -> {
            if (authorizedNow[0]) {
                a.getSharedPreferences(PREF, Context.MODE_PRIVATE).edit()
                        .putString("shown_version", version).apply();
            }
            showing = false;
        });
        dialog.show();
        Window w = dialog.getWindow();
        if (w != null) {
            w.setBackgroundDrawableResource(android.R.color.transparent);
            w.setLayout(dialogWidth, WindowManager.LayoutParams.WRAP_CONTENT);
        }
    }

    private static android.graphics.drawable.Drawable round(int color) {
        GradientDrawable d = new GradientDrawable();
        d.setColor(color);
        d.setCornerRadius(18);
        return d;
    }
}