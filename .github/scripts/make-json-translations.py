#!/usr/bin/env python3
"""Write the JavaScript translations of the admin app for the WooCommerce Marketplace build.

WooCommerce.com serves no language packs, so the Woo zip bundles them. For JavaScript,
WordPress reads `<domain>-<locale>-<md5>.json` (Jed 1.x format) from the folder that
`wp_set_script_translations()` names. `<md5>` is the md5 of the script path relative to the
plugin: `admin/build/index.js`. The strings come from `admin/src/**`, so this script takes
every .po entry with a reference into `admin/src/` and writes them for the built file.
`wp i18n make-json --use-map` does the same, but needs WP-CLI on the build machine.

Usage: make-json-translations.py <languages-dir> <dest-dir>
"""

import ast
import hashlib
import json
import pathlib
import re
import sys

DOMAIN = 'appinio-search'
SCRIPT = 'admin/build/index.js'
SOURCE_PREFIX = 'admin/src/'


def parse_po(text):
    """Return (header, entries). An entry: refs, ctxt, id, plural, strs (list), fuzzy."""
    entries = []
    entry = None
    field = None

    def flush():
        if entry is not None and 'id' in entry:
            entries.append(entry)

    for raw in text.splitlines():
        line = raw.strip()
        if line.startswith('#~'):
            continue
        if not line:
            flush()
            entry, field = None, None
            continue
        if entry is None:
            entry = {'refs': [], 'ctxt': None, 'plural': None, 'strs': {}, 'fuzzy': False}
        if line.startswith('#:'):
            entry['refs'] += line[2:].split()
        elif line.startswith('#,'):
            entry['fuzzy'] = entry['fuzzy'] or 'fuzzy' in line
        elif line.startswith('#'):
            continue
        else:
            match = re.match(r'^(msgctxt|msgid_plural|msgid|msgstr(?:\[(\d+)\])?)\s+(".*")$', line)
            if match:
                keyword, index, value = match.groups()
                value = ast.literal_eval(value)
                if keyword == 'msgctxt':
                    field = ('ctxt', None)
                elif keyword == 'msgid':
                    field = ('id', None)
                elif keyword == 'msgid_plural':
                    field = ('plural', None)
                else:
                    field = ('strs', int(index or 0))
            elif line.startswith('"'):
                match = None
                value = ast.literal_eval(line)
            else:
                raise ValueError(f'cannot parse line: {raw}')
            name, index = field
            if name == 'strs':
                entry['strs'][index] = entry['strs'].get(index, '') + value
            else:
                entry[name] = (entry.get(name) or '') + value if match is None else value
    flush()

    header = next((e for e in entries if e['id'] == ''), None)
    return header, [e for e in entries if e['id'] != '']


def header_value(header, name):
    text = header['strs'].get(0, '') if header else ''
    match = re.search(rf'^{re.escape(name)}:\s*(.*)$', text, re.M)
    return match.group(1).strip() if match else ''


def main():
    languages, dest = map(pathlib.Path, sys.argv[1:3])
    dest.mkdir(parents=True, exist_ok=True)
    digest = hashlib.md5(SCRIPT.encode()).hexdigest()
    written = 0

    for po in sorted(languages.glob(f'{DOMAIN}-*.po')):
        locale = po.stem[len(DOMAIN) + 1:]
        header, entries = parse_po(po.read_text(encoding='utf-8'))
        plural_forms = header_value(header, 'Plural-Forms') or 'nplurals=2; plural=(n != 1);'
        messages = {'': {'domain': 'messages', 'lang': locale, 'plural-forms': plural_forms}}

        for entry in entries:
            if entry['fuzzy'] or not any(ref.startswith(SOURCE_PREFIX) for ref in entry['refs']):
                continue
            strs = [entry['strs'][i] for i in sorted(entry['strs'])]
            if not any(strs):
                continue
            key = entry['id'] if entry['ctxt'] is None else f"{entry['ctxt']}\u0004{entry['id']}"
            messages[key] = strs

        if len(messages) == 1:
            continue

        jed = {
            'translation-revision-date': header_value(header, 'PO-Revision-Date'),
            'generator': 'make-json-translations.py',
            'domain': 'messages',
            'locale_data': {'messages': messages},
        }
        out = dest / f'{DOMAIN}-{locale}-{digest}.json'
        out.write_text(json.dumps(jed, ensure_ascii=False, separators=(',', ':')), encoding='utf-8')
        written += 1

    print(f'Wrote {written} JSON translation(s) for {SCRIPT} into {dest}')


if __name__ == '__main__':
    main()
