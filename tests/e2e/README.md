# E2E tests of the admin app

Playwright tests for WooCommerce → Appinio Search, against the WordPress dev harness of the
monorepo. They are not part of CI: CI has no WordPress harness.

## Run

From the monorepo root, once:

```bash
make up-wp
make wp-setup
```

From this plugin:

```bash
npm ci
npx playwright install chromium
npm run test:e2e
```

## How it works

- **Sign-in without a password.** `global-setup.js` asks WP-CLI (in the `wp-cli` container)
  to mint the auth cookies of the user `admin` (`APPINIO_E2E_USER` changes it). The tests
  start with these cookies.
- **No call reaches Appinio.** The dev harness points the plugin to a remote sandbox API, so
  every plugin route that calls Appinio (`connect/request-otp`, `connect/verify`, `status`,
  `sync`, `account`, `llm`) is answered in the browser. The routes that stay in WordPress run
  for real: `settings`, `onboarding/complete` and a refused public key.
- **State through WP-CLI.** `wp.js` removes or sets the plugin's options before each test.
  The connected state uses the fake keys `sk_test_e2e` / `pk_test_e2e`. The global setup
  first copies the store's own options (real keys of a connected dev store) into the option
  `appinio_e2e_backup`, and the global teardown puts them back. The keys never go to a file.
- **IPv4.** OrbStack gives `*.local` an IPv6 and an IPv4 address, and Chromium sometimes
  cannot reach the IPv6 one. The config pins the IPv4 address.

Environment: `WP_BASE_URL` (default `http://woo.app-in.local`), `APPINIO_WP_COMPOSE` (path to
`compose.wordpress.yml`, default: the monorepo root).
