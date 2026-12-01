<?php

/**
 * Entity pickers.
 *
 * @package    ArtisanPack_UI
 * @subpackage EcommerceAdminInertia
 *
 * @since      1.0.0
 */

declare( strict_types=1 );

namespace ArtisanPackUI\EcommerceAdminInertia\Support;

use ArtisanPackUI\EcommerceAdminInertia\Pickers\PickerSource;
use ArtisanPackUI\EcommerceAdminInertia\Registries\PickerSourceRegistry;
use Illuminate\Contracts\Auth\Authenticatable;

/**
 * Builds the options the admin's entity pickers (products, variants,
 * customers, categories, tags and any source a satellite registers) show.
 *
 * The Inertia counterpart of ecommerce-admin-livewire's `WithPickers`: a page
 * sends each picker's first options with {@see self::field()}, and the
 * picker searches through the `pickers.search` JSON route as the user types.
 * Both put the selected records first, so a selection keeps its labels
 * whatever the search returns, and leave out the ids the page excludes.
 *
 * Options use the design system's shape: `{ value, label, description }`.
 *
 * @package    ArtisanPack_UI
 * @subpackage EcommerceAdminInertia
 *
 * @since      1.0.0
 */
final class Pickers
{
    /**
     * The most results a search returns.
     *
     * @since 1.0.0
     *
     * @var int
     */
    public const LIMIT = 20;

    /**
     * The longest search term used.
     *
     * @since 1.0.0
     *
     * @var int
     */
    public const MAX_SEARCH_LENGTH = 100;

    /**
     * A picker's props: its type, whether a source serves it, the search URL
     * and the first options.
     *
     * @since 1.0.0
     *
     * @param  string                  $type      The source type, such as `product`.
     * @param  array<int, int|string>  $selected  The ids currently picked.
     * @param  array<int, int|string>  $excluded  Ids not to offer.
     *
     * @return array{type: string, available: bool, searchUrl: string|null, options: array<int, mixed>}
     */
    public static function field( string $type, array $selected = [], array $excluded = [] ): array
    {
        $available = app( PickerSourceRegistry::class )->has( $type );

        return [
            'type'      => $type,
            'available' => $available,
            'searchUrl' => $available && AdminRoutes::has( 'pickers.search' ) ? AdminRoutes::url( 'pickers.search', [ 'type' => $type ] ) : null,
            'options'   => self::options( $type, '', $selected, $excluded, auth()->user() ),
        ];
    }

    /**
     * The options for a search: the selected records, then the matches.
     *
     * A user who may not read the source, or an unknown type, gets none.
     *
     * @since 1.0.0
     *
     * @param  string                  $type      The source type.
     * @param  string                  $search    The search term.
     * @param  array<int, mixed>       $selected  The ids currently picked.
     * @param  array<int, mixed>       $excluded  Ids not to offer.
     * @param  Authenticatable|null    $user      The user.
     *
     * @return array<int, mixed>
     */
    public static function options( string $type, string $search, array $selected, array $excluded, ?Authenticatable $user ): array
    {
        $source = self::source( $type, $user );

        if ( null === $source ) {
            return [];
        }

        $ids     = array_slice( array_values( array_filter( $selected, static fn ( mixed $id ): bool => is_int( $id ) || is_string( $id ) ) ), 0, PickerSource::MAX_IDS );
        $merged  = [];
        $exclude = array_map( 'strval', array_filter( $excluded, 'is_scalar' ) );

        foreach ( [ ...$source->find( $ids ), ...$source->search( mb_substr( $search, 0, self::MAX_SEARCH_LENGTH ), self::LIMIT ) ] as $option ) {
            $merged[ (string) $option['id'] ] ??= $option;
        }

        $options = array_filter( $merged, static fn ( array $option ): bool => ! in_array( (string) $option['id'], $exclude, true ) );

        return ControlOptions::from( array_values( $options ) );
    }

    /**
     * The source for a type, when it exists and the user may read it.
     *
     * @since 1.0.0
     *
     * @param  string                $type  The source type.
     * @param  Authenticatable|null  $user  The user.
     *
     * @return PickerSource|null
     */
    public static function source( string $type, ?Authenticatable $user ): ?PickerSource
    {
        $source = app( PickerSourceRegistry::class )->get( $type );

        if ( null === $source || ! Authorization::allows( $user, $source->ability() ) ) {
            return null;
        }

        return $source;
    }
}
