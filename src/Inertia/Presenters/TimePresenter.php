<?php

/**
 * Time presenter.
 *
 * @package    ArtisanPack_UI
 * @subpackage EcommerceAdminInertia
 *
 * @since      1.0.0
 */

declare( strict_types=1 );

namespace ArtisanPackUI\EcommerceAdminInertia\Inertia\Presenters;

use ArtisanPackUI\Ecommerce\Support\LocalizedDate;
use DateTimeInterface;
use Illuminate\Support\Carbon;

/**
 * A moment as the admin shows it: a relative time ("3 hours ago") with the
 * full localized date in the store's time zone, and the ISO value for
 * `<time datetime>`.
 *
 * @package    ArtisanPack_UI
 * @subpackage EcommerceAdminInertia
 *
 * @since      1.0.0
 */
final class TimePresenter
{
    /**
     * The time prop (typed as `TimeProps` in `-core`), or null for no time.
     *
     * @since 1.0.0
     *
     * @param  DateTimeInterface|null  $time  The moment.
     *
     * @return array{iso: string, relative: string, full: string}|null
     */
    public static function present( ?DateTimeInterface $time ): ?array
    {
        if ( null === $time ) {
            return null;
        }

        $carbon = Carbon::instance( $time );

        return [
            'iso'      => $carbon->toIso8601String(),
            'relative' => $carbon->diffForHumans(),
            'full'     => LocalizedDate::format( $carbon ),
        ];
    }
}
