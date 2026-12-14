<?php

declare(strict_types=1);

namespace Appinio\Settings;

use Appinio\Frontend\SearchButton;
use Appinio\Sync\BulkSync;

if (! defined('ABSPATH')) {
    exit;
}

/**
 * The store owner's settings for sync, the search widget and the AI search button. The
 * option names never change, so an existing install keeps its settings. Each value is
 * sanitized here, on save, and the front end checks it again on output.
 */
final class WidgetSettings
{
    public const AUTO_SYNC = 'appinio_auto_sync';

    public const SEARCH_SELECTOR = 'appinio_search_selector';

    public const RESULTS_PAGE = 'appinio_results_page';

    /** Off: the widget binds no search field; the store keeps its standard search. */
    public const FIELD_OPENS = 'appinio_field_opens';

    /** What "Show all results" in the AI search window opens: SHOW_ALL_AI or SHOW_ALL_STANDARD. */
    public const SHOW_ALL = 'appinio_show_all';

    public const SHOW_ALL_AI = 'ai';

    public const SHOW_ALL_STANDARD = 'standard';

    /**
     * On: a search list that the theme builds itself on the results page (Jupiter X does)
     * also shows the AI products (Frontend\SearchResults::takeoverThemeList()).
     */
    public const THEME_LISTS = 'appinio_theme_lists';

    public const THEME = 'appinio_widget_theme';

    /** The values the widget understands for `theme`. */
    public const THEMES = ['light', 'dark', 'auto'];

    /**
     * Colours of the AI search window (Frontend\SearchWidget::enqueueStyle()). Each one
     * applies to the light and the dark theme; '' keeps the widget's own colour.
     */
    public const ACCENT_COLOR = 'appinio_widget_accent_color';

    public const BACKGROUND_COLOR = 'appinio_widget_background_color';

    public const TEXT_COLOR = 'appinio_widget_text_color';

    /**
     * Option name => default. The defaults match the ones the readers pass to get_option().
     *
     * @var array<string, bool|int|string>
     */
    public const DEFAULTS = [
        self::AUTO_SYNC => true,
        self::SEARCH_SELECTOR => '',
        self::RESULTS_PAGE => true,
        self::FIELD_OPENS => true,
        self::SHOW_ALL => self::SHOW_ALL_AI,
        self::THEME_LISTS => true,
        self::THEME => 'light',
        self::ACCENT_COLOR => '',
        self::BACKGROUND_COLOR => '',
        self::TEXT_COLOR => '',
        SearchButton::OPTION_LABEL => '',
        SearchButton::OPTION_COLOR => '',
        SearchButton::OPTION_TEXT_COLOR => '',
        SearchButton::OPTION_ICON => 0,
    ];

    /**
     * Every setting, typed, plus the URL of the button icon for the preview.
     *
     * @return array<string, bool|int|string>
     */
    public function all(): array
    {
        $values = [];

        foreach (self::DEFAULTS as $option => $default) {
            $values[$option] = $this->sanitize($option, get_option($option, $default));
        }

        $iconId = (int) $values[SearchButton::OPTION_ICON];
        $iconUrl = $iconId > 0 ? wp_get_attachment_image_url($iconId, 'thumbnail') : false;
        $values['icon_url'] = \is_string($iconUrl) ? $iconUrl : '';

        return $values;
    }

    /**
     * Save the settings that `$input` holds. Unknown keys are ignored.
     *
     * @param  array<string, mixed>  $input
     * @return array<string, bool|int|string>
     */
    public function save(array $input): array
    {
        foreach (array_keys(self::DEFAULTS) as $option) {
            if (\array_key_exists($option, $input)) {
                $value = $this->sanitize($option, $input[$option]);
                // update_option() writes nothing when the option does not exist and the value
                // is false (it equals the missing option's default), so the readers'
                // default `true` would win. '0' is stored and reads as false.
                update_option($option, \is_bool($value) ? ($value ? '1' : '0') : $value);
            }
        }

        // With auto-sync off, unpublished products stay in the search, so an earlier
        // "Sync all products" no longer says the search is clean.
        if (\array_key_exists(self::AUTO_SYNC, $input) && ! self::sanitizeBool($input[self::AUTO_SYNC])) {
            delete_option(BulkSync::LAST_CLEANUP);
        }

        return $this->all();
    }

    public function sanitize(string $option, mixed $value): bool|int|string
    {
        return match ($option) {
            self::AUTO_SYNC, self::RESULTS_PAGE, self::FIELD_OPENS, self::THEME_LISTS => self::sanitizeBool($value),
            self::SHOW_ALL => self::sanitizeShowAll($value),
            self::THEME => self::sanitizeTheme($value),
            self::ACCENT_COLOR, self::BACKGROUND_COLOR, self::TEXT_COLOR,
            SearchButton::OPTION_COLOR, SearchButton::OPTION_TEXT_COLOR => self::sanitizeColor($value),
            SearchButton::OPTION_ICON => self::sanitizeIcon($value),
            default => \is_scalar($value) ? sanitize_text_field((string) $value) : '',
        };
    }

    /**
     * get_option() gives '' for a stored false and '1' for a stored true.
     */
    public static function sanitizeBool(mixed $value): bool
    {
        return (bool) rest_sanitize_boolean(\is_scalar($value) ? $value : false);
    }

    /**
     * One of the themes the widget understands, else light. The value may be any type
     * (a manipulated request), so it is `mixed`.
     */
    public static function sanitizeTheme(mixed $value): string
    {
        return \is_string($value) && \in_array($value, self::THEMES, true) ? $value : 'light';
    }

    /**
     * SHOW_ALL_STANDARD, or SHOW_ALL_AI for anything else (the default).
     */
    public static function sanitizeShowAll(mixed $value): string
    {
        return $value === self::SHOW_ALL_STANDARD ? self::SHOW_ALL_STANDARD : self::SHOW_ALL_AI;
    }

    /**
     * A `#rrggbb` / `#rgb` colour, or '' (the widget default).
     */
    public static function sanitizeColor(mixed $value): string
    {
        if (! \is_string($value) || $value === '') {
            return '';
        }

        return (string) sanitize_hex_color($value);
    }

    /**
     * The ID of an image attachment, or 0 (the widget's sparkle icon).
     */
    public static function sanitizeIcon(mixed $value): int
    {
        $id = absint(\is_scalar($value) ? $value : 0);

        return $id > 0 && wp_attachment_is_image($id) ? $id : 0;
    }
}
