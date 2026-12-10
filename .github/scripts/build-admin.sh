#!/usr/bin/env bash
#
# Builds the admin app (admin/src → admin/build). admin/build is not in git: every path
# that packs the plugin (release.yml, deploy-wordpress-org.yml, build-woo.sh in CI, and
# test.yml) runs this script first, so each zip carries a build of the tagged sources and
# no zip carries the sources themselves.
#
# Usage: .github/scripts/build-admin.sh   (run from anywhere; needs Node and npm)
set -euo pipefail

root="$(cd "$(dirname "${BASH_SOURCE[0]}")/../.." && pwd)"
cd "$root"

npm ci
npm run build

for file in index.js index.asset.php index.css; do
    [ -f "admin/build/${file}" ] || { echo "::error::admin/build/${file} is missing after the build" >&2; exit 1; }
done

# WordPress 6.3 has no react-jsx-runtime: keep the classic JSX runtime of babel.config.js.
if grep -q "react-jsx-runtime" admin/build/index.asset.php; then
    echo "::error::the build needs react-jsx-runtime (WordPress 6.6+); keep the classic JSX runtime of babel.config.js" >&2
    exit 1
fi

echo "Built admin/build"
