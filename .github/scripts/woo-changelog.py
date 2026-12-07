#!/usr/bin/env python3
"""Writes the WooCommerce.com changelog.txt from CHANGELOG.md (Keep a Changelog).

WooCommerce.com reads the top entry's version and requires it to match the plugin header,
so only released sections (`## [x.y.z] - date`) are written; `[Unreleased]` is skipped.

Only releases from FIRST_WOO_VERSION on are written: the older history is the
wordpress.org history, full of process notes (SVN, Plugin Check) that do not belong on
WooCommerce.com. A build before that release (a CI build on a pull request) writes only the
top released entry, so the file still matches the header.

Each top-level bullet (with its wrapped lines and its sub-bullets, joined with "; ") becomes
one line. It starts with a change type WooCommerce.com accepts, taken from the
`### Added` / `### Changed` / `### Fixed` / `### Removed` heading above the bullet
(https://developer.woocommerce.com/docs/extensions/core-concepts/changelog-txt/).
Markdown links keep their text, struck-out text (`~~...~~`) is dropped, a version that
appears twice is written once.

With a third argument (a version), it fails when the top released entry of CHANGELOG.md is a
different version. build-woo.sh passes the header version (WooCommerce.com rejects a
mismatch); release.yml and deploy-wordpress-org.yml pass the tag before anything ships.

Usage: woo-changelog.py CHANGELOG.md changelog.txt [version]
"""
import re
import sys

# The first version sold on WooCommerce.com. Raise it only if that release moves.
FIRST_WOO_VERSION = "1.2.0"

# Keep a Changelog section -> a change type from the WooCommerce.com changelog.txt list.
TYPES = {
    "added": "Added",
    "changed": "Changed",
    "deprecated": "Changed",
    "fixed": "Fixed",
    "removed": "Remove",
    "security": "Fix",
}

HEADING = re.compile(r"^## \[(\d+\.\d+\.\d+)\] - (\d{4}-\d{2}-\d{2})")


def clean(text: str) -> str:
    text = re.sub(r"~~.*?~~", "", text)
    text = re.sub(r"\[([^\]]+)\]\([^)]+\)", r"\1", text)
    text = re.sub(r"\*\*|`", "", text)
    return re.sub(r"\s+", " ", text).strip()


def as_tuple(version: str) -> tuple:
    return tuple(int(part) for part in version.split("."))


def parse(source: str) -> list:
    """Released sections in file order: [(version, date, [line, ...]), ...]."""
    releases = []
    seen = set()
    current = None
    change_type = "Changed"
    entry = None  # the bullet being built: [text, [sub-bullet, ...]]

    def close_entry():
        nonlocal entry
        if entry is not None and current is not None:
            text = clean(entry[0])
            subs = [clean(sub) for sub in entry[1] if clean(sub)]
            if subs:
                text = text.rstrip(":") + ": " + "; ".join(subs)
            if text:
                current[2].append(f"* {change_type} - {text}")
        entry = None

    with open(source, encoding="utf-8") as handle:
        for raw in handle:
            line = raw.rstrip("\n")
            match = HEADING.match(line)
            if match or line.startswith("## "):
                close_entry()
                current = None
                if match and match.group(1) not in seen:
                    seen.add(match.group(1))
                    current = (match.group(1), match.group(2), [])
                    releases.append(current)
                continue
            if current is None:
                continue
            if line.startswith("### "):
                close_entry()
                change_type = TYPES.get(line[4:].strip().lower(), "Changed")
                continue
            if line.startswith("- "):
                close_entry()
                entry = [line[2:], []]
            elif entry is not None and re.match(r"^\s+- ", line):
                entry[1].append(line.strip()[2:])
            elif entry is not None and line.startswith("  ") and line.strip():
                if entry[1]:
                    entry[1][-1] += " " + line.strip()
                else:
                    entry[0] += " " + line.strip()
            elif not line.strip():
                continue
            else:
                close_entry()
    close_entry()
    return releases


def main() -> None:
    source, target = sys.argv[1], sys.argv[2]
    expected = sys.argv[3] if len(sys.argv) > 3 else None

    releases = parse(source)
    if not releases:
        sys.exit("no released version found in " + source)

    top = releases[0][0]
    if expected is not None and top != expected:
        sys.exit(
            f"{source}: the top released version is {top}, but the expected version is {expected}. "
            f"Move the [Unreleased] entries into a [{expected}] section first."
        )

    written = [r for r in releases if as_tuple(r[0]) >= as_tuple(FIRST_WOO_VERSION)] or releases[:1]

    lines = ["*** Appinio Search Changelog ***"]
    for version, date, entries in written:
        lines += ["", f"{date} - version {version}", *entries]

    with open(target, "w", encoding="utf-8") as handle:
        handle.write("\n".join(lines) + "\n")


main()
