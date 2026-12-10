#!/usr/bin/env bash
#
# Builds the WooCommerce Marketplace zip (appinio-search-woo.zip) from the working tree.
#
# The Woo build is the same plugin with these differences:
#   1. The main file boots the `woo` edition (WooCommerce.com billing, no dashboard links).
#   2. The header: the name "Appinio Search" (no "WooCommerce", a trademark rule), a
#      `Tested up to` line, and an `Update URI` that stops WordPress from offering the
#      wordpress.org release as an "update" over it (both builds keep the folder
#      `appinio-search`, because the text domain must match the folder).
#   3. A short `readme.txt` (QIT Validation needs one; no links to the Appinio dashboard).
#   4. WooCommerce.com serves no language packs, so the compiled `.mo` files and the JSON
#      translations of the admin app ship in `languages/`, and a `changelog.txt`
#      (WooCommerce.com requires it) lists the releases.
#
# The wordpress.org build never contains the Woo-only classes (.distignore / .gitattributes).
#
# Needs a built admin/build (.github/scripts/build-admin.sh); it ships that, not admin/src.
#
# Usage: .github/scripts/build-woo.sh            (run from anywhere; writes to the repo root)
set -euo pipefail

root="$(cd "$(dirname "${BASH_SOURCE[0]}")/../.." && pwd)"
cd "$root"

build="build/woo"
dest="${build}/appinio-search"
zip_name="appinio-search-woo.zip"

rm -rf "$build" "$zip_name"
mkdir -p "$dest"

# Tracked and new (not ignored) files only, so local leftovers never ship; then the
# Woo exclusions. Two passes, because rsync does not apply a parent directory's
# exclusion to files named one by one in --files-from.
staging="${build}/staging"
mkdir -p "$staging"
git ls-files -z --cached --others --exclude-standard | rsync -a --from0 --files-from=- ./ "${staging}/"
rsync -a --exclude-from=.distignore-woo "${staging}/" "${dest}/"
rm -rf "$staging"

# admin/build is not in git (git ls-files above leaves it out): copy the built app in.
[ -f admin/build/index.js ] || { echo "::error::admin/build is missing: run .github/scripts/build-admin.sh (or npm run build) first" >&2; exit 1; }
mkdir -p "${dest}/admin/build"
rsync -a admin/build/ "${dest}/admin/build/"

main="${dest}/appinio-search.php"

# 1. The Woo edition.
sed -i.bak -E "s/boot\(__FILE__, 'wporg'\)/boot(__FILE__, 'woo')/" "$main"
rm -f "${main}.bak"
grep -q "boot(__FILE__, 'woo')" "$main" || { echo "::error::could not switch the main file to the woo edition" >&2; exit 1; }

# 2. The plugin header. awk, not sed: BSD sed (macOS) writes a literal `n` for `\n` in a
#    replacement. Three changes:
#    - Plugin Name: the WooCommerce trademark rules forbid "WooCommerce" in a product name
#      (https://woocommerce.com/trademark-guidelines/), so the Woo build is "Appinio Search".
#    - Tested up to: QIT Validation reads it from the main file too
#      (https://qit.woo.com/docs/managed-tests/validation/); the value comes from readme.txt.
#    - Update URI: stops WordPress from offering the wordpress.org release over this build.
tested="$(sed -nE 's/^Tested up to: *([0-9][0-9.]*) *$/\1/p' readme.txt)"
[ -n "$tested" ] || { echo "::error::readme.txt has no 'Tested up to:' value" >&2; exit 1; }
awk -v tested="$tested" '
    /^ \* Plugin Name:/ { print " * Plugin Name:       Appinio Search"; next }
    { print }
    /^ \* Requires Plugins:/ {
        print " * Tested up to:      " tested
        print " * Update URI:        https://woocommerce.com/"
    }
' "$main" > "${main}.new"
mv "${main}.new" "$main"

for header in \
    '^ \* Plugin Name: +Appinio Search$' \
    '^ \* Requires Plugins: +woocommerce$' \
    "^ \\* Tested up to: +${tested//./\\.}$" \
    '^ \* Update URI: +https://woocommerce\.com/$'; do
    grep -Eq "$header" "$main" || { echo "::error::Woo header check failed: ${header}" >&2; exit 1; }
done

# 3. readme.txt: QIT Validation fails without one. The wordpress.org readme links to the
#    Appinio dashboard, which WooCommerce.com forbids, so the Woo build gets a short readme:
#    the wordpress.org header block and short description, under the Woo name.
awk '
    NR == 1 { print "=== Appinio Search ==="; next }
    /^== / { exit }
    { print }
' readme.txt > "${dest}/readme.txt"
printf '%s\n' '== Description ==' '' \
    'AI semantic, multilingual product search for your store. Documentation and support are on WooCommerce.com.' '' \
    '== Changelog ==' '' 'See changelog.txt.' >> "${dest}/readme.txt"
if grep -q "my\.app-in\.io" "${dest}/readme.txt"; then
    echo "::error::the Woo readme.txt must not link to the Appinio dashboard" >&2
    exit 1
fi

# 4. Bundled translations and changelog.txt. WooCommerce.com rejects an upload whose
#    changelog.txt top version differs from the header version, so the script checks it.
version="$(sed -nE 's/^ \* Version: +([0-9][^ ]*)$/\1/p' "$main")"
[ -n "$version" ] || { echo "::error::could not read the Version header" >&2; exit 1; }
bash .github/scripts/compile-translations.sh "${dest}/languages"
python3 .github/scripts/make-json-translations.py languages "${dest}/languages"
python3 .github/scripts/woo-changelog.py CHANGELOG.md "${dest}/changelog.txt" "$version"

for required in src/Edition/WooMarketplaceEdition.php src/Admin/WooBilling.php admin/build/index.js admin/build/index.asset.php changelog.txt readme.txt; do
    [ -f "${dest}/${required}" ] || { echo "::error::${required} is missing from the Woo build" >&2; exit 1; }
done

# The sources of the admin app and its toolchain stay in the repository.
for source in admin/src package.json package-lock.json babel.config.js eslint.config.cjs node_modules; do
    [ ! -e "${dest}/${source}" ] || { echo "::error::${source} must not ship in the Woo build" >&2; exit 1; }
done

# wordpress.org only: Stripe billing. WooCommerce.com forbids billing outside it (.distignore-woo).
[ ! -e "${dest}/src/Billing/StripeBilling.php" ] || { echo "::error::StripeBilling.php must not ship in the Woo build" >&2; exit 1; }

(cd "$build" && zip -qr "../../${zip_name}" appinio-search)

echo "Built ${zip_name}"
