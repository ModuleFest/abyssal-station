# fathom.modulefest.app

The Fathom: Deep Station website, packaged as a WordPress plugin (`fathom-site/`) for the ModuleFest multisite at modulefest.app, like the other game sites.

- Renders `/`, `/privacy-policy/`, `/support/` and `/delete-account/` only when the site's home URL host is `fathom.modulefest.app`, so a network activation does nothing on other sites.
- Store links: Settings > Fathom website (on the fathom site). Blank = "Coming soon" badges.
- Support and delete-your-data form messages are emailed to the site admin email and also listed on that settings page.
- `fathom-site.zip` is the installable build. Rebuild with `cd website && zip -qr fathom-site.zip fathom-site`.
