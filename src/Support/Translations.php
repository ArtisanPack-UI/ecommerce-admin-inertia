<?php

/**
 * Admin translations for the front end.
 *
 * @package    ArtisanPack_UI
 * @subpackage EcommerceAdminInertia
 *
 * @since      1.0.0
 */

declare( strict_types=1 );

namespace ArtisanPackUI\EcommerceAdminInertia\Support;

/**
 * Builds the translation catalogue the React and Vue admin pages read.
 *
 * The admin's strings are English keys in `lang/*.json`, as in
 * ecommerce-admin-livewire. The root view embeds the current locale's
 * catalogue once per full page load, and `__()` / `trans_choice()` from
 * `@artisanpack-ui/ecommerce-admin-core` look strings up in it. Inertia
 * visits do not resend it.
 *
 * The catalogue holds only the admin's own keys, with the values the
 * translator resolves, so a host's overrides in `lang/vendor/ecommerce-admin`
 * or `lang/{locale}.json` apply. Keys whose value is the key itself (all of
 * English) are left out: the client falls back to the key.
 *
 * @package    ArtisanPack_UI
 * @subpackage EcommerceAdminInertia
 *
 * @since      1.0.0
 */
final class Translations
{
    /**
     * Language codes written right to left.
     *
     * @since 1.0.0
     *
     * @var array<int, string>
     */
    public const RTL_LANGUAGES = [ 'ar', 'ckb', 'dv', 'fa', 'he', 'ps', 'sd', 'ug', 'ur', 'yi' ];

    /**
     * The catalogues built so far in this process, by locale.
     *
     * @since 1.0.0
     *
     * @var array<string, array<string, string>>
     */
    private static array $catalogues = [];

    /**
     * The admin's translated strings for a locale.
     *
     * @since 1.0.0
     *
     * @param  string|null  $locale  The locale; the app locale when null.
     *
     * @return array<string, string> Key => translated string.
     */
    public static function catalogue( ?string $locale = null ): array
    {
        $locale ??= app()->getLocale();

        if ( isset( self::$catalogues[ $locale ] ) ) {
            return self::$catalogues[ $locale ];
        }

        $keys  = self::keys();
        $lines = (array) app( 'translator' )->getLoader()->load( $locale, '*', '*' );
        $found = [];

        foreach ( $keys as $key ) {
            $line = $lines[ $key ] ?? null;

            if ( is_string( $line ) && '' !== $line && $line !== $key ) {
                $found[ $key ] = $line;
            }
        }

        return self::$catalogues[ $locale ] = $found;
    }

    /**
     * The catalogue as JSON, safe to embed in a `<script>` element.
     *
     * @since 1.0.0
     *
     * @param  string|null  $locale  The locale; the app locale when null.
     *
     * @return string
     */
    public static function json( ?string $locale = null ): string
    {
        $catalogue = self::catalogue( $locale );

        return (string) json_encode(
            [] === $catalogue ? (object) [] : $catalogue,
            JSON_HEX_TAG | JSON_HEX_APOS | JSON_HEX_AMP | JSON_HEX_QUOT | JSON_UNESCAPED_UNICODE | JSON_THROW_ON_ERROR,
        );
    }

    /**
     * The text direction of a locale.
     *
     * @since 1.0.0
     *
     * @param  string|null  $locale  The locale; the app locale when null.
     *
     * @return string `rtl` or `ltr`.
     */
    public static function direction( ?string $locale = null ): string
    {
        $language = strtolower( (string) strtok( $locale ?? app()->getLocale(), '_-' ) );

        return in_array( $language, self::RTL_LANGUAGES, true ) ? 'rtl' : 'ltr';
    }

    /**
     * The locale as an HTML `lang` value (`pt_BR` becomes `pt-BR`).
     *
     * @since 1.0.0
     *
     * @param  string|null  $locale  The locale; the app locale when null.
     *
     * @return string
     */
    public static function htmlLang( ?string $locale = null ): string
    {
        return str_replace( '_', '-', $locale ?? app()->getLocale() );
    }

    /**
     * Forgets the catalogues built so far (tests, long-running workers).
     *
     * @since 1.0.0
     *
     * @return void
     */
    public static function flush(): void
    {
        self::$catalogues = [];
    }

    /**
     * The admin's translation keys: the keys of the English catalogue.
     *
     * @since 1.0.0
     *
     * @return array<int, string>
     */
    private static function keys(): array
    {
        static $keys = null;

        if ( null === $keys ) {
            $english = json_decode( (string) file_get_contents( __DIR__ . '/../../lang/en.json' ), true );
            $keys    = is_array( $english ) ? array_map( 'strval', array_keys( $english ) ) : [];
        }

        return $keys;
    }
}
