<?php

/**
 * Status badge presenter.
 *
 * @package    ArtisanPack_UI
 * @subpackage EcommerceAdminInertia
 *
 * @since      1.0.0
 */

declare( strict_types=1 );

namespace ArtisanPackUI\EcommerceAdminInertia\Inertia\Presenters;

use ArtisanPackUI\Ecommerce\Models\OrderSubstatus;
use ArtisanPackUI\EcommerceAdminInertia\Support\StatusPresenter;

/**
 * A status as the props of a status badge: the props
 * ecommerce-admin-livewire's `StatusBadge` component renders from.
 *
 * The label and color come from {@see StatusPresenter} (filterable with
 * `ap.ecommerceAdminInertia.statusBadge`). A `#rrggbb` color is passed as
 * `hex` with a neutral badge color, as the Livewire badge does.
 *
 * @package    ArtisanPack_UI
 * @subpackage EcommerceAdminInertia
 *
 * @since      1.0.0
 */
final class StatusBadgePresenter
{
    /**
     * The badge colors the design system has.
     *
     * @since 1.0.0
     *
     * @var array<int, string>
     */
    public const COLORS = [ 'primary', 'secondary', 'accent', 'neutral', 'success', 'warning', 'error', 'info' ];

    /**
     * A status as badge props, or null for an empty status.
     *
     * @since 1.0.0
     *
     * @param  string       $type   `system`, `payment`, `fulfillment`, `review` or `shipment`.
     * @param  string|null  $value  The status value.
     *
     * @return array{type: string, value: string, label: string, color: string, hex: string|null, typeLabel: string}|null
     */
    public static function present( string $type, ?string $value ): ?array
    {
        if ( null === $value || '' === $value ) {
            return null;
        }

        $presented = StatusPresenter::present( $type, $value );
        $color     = $presented['color'] ?? 'neutral';
        $hex       = self::isHex( $color ) ? (string) $color : null;

        return [
            'type'      => $type,
            'value'     => $value,
            'label'     => (string) ( $presented['label'] ?? $value ),
            'color'     => null === $hex && in_array( $color, self::COLORS, true ) ? (string) $color : 'neutral',
            'hex'       => $hex,
            'typeLabel' => StatusPresenter::typeLabel( $type ),
        ];
    }

    /**
     * Whether a color is a `#rrggbb` hex color.
     *
     * @since 1.0.0
     *
     * @param  mixed  $color  The color.
     *
     * @return bool
     */
    /**
     * A sub-status badge: a neutral badge with the merchant's color as its dot.
     *
     * @since 1.0.0
     *
     * @param  OrderSubstatus|null  $substatus  The sub-status.
     *
     * @return array{type: string, value: string, label: string, color: string, hex: string|null, typeLabel: string}|null
     */
    public static function substatus( ?OrderSubstatus $substatus ): ?array
    {
        if ( null === $substatus ) {
            return null;
        }

        return [
            'type'      => 'substatus',
            'value'     => (string) $substatus->key,
            'label'     => (string) $substatus->label,
            'color'     => 'neutral',
            'hex'       => self::isHex( $substatus->color ) ? (string) $substatus->color : null,
            'typeLabel' => StatusPresenter::typeLabel( 'substatus' ),
        ];
    }

    private static function isHex( mixed $color ): bool
    {
        return is_string( $color ) && 1 === preg_match( '/^#[0-9a-fA-F]{6}$/D', $color );
    }
}
