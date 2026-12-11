# WordPress.org directory assets

Drop the plugin-directory images here. They are uploaded to the WordPress.org
SVN `assets/` folder by `.github/workflows/deploy-wordpress-org.yml` and are
**excluded from the distributed plugin zip** (see `.gitattributes`).

| File | Dimensions | Status | Purpose |
|---|---|---|---|
| `icon-128x128.png` | 128×128 | ✅ done | Directory icon (brand mark, shared with AppIn Chat) |
| `icon-256x256.png` | 256×256 | ✅ done | Directory icon retina |
| `banner-772x250.png` | 772×250 | ✅ done | Plugin page banner (designed in `design/design.pen`) |
| `banner-1544x500.png` | 1544×500 | ✅ done | Plugin page banner retina |
| `screenshot-1.png` | 2880×1620 | ✅ 2026-12-11 | Storefront of `woo.app-in.io`: the AI search window with "lightweight shelter for two people" and real results (photo, category, price). |
| `screenshot-2.png` | 2880×2160 | ✅ 2026-12-11 | Setup wizard, step "Connect your store". Local stand `woo.app-in.local` (the demo store is connected; showing the wizard there would need a disconnect). |
| `screenshot-3.png` | 2880×2160 | ✅ 2026-12-11 | `woo.app-in.io` admin, Sync tab: status line "The AI search works", 240 products. |
| `screenshot-4.png` | 2880×2160 | ✅ 2026-12-11 | `woo.app-in.io` admin, Widget tab: how visitors open the AI search, results, preview. |
| `screenshot-5.png` | 2880×2160 | ✅ 2026-12-11 | `woo.app-in.io` admin, Plan & account tab: plan, usage, Advanced. |

Each file matches the caption with the same number in `readme.txt` → `== Screenshots ==`.

Screenshots are **real captures** of the running plugin (brand rule: no fake screenshots, no
mocked API answers). Captured with Playwright at 1440 px wide, device scale 2.

- Storefront: headless, `woo.app-in.io`, read-only.
- Admin tabs of `woo.app-in.io`: the owner signs in to wp-admin in a headed browser; the script
  only opens the tabs and takes screenshots. It clicks nothing and saves nothing.
- Wizard: local stand. The script backs up the plugin options (the e2e helpers in
  `tests/e2e/wp.js`), removes the keys, takes the screenshot, then restores the options.

Re-shoot after any change to the admin app or the search window. Before you commit, check each
image: no secret key, no personal email.
Optional: `icon.svg` (vector icon, WordPress.org supports it).
