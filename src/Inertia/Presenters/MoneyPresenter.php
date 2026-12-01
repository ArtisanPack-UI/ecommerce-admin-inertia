<?php

/**
 * Money presenter.
 *
 * @package    ArtisanPack_UI
 * @subpackage EcommerceAdminInertia
 *
 * @since      1.0.0
 */

declare( strict_types=1 );

namespace ArtisanPackUI\EcommerceAdminInertia\Inertia\Presenters;

use ArtisanPackUI\Ecommerce\Support\MoneyFormatter;

/**
 * An amount as page props: the raw minor units and currency, and the string
 * ecommerce-admin-livewire's `Money` component shows (the engine's
 * `MoneyFormatter`, with U+2212 for a negative amount).
 *
 * @package    ArtisanPack_UI
 * @subpackage EcommerceAdminInertia
 *
 * @since      1.0.0
 */
final class MoneyPresenter
{
    /**
     * The minus sign negative amounts are shown with.
     *
     * @since 1.0.0
     *
     * @var string
     */
    public const MINUS = "\u{2212}";

    /**
     * An amount as props, or null for no amount.
     *
     * @since 1.0.0
     *
     * @param  int|null     $amount    The amount in minor units.
     * @param  string|null  $currency  The currency; the store's base currency when null.
     * @param  string|null  $locale    The locale; the app locale when null.
     * @param  bool         $neutral   Never tone a negative amount.
     *
     * @return array{amount: int, currency: string, formatted: string, tone: string|null}|null
     */
    public static function present( ?int $amount, ?string $currency = null, ?string $locale = null, bool $neutral = false ): ?array
    {
        if ( null === $amount ) {
            return null;
        }

        $currency ??= (string) config( 'artisanpack.ecommerce.base_currency', 'USD' );

        return [
            'amount'    => $amount,
            'currency'  => $currency,
            'formatted' => self::format( $amount, $currency, $locale ),
            'tone'      => ! $neutral && $amount < 0 ? 'negative' : null,
        ];
    }

    /**
     * Formats an amount as the Livewire admin shows it.
     *
     * @since 1.0.0
     *
     * @param  int          $amount    The amount in minor units.
     * @param  string       $currency  The currency.
     * @param  string|null  $locale    The locale; the app locale when null.
     *
     * @return string
     */
    public static function format( int $amount, string $currency, ?string $locale = null ): string
    {
        $formatted = MoneyFormatter::format( $amount, $currency, $locale );

        return $amount < 0 ? str_replace( '-', self::MINUS, $formatted ) : $formatted;
    }
}
