<?php

declare(strict_types=1);

namespace Appinio\Edition;

if (! defined('ABSPATH')) {
    exit;
}

/**
 * Picks the edition the main file asks for. The Woo build's release script writes `woo`
 * into the main file; everything else runs the wordpress.org edition.
 */
final class Editions
{
    /**
     * The `appinio_search_edition` filter lets the dev harness run the Woo edition from a
     * checkout. The wordpress.org build does not contain the Woo edition class, so it can
     * never switch to it.
     */
    public static function resolve(string $name): Edition
    {
        $name = (string) apply_filters('appinio_search_edition', $name);

        // A literal, not the Woo edition's NAME constant: reading it loads the class, and
        // the wordpress.org build does not contain it (a fatal on every request).
        if ($name === 'woo' && class_exists(WooMarketplaceEdition::class)) {
            return new WooMarketplaceEdition;
        }

        return new WpOrgEdition;
    }
}
