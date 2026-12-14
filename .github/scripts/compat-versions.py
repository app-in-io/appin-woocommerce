#!/usr/bin/env python3
"""Compares the plugin's "tested up to" headers with the latest WordPress and WooCommerce.

Reads `Tested up to` (readme.txt) and `WC tested up to` (appinio-search.php), fetches the
latest WordPress (core version-check API) and WooCommerce (plugins info API) and compares
them as major.minor. Only a newer release counts: a header is never lowered.

With --apply it writes the new values into both files and adds one bullet at the end of
`## [Unreleased]` -> `### Changed` in CHANGELOG.md. A second run then finds nothing to do.

When $GITHUB_OUTPUT is set (GitHub Actions), it writes `changed`, `wp`, `wc`, `branch`
and `summary` there. Every value is digits and dots only, or fixed text around them.
.github/workflows/compat-check.yml runs it every week.

Usage: compat-versions.py [--apply]
"""
import json
import os
import re
import sys
import urllib.request

README = "readme.txt"
MAIN = "appinio-search.php"
CHANGELOG = "CHANGELOG.md"

WP_API = "https://api.wordpress.org/core/version-check/1.7/"
WC_API = (
    "https://api.wordpress.org/plugins/info/1.2/"
    "?action=plugin_information&request%5Bslug%5D=woocommerce"
)

# `Tested up to: 7.2` in readme.txt, ` * WC tested up to:   10.6` in the main file.
WP_HEADER = re.compile(r"^(Tested up to:[ \t]*)(\d+\.\d+)(\.\d+)?[ \t]*$", re.MULTILINE | re.ASCII)
WC_HEADER = re.compile(
    r"^( \* WC tested up to:[ \t]*)(\d+\.\d+)(\.\d+)?[ \t]*$", re.MULTILINE | re.ASCII
)


def fetch_json(url: str) -> dict:
    request = urllib.request.Request(url, headers={"User-Agent": "appinio-search-compat-check"})
    with urllib.request.urlopen(request, timeout=30) as response:
        return json.load(response)


def major_minor(version: str, source: str) -> str:
    match = re.match(r"^(\d+)\.(\d+)", str(version), re.ASCII)
    if not match:
        sys.exit(f"{source}: not a version: {version!r}")
    return f"{match.group(1)}.{match.group(2)}"


def as_tuple(version: str) -> tuple:
    return tuple(int(part) for part in version.split("."))


def read(path: str) -> str:
    with open(path, encoding="utf-8") as handle:
        return handle.read()


def write(path: str, text: str) -> None:
    with open(path, "w", encoding="utf-8") as handle:
        handle.write(text)


def header(pattern: re.Pattern, text: str, path: str) -> str:
    matches = pattern.findall(text)
    if len(matches) != 1:
        sys.exit(f"{path}: expected one header line, found {len(matches)}")
    return matches[0][1]


def add_changelog_bullet(text: str, bullet: str) -> str:
    """Puts the bullet at the end of `### Changed` in `## [Unreleased]`, making it if needed."""
    lines = text.split("\n")
    if "## [Unreleased]" not in lines:
        sys.exit(f"{CHANGELOG}: no '## [Unreleased]' section")
    start = lines.index("## [Unreleased]")
    end = next(
        (i for i in range(start + 1, len(lines)) if lines[i].startswith("## ")),
        len(lines),
    )
    changed = next((i for i in range(start + 1, end) if lines[i] == "### Changed"), None)
    if changed is not None:
        # After the last line of the subsection (bullets with their continuation lines).
        stop = next(
            (i for i in range(changed + 1, end) if lines[i].startswith("### ")),
            end,
        )
        while stop - 1 > changed and lines[stop - 1] == "":
            stop -= 1
        if stop == changed + 1:
            lines[stop:stop] = ["", bullet]  # an empty `### Changed`
        else:
            lines[stop:stop] = [bullet]
        return "\n".join(lines)
    # A new subsection at the end of [Unreleased], before the next release heading.
    block = lines[start + 1:end]
    while block and block[-1] == "":
        block.pop()
    lines[start + 1:end] = block + ["", "### Changed", "", bullet, ""]
    return "\n".join(lines)


def main() -> int:
    apply = "--apply" in sys.argv[1:]

    readme = read(README)
    main_file = read(MAIN)
    current_wp = header(WP_HEADER, readme, README)
    current_wc = header(WC_HEADER, main_file, MAIN)

    offers = fetch_json(WP_API).get("offers") or []
    if not offers or "current" not in offers[0]:
        sys.exit("WordPress version-check API: no current version in the answer")
    latest_wp = major_minor(offers[0]["current"], "WordPress version-check API")
    latest_wc = major_minor(fetch_json(WC_API).get("version"), "WooCommerce plugin info API")

    new_wp = latest_wp if as_tuple(latest_wp) > as_tuple(current_wp) else current_wp
    new_wc = latest_wc if as_tuple(latest_wc) > as_tuple(current_wc) else current_wc

    parts = []
    bumps = []
    if new_wp != current_wp:
        parts.append(f"WordPress {current_wp} -> {new_wp}")
        bumps.append(f"`Tested up to` bumped to WordPress {new_wp}")
    if new_wc != current_wc:
        parts.append(f"WooCommerce {current_wc} -> {new_wc}")
        bumps.append(f"`WC tested up to` bumped to WooCommerce {new_wc}")
    changed = bool(parts)
    summary = ", ".join(parts) if parts else "up to date"

    print(f"Tested up to: {current_wp} (latest WordPress {latest_wp})")
    print(f"WC tested up to: {current_wc} (latest WooCommerce {latest_wc})")
    print(f"Result: {summary}")

    if changed and apply:
        write(README, WP_HEADER.sub(lambda m: m.group(1) + new_wp, readme, count=1))
        write(MAIN, WC_HEADER.sub(lambda m: m.group(1) + new_wc, main_file, count=1))
        bullet = (
            f"- **{'; '.join(bumps)}.** Bumped by the weekly compatibility check."
            " No code changes."
        )
        write(CHANGELOG, add_changelog_bullet(read(CHANGELOG), bullet))
        print("Applied to readme.txt, appinio-search.php and CHANGELOG.md")

    output = os.environ.get("GITHUB_OUTPUT")
    if output:
        with open(output, "a", encoding="utf-8") as handle:
            handle.write(f"changed={'true' if changed else 'false'}\n")
            handle.write(f"wp={new_wp}\n")
            handle.write(f"wc={new_wc}\n")
            handle.write(f"branch=chore/compat-wp-{new_wp}-wc-{new_wc}\n")
            handle.write(f"summary={summary}\n")
    return 0


if __name__ == "__main__":
    sys.exit(main())
