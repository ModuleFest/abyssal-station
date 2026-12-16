# Fathom: Deep Station

_Formerly called Abyssal Station._

A deep-sea research station builder by **ModuleFest**. Build your station downward into an ocean trench, room by room, from the surface platform through the Twilight, Midnight, Abyss and Hadal depth bands. Run crew and cargo lifts, launch subs from the moon pool to chart the fog and catalogue strange species, send divers out of the airlock, and keep the station alive through storms, shark frenzies and visiting VIPs.

| | |
| --- | --- |
| Current version | **0.34.10** (shown in small text on the splash screen) |
| App ID | `uk.modulefest.fathom` |
| Website | https://fathom.modulefest.app |

## Run it

The game is a single HTML file plus a few static files beside it.

- **Quickest:** open `index.html` in any modern browser, desktop or phone.
- **Best (icons, install as an app, map art):** serve the folder over HTTP, then open http://localhost:8000

  ```sh
  git clone https://github.com/ModuleFest/fathom-deep-station.git
  cd fathom-deep-station
  python3 -m http.server 8000
  ```

### iPhone, iPad and Android apps

The store builds wrap this same `index.html` with Capacitor and add Game Center / Google Play Games
achievements and leaderboards plus cloud save. See [native/STORE-SETUP.md](native/STORE-SETUP.md).

```sh
npm install
npm run ios       # or: npm run android
```

### Music

The licensed music and ambience (`assets/ambient.mp3`, `assets/music1.mp3` to `music5.mp3`) are **not** in this public repo (see `.gitignore`). Without them the game falls back to its built-in generated music, so it still runs from a clean clone. To hear the real soundtrack, drop those files into `assets/` locally.

## Repo layout

| Path | What it is |
| --- | --- |
| `index.html` | The live game (single self-contained file) |
| `manifest.webmanifest` | Web app manifest (name, colours, icons) |
| `icons/web/` | Favicons, Apple touch icon and PWA icons the game links to |
| `icons/ios/`, `icons/android/` | App store icon sets for the iOS and Android builds |
| `icons/icon-1024.png` | Master app icon; `icons/concepts/` holds the icon concepts and export script |
| `assets/` | Mission map art (`map-bg.webp`, `map-bg.jpg` fallback) |
| `screenshots/` | Preview screenshots taken during development |
| `native/` | App build script, native bridge, store IDs, bundled fonts, store setup guide |
| `ios/`, `android/` | Capacitor native projects for the App Store and Google Play |
| `capacitor.config.json`, `package.json` | Capacitor app config and npm scripts |
| `archive/` | Earlier snapshots of the game (v1 to v24), kept for reference |

## Releasing a new version

1. Bump the version shown on the splash screen in `index.html`.
2. Commit on a branch, update the version in this README, and open a pull request into `main`.

## Credits

Created by ModuleFest. More games at https://modulefest.com/games-and-apps/
