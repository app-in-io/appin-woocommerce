<?php

/**
 * Smoke check of the wordpress.org build tree (the `git archive` output).
 *
 * The wordpress.org build does not contain the Woo-only classes. This script loads the tree
 * with the plugin's own autoloader (no Composer, no WordPress) and checks two things:
 *   1. The Woo-only files are absent.
 *   2. Edition resolution does not fatal without them, and both names give the wordpress.org
 *      edition.
 *
 * Usage: php .github/scripts/smoke-wporg.php <path-to-build-tree>
 */

declare(strict_types=1);

namespace {
    $tree = $argv[1] ?? '';

    if ($tree === '' || ! is_file($tree . '/autoload.php')) {
        fwrite(STDERR, "usage: smoke-wporg.php <build tree that contains autoload.php>\n");
        exit(2);
    }

    \define('ABSPATH', $tree . '/');

    /** Minimal stand-in: no WordPress here, so no filter changes the edition. */
    function apply_filters(string $hook, mixed $value): mixed
    {
        return $value;
    }

    $failures = [];

    foreach (['src/Edition/WooMarketplaceEdition.php', 'src/Admin/WooBilling.php'] as $wooOnly) {
        if (file_exists($tree . '/' . $wooOnly)) {
            $failures[] = "{$wooOnly} must not ship in the wordpress.org build";
        }
    }

    require $tree . '/autoload.php';

    foreach (['wporg', 'woo'] as $name) {
        try {
            $edition = Appinio\Edition\Editions::resolve($name);
        } catch (Throwable $error) {
            $failures[] = "Editions::resolve('{$name}') failed: " . $error->getMessage();

            continue;
        }

        if (! $edition instanceof Appinio\Edition\WpOrgEdition) {
            $failures[] = "Editions::resolve('{$name}') gave " . $edition::class . ', expected WpOrgEdition';
        }
    }

    if ($failures !== []) {
        foreach ($failures as $failure) {
            fwrite(STDERR, "::error::{$failure}\n");
        }
        exit(1);
    }

    echo "wordpress.org build tree: OK\n";
}
