package com.github.catvod.spider;

import android.app.Activity;
import android.app.Application;
import android.app.AlertDialog;
import android.content.Context;
import android.content.SharedPreferences;
import android.graphics.Color;
import android.graphics.drawable.GradientDrawable;
import android.view.Gravity;
import android.view.View;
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
    // Set this to the deployed HTTPS backend URL, ending with /api/.
    private static final String API_BASE = "https://YOUR-DOMAIN.example/backend/api/";
    private static final String PREF = "hsjar_popup";
    private static final ExecutorService IO = Executors.newSingleThreadExecutor();
    private static volatile boolean registered;
    private static volatile boolean showing;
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
                public void onActivityDestroyed(Activity a) {}
            });
        }
        if (context instanceof Activity) fetchAndShow((Activity) context);
    }

    private static String deviceId(Context c) {
        SharedPreferences p=c.getSharedPreferences(PREF,Context.MODE_PRIVATE);
        String id=p.getString("device_id",null);
        if(id==null){ id=UUID.randomUUID().toString(); p.edit().putString("device_id",id).apply(); }
        return id;
    }

    private static JSONObject post(String endpoint, JSONObject data) throws Exception {
        if (API_BASE.contains("YOUR-DOMAIN")) return null;
        HttpURLConnection c=(HttpURLConnection)new URL(API_BASE+endpoint).openConnection();
        c.setRequestMethod("POST"); c.setConnectTimeout(8000); c.setReadTimeout(8000);
        c.setDoOutput(true); c.setRequestProperty("Content-Type","application/json; charset=utf-8");
        byte[] bytes=data.toString().getBytes("UTF-8");
        OutputStream out=c.getOutputStream(); out.write(bytes); out.close();
        InputStream in=(c.getResponseCode()<400)?c.getInputStream():c.getErrorStream();
        BufferedReader reader=new BufferedReader(new InputStreamReader(in,"UTF-8"));
        StringBuilder b=new StringBuilder(); String line;
        while((line=reader.readLine())!=null)b.append(line);
        reader.close(); c.disconnect(); return new JSONObject(b.toString());
    }

    private static void fetchAndShow(Activity a) {
        if (a==null || a.isFinishing() || showing || API_BASE.contains("YOUR-DOMAIN")) return;
        final String id=deviceId(a);
        IO.execute(() -> {
            try {
                JSONObject req=new JSONObject(); req.put("deviceId",id);
                JSONObject cfg=post("config.php",req);
                if(cfg==null || !cfg.optBoolean("ok",false)) return;
                String version=cfg.optString("announcementVersion","1");
                SharedPreferences p=a.getSharedPreferences(PREF,Context.MODE_PRIVATE);
                if(version.equals(p.getString("shown_version",""))) return;
                Activity target=current;
                if(target==null || target.isFinishing()) return;
                target.runOnUiThread(() -> show(target,id,cfg,version));
            } catch(Exception ignored) {}
        });
    }

    private static void show(Activity a,String id,JSONObject cfg,String version) {
        if(showing || a.isFinishing()) return;
        showing=true;
        LinearLayout root=new LinearLayout(a); root.setOrientation(LinearLayout.VERTICAL); root.setPadding(24,20,24,18);
        root.setBackground(round(Color.WHITE));
        TextView title=new TextView(a); title.setText(cfg.optString("title","公告")); title.setTextColor(Color.BLACK); title.setTextSize(20); title.setGravity(Gravity.CENTER);
        root.addView(title,new LinearLayout.LayoutParams(-1,-2));
        TextView content=new TextView(a); content.setText(cfg.optString("content","")); content.setTextColor(Color.DKGRAY); content.setTextSize(15); content.setPadding(0,14,0,14);
        ScrollView scroll=new ScrollView(a); scroll.addView(content); root.addView(scroll,new LinearLayout.LayoutParams(-1,0,1));
        EditText code=new EditText(a); code.setSingleLine(true); code.setHint("请输入验证码");
        boolean need=cfg.optBoolean("requireVerify",true);
        boolean authorized=cfg.optBoolean("authorized",false);
        if(need && !authorized) root.addView(code,new LinearLayout.LayoutParams(-1,-2));
        LinearLayout actions=new LinearLayout(a); actions.setGravity(Gravity.CENTER); actions.setOrientation(LinearLayout.VERTICAL);
        Button verify=new Button(a); verify.setText("验证并继续");
        if(need && !authorized) actions.addView(verify,new LinearLayout.LayoutParams(-1,-2));
        Button close=new Button(a); close.setText(cfg.optString("buttonText","我知道了"));
        if(close.getText().length()>0) actions.addView(close,new LinearLayout.LayoutParams(-1,-2));
        root.addView(actions);
        AlertDialog dialog=new AlertDialog.Builder(a).setView(root).setCancelable(false).create();
        verify.setOnClickListener(v -> {
            String value=code.getText().toString().trim();
            IO.execute(() -> {
                try {
                    JSONObject req=new JSONObject(); req.put("deviceId",id); req.put("code",value);
                    JSONObject result=post("verify.php",req);
                    a.runOnUiThread(() -> {
                        if(result!=null && result.optBoolean("ok",false)) {
                            if(code.getParent()==root) root.removeView(code);
                            actions.removeView(verify);
                            dialog.getWindow();
                        } else code.setError("验证码错误");
                    });
                } catch(Exception e) { a.runOnUiThread(() -> code.setError("验证失败，请重试")); }
            });
        });
        close.setOnClickListener(v -> {
            if(need && !authorized) {
                SharedPreferences p=a.getSharedPreferences(PREF,Context.MODE_PRIVATE);
                // The verification button disappears only after successful verification.
                if(actions.indexOfChild(verify)>=0) return;
            }
            a.getSharedPreferences(PREF,Context.MODE_PRIVATE).edit().putString("shown_version",version).apply();
            dialog.dismiss();
        });
        dialog.setOnDismissListener(d -> showing=false);
        dialog.show();
        dialog.getWindow().setBackgroundDrawableResource(android.R.color.transparent);
    }

    private static android.graphics.drawable.Drawable round(int color) {
        GradientDrawable d=new GradientDrawable(); d.setColor(color); d.setCornerRadius(18); return d;
    }
}
