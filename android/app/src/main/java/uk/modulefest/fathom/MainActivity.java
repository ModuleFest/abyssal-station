package uk.modulefest.fathom;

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
    }
}
