# Fathom: native app builds (iOS and Android)

The game stays a single `index.html`. [Capacitor](https://capacitorjs.com) wraps it into the native
projects in `ios/` and `android/`. `native/build-www.mjs` copies the game into `www/` and adds:

- bundled fonts (`native/fonts/`, SIL Open Font License) so the app works offline
- `native/game-services.json`: the store IDs for achievements and leaderboards
- `native/fathom-native.js`: the bridge to Game Center / Google Play Games and cloud save

Everything native is optional for the player: the game plays fully offline with no account.
The game needs **v0.29 or later** (it provides the `window.FathomHooks` event hook).

## What the bridge does

| Feature | iPhone / iPad | Android |
| --- | --- | --- |
| Achievements (28) | Game Center | Google Play Games |
| Leaderboards (Campaign, Hardcore, Zen) | Game Center | Google Play Games |
| Cloud save | iCloud key-value store (no Game Center sign-in needed) | Play Games Saved Games (needs Play Games sign-in) |
| Restore on a new phone | Asks "Continue from cloud save?" on first launch when the cloud copy is newer | Same |

Cloud save holds every `abyssal*` localStorage key except `abyssal-settings` (the same set as the in-game save
code). Uploads happen 15 s after the game saves and when the app goes to the background. Achievements unlocked
while signed out are queued and sent on the next sign-in.

The game can call `window.fathomNative` (only present in the app):
`available`, `serviceName`, `isSignedIn()`, `signIn()`, `showAchievements()`, `showLeaderboards(mode)`, `syncNow()`.

## One-time setup

You need Node 24+, plus Xcode 27+ on a Mac for iOS and Android Studio 2026.1.4+ for Android.

```sh
git clone https://github.com/ModuleFest/fathom-deep-station.git
cd fathom-deep-station
npm install
# copy the licensed Artlist audio into assets/ (ambient.mp3, music1.mp3 ... music5.mp3)
npm run sync          # builds www/ and copies it into both native projects
```

### Store IDs

1. **iOS:** in App Store Connect create the achievements and leaderboards with exactly the `ios` IDs in
   `native/game-services.json` (for example `fathom.ach.first`, `fathom.lb.campaign`). Titles, descriptions and
   points are in the same file. Points total 985 (Apple's limit is 1,000).
2. **Android:** in Play Console create a Play Games Services project, then the same achievements and
   leaderboards. Play generates the IDs (like `CgkI...`): paste each into the `android` field of
   `native/game-services.json`. Put the numeric Play Games project ID into
   `android/app/src/main/res/values/games-ids.xml`.
3. Run `npm run sync` again after editing either file.

### In-app purchases (real payments in the store builds)

The shop uses `@capgo/native-purchases` (StoreKit 2 on iOS, Play Billing on Android). All products are
**consumable**. Create each one with exactly this product ID, on both stores:

| Game pack | Product ID | Price (GBP) |
|---|---|---|
| Starter bundle (one per player, game enforces it) | `uk.modulefest.fathom.starter` | 2.99 |
| Pearl pack 1-4 | `uk.modulefest.fathom.pearls1` ... `pearls4` | 1.99 / 4.49 / 8.99 / 17.99 |
| Credit pack 1-3 | `uk.modulefest.fathom.credits1` ... `credits3` | 0.99 / 2.49 / 5.99 |
| Season premium track | `uk.modulefest.fathom.seasonpass` | 4.99 |

Do **not** create "Remove ads": the game has no ads in the store builds and hides that item there.
The mapping lives in `native/game-services.json` under `products`. Prices shown in the shop come from the store,
so set them in the consoles, not in code.

- **App Store Connect:** sign the Paid Apps agreement and add banking and tax first (Business section),
  then Monetization > In-App Purchases. Each product needs a display name, description, price and a review
  screenshot (a screenshot of the in-game Shop is fine). Submit them with the first app version.
- **Play Console:** set up a payments profile, upload a build that includes the billing library
  (any build from this repo), then Monetize > Products > In-app products. Add licence testers
  (Setup > License testing) so test purchases are free.

Icons for achievements, leaderboards and purchases (512x512, named by achievement id, `lb-<mode>` and `iap-<pack>`) are in `native/store-icons/`. 1024x1024 versions for Game Center and App Store promo images are in the project files under `abyssal-station/store-icons/`.

## iPhone and iPad (Xcode)

1. `npm run ios` opens the project in Xcode.
2. Select the **App** target, Signing & Capabilities: choose your team (ModuleFest). Bundle ID is `uk.modulefest.fathom`.
3. Click **+ Capability** and add **Game Center**, **In-App Purchase** and **iCloud** (tick **Key-value storage**). The entitlements file
   `ios/App/App/App.entitlements` already lists both; Xcode just needs to register them with your account.
4. In App Store Connect, turn on Game Center for the app.
5. Set the version (General tab): Version `1.0.0`, Build `1` (raise Build for every upload).
6. Product > Archive, then Distribute App > App Store Connect > Upload.
7. Test with TestFlight. Sign in to Game Center on the test device (Settings > Game Center) to see achievements.

## Android (Android Studio)

1. `npm run android` opens the project in Android Studio. Let Gradle sync; accept any SDK installs it asks for.
   If it suggests a newer `play-services-games-v2`, update `playGamesVersion` in `android/variables.gradle`.
2. Build > Generate Signed App Bundle > Android App Bundle. Create an **upload key** the first time
   (keep the `.jks` file and passwords safe and out of git; `.gitignore` already blocks them).
3. Raise `versionCode` in `android/app/build.gradle` for every upload (versionName is `1.0.0`).
4. Upload the `.aab` to Play Console, Testing > Internal testing first.
5. In Play Games Services, add two Android credentials: one with the SHA-1 of your upload key, one with the
   SHA-1 of the Play app signing key (Play Console > Setup > App signing). Without these, sign-in fails.
6. Turn on **Saved Games** in Play Games Services configuration, add yourself as a tester, and publish the
   Play Games configuration when you go live.

## Each release

1. Merge the new game version into `main` (the game thread does this).
2. Copy the Artlist audio into `assets/` if this is a fresh clone.
3. `npm run sync`, bump the iOS Build and Android versionCode (and both version names for a new version), then archive / bundle and upload as above.

## Files

| Path | What it is |
| --- | --- |
| `capacitor.config.json` | App ID, name, colours, splash settings |
| `native/build-www.mjs` | Builds `www/` from `index.html` |
| `native/fathom-native.js` | JS bridge (runs only in the app) |
| `native/game-services.json` | Achievement and leaderboard IDs, titles, points |
| `ios/App/App/FathomGameServicesPlugin.swift` | Game Center + iCloud plugin |
| `ios/App/App/FathomBridgeViewController.swift` | Registers the plugin |
| `ios/App/App/App.entitlements` | Game Center + iCloud key-value entitlements |
| `android/app/src/main/java/uk/modulefest/fathom/FathomGameServicesPlugin.java` | Play Games plugin |
| `android/app/src/main/res/values/games-ids.xml` | Play Games project ID |

`www/`, `node_modules/` and the copied web files inside `ios/` and `android/` are generated and not committed.
