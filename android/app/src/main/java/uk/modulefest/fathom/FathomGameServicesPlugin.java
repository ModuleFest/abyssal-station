package uk.modulefest.fathom;

import android.app.Activity;
import android.content.Intent;

import com.getcapacitor.JSObject;
import com.getcapacitor.Plugin;
import com.getcapacitor.PluginCall;
import com.getcapacitor.PluginMethod;
import com.getcapacitor.annotation.CapacitorPlugin;
import com.google.android.gms.games.GamesSignInClient;
import com.google.android.gms.games.PlayGames;
import com.google.android.gms.games.SnapshotsClient;
import com.google.android.gms.games.snapshot.Snapshot;
import com.google.android.gms.games.snapshot.SnapshotMetadata;
import com.google.android.gms.games.snapshot.SnapshotMetadataBuffer;
import com.google.android.gms.games.snapshot.SnapshotMetadataChange;
import com.google.android.gms.tasks.Task;

import java.nio.charset.StandardCharsets;

/**
 * Google Play Games Services v2: achievements, leaderboards and Saved Games (cloud save).
 * JS side: native/fathom-native.js (window.Capacitor.Plugins.FathomGameServices).
 * Everything here is optional: the game plays fully offline with no account.
 */
@CapacitorPlugin(name = "FathomGameServices")
public class FathomGameServicesPlugin extends Plugin {

    private static final String SAVE_NAME = "fathom-save-v1";
    private static final int MAX_BYTES = 3 * 1024 * 1024; // Saved Games allows 3 MB per snapshot
    private static final int RC_UI = 9004;
    private boolean signedIn = false;

    // ---------- sign in ----------

    @PluginMethod
    public void signIn(PluginCall call) {
        boolean interactive = Boolean.TRUE.equals(call.getBoolean("interactive", false));
        Activity act = getActivity();
        GamesSignInClient client = PlayGames.getGamesSignInClient(act);
        client.isAuthenticated().addOnCompleteListener(t -> {
            boolean ok = t.isSuccessful() && t.getResult() != null && t.getResult().isAuthenticated();
            if (ok || !interactive) {
                finishSignIn(call, ok);
                return;
            }
            client.signIn().addOnCompleteListener(t2 ->
                finishSignIn(call, t2.isSuccessful() && t2.getResult() != null && t2.getResult().isAuthenticated()));
        });
    }

    private void finishSignIn(PluginCall call, boolean ok) {
        signedIn = ok;
        JSObject res = new JSObject();
        res.put("signedIn", ok);
        if (!ok) {
            call.resolve(res);
            return;
        }
        PlayGames.getPlayersClient(getActivity()).getCurrentPlayer().addOnCompleteListener(p -> {
            if (p.isSuccessful() && p.getResult() != null) res.put("playerName", p.getResult().getDisplayName());
            call.resolve(res);
        });
    }

    private boolean requireSignIn(PluginCall call) {
        if (!signedIn) {
            call.reject("Not signed in to Google Play Games");
            return false;
        }
        return true;
    }

    // ---------- achievements & leaderboards ----------

    @PluginMethod
    public void unlockAchievement(PluginCall call) {
        String id = call.getString("id");
        if (id == null || id.isEmpty()) { call.reject("Missing id"); return; }
        if (!requireSignIn(call)) return;
        PlayGames.getAchievementsClient(getActivity()).unlockImmediate(id)
            .addOnSuccessListener(v -> call.resolve())
            .addOnFailureListener(e -> call.reject(e.getMessage()));
    }

    @PluginMethod
    public void submitScore(PluginCall call) {
        String id = call.getString("leaderboardId");
        if (id == null || id.isEmpty()) { call.reject("Missing leaderboardId"); return; }
        if (!requireSignIn(call)) return;
        long score = call.getLong("score", 0L);
        PlayGames.getLeaderboardsClient(getActivity()).submitScoreImmediate(id, score)
            .addOnSuccessListener(v -> call.resolve())
            .addOnFailureListener(e -> call.reject(e.getMessage()));
    }

    @PluginMethod
    public void showLeaderboards(PluginCall call) {
        if (!requireSignIn(call)) return;
        String id = call.getString("leaderboardId", "");
        Task<Intent> t = (id == null || id.isEmpty())
            ? PlayGames.getLeaderboardsClient(getActivity()).getAllLeaderboardsIntent()
            : PlayGames.getLeaderboardsClient(getActivity()).getLeaderboardIntent(id);
        startUi(t, call);
    }

    @PluginMethod
    public void showAchievements(PluginCall call) {
        if (!requireSignIn(call)) return;
        startUi(PlayGames.getAchievementsClient(getActivity()).getAchievementsIntent(), call);
    }

    @SuppressWarnings("deprecation")
    private void startUi(Task<Intent> t, PluginCall call) {
        t.addOnSuccessListener(intent -> {
            getActivity().startActivityForResult(intent, RC_UI);
            call.resolve();
        }).addOnFailureListener(e -> call.reject(e.getMessage()));
    }

    // ---------- cloud save (Saved Games) ----------

    @PluginMethod
    public void cloudSave(PluginCall call) {
        String data = call.getString("data");
        if (data == null) { call.reject("Missing data"); return; }
        if (!requireSignIn(call)) return;
        byte[] bytes = data.getBytes(StandardCharsets.UTF_8);
        if (bytes.length > MAX_BYTES) { call.reject("Save is too large for Saved Games"); return; }
        String desc = call.getString("description", "Fathom save");
        SnapshotsClient snaps = PlayGames.getSnapshotsClient(getActivity());
        snaps.open(SAVE_NAME, true, SnapshotsClient.RESOLUTION_POLICY_MOST_RECENTLY_MODIFIED)
            .continueWithTask(t -> {
                Snapshot snap = t.getResult().getData();
                if (snap == null) throw new IllegalStateException("Saved game conflict");
                snap.getSnapshotContents().writeBytes(bytes);
                SnapshotMetadataChange change = new SnapshotMetadataChange.Builder().setDescription(desc).build();
                return snaps.commitAndClose(snap, change);
            })
            .addOnSuccessListener(m -> call.resolve())
            .addOnFailureListener(e -> call.reject(e.getMessage()));
    }

    @PluginMethod
    public void cloudLoad(PluginCall call) {
        if (!signedIn) {
            JSObject none = new JSObject();
            none.put("data", JSObject.NULL);
            call.resolve(none);
            return;
        }
        SnapshotsClient snaps = PlayGames.getSnapshotsClient(getActivity());
        snaps.load(true).addOnCompleteListener(list -> {
            boolean exists = false;
            if (list.isSuccessful() && list.getResult() != null && list.getResult().get() != null) {
                SnapshotMetadataBuffer buf = list.getResult().get();
                for (SnapshotMetadata m : buf) {
                    if (SAVE_NAME.equals(m.getUniqueName())) { exists = true; break; }
                }
                buf.release();
            }
            if (!exists) {
                JSObject none = new JSObject();
                none.put("data", JSObject.NULL);
                call.resolve(none);
                return;
            }
            snaps.open(SAVE_NAME, false, SnapshotsClient.RESOLUTION_POLICY_MOST_RECENTLY_MODIFIED)
                .addOnSuccessListener(r -> {
                    Snapshot snap = r.getData();
                    if (snap == null) { call.reject("Saved game conflict"); return; }
                    try {
                        byte[] b = snap.getSnapshotContents().readFully();
                        JSObject res = new JSObject();
                        res.put("data", new String(b, StandardCharsets.UTF_8));
                        call.resolve(res);
                    } catch (Exception e) {
                        call.reject(e.getMessage());
                    } finally {
                        snaps.discardAndClose(snap);
                    }
                })
                .addOnFailureListener(e -> call.reject(e.getMessage()));
        });
    }
}
