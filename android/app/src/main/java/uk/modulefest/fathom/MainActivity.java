package uk.modulefest.fathom;

import android.content.pm.ActivityInfo;
import android.os.Bundle;
import androidx.activity.EdgeToEdge;
import com.getcapacitor.BridgeActivity;
import com.google.android.gms.games.PlayGamesSdk;

public class MainActivity extends BridgeActivity {

    @Override
    protected void onCreate(Bundle savedInstanceState) {
        // Google Play Games Services v2 (achievements, leaderboards, Saved Games).
        PlayGamesSdk.initialize(this);
        // The app's own native plugin; must be registered before super.onCreate.
        registerPlugin(FathomGameServicesPlugin.class);
        super.onCreate(savedInstanceState);
        EdgeToEdge.enable(this);
        // Phones play in portrait only; tablets (smallest width 600 dp or more) in landscape only.
        // Note: Android 16+ ignores orientation locks on large screens for apps targeting SDK 36+,
        // so tablets there may still rotate; the game handles any size.
        boolean tablet = getResources().getConfiguration().smallestScreenWidthDp >= 600;
        setRequestedOrientation(tablet ? ActivityInfo.SCREEN_ORIENTATION_SENSOR_LANDSCAPE
                                       : ActivityInfo.SCREEN_ORIENTATION_SENSOR_PORTRAIT);
    }
}
