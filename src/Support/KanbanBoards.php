<?php

/**
 * Kanban board links.
 *
 * @package    ArtisanPack_UI
 * @subpackage EcommerceAdminInertia
 *
 * @since      1.0.0
 */

declare( strict_types=1 );

namespace ArtisanPackUI\EcommerceAdminInertia\Support;

use ArtisanPackUI\Ecommerce\Models\KanbanBoard;
use ArtisanPackUI\Ecommerce\Registries\SatelliteRegistry;
use Illuminate\Support\Facades\Route;
use Throwable;

/**
 * Links from the admin to a kanban board, when a kanban satellite is installed.
 *
 * The board route belongs to the kanban satellite (`ecommerce-kanban-livewire`
 * or `ecommerce-kanban-inertia`), so a link is only offered while one of them
 * is installed and active and its route is registered.
 *
 * @package    ArtisanPack_UI
 * @subpackage EcommerceAdminInertia
 *
 * @since      1.0.0
 */
final class KanbanBoards
{
    /**
     * The kanban satellites that serve the board route.
     *
     * @since 1.0.0
     *
     * @var array<int, string>
     */
    public const KANBAN_PACKAGES = [
        'artisanpack-ui/ecommerce-kanban-inertia',
        'artisanpack-ui/ecommerce-kanban-livewire',
    ];

    /**
     * The kanban satellites' board route.
     *
     * @since 1.0.0
     *
     * @var string
     */
    public const BOARD_ROUTE = 'artisanpack.ecommerce.kanban.boards.show';

    /**
     * The URL of a board, or null without a kanban satellite.
     *
     * @since 1.0.0
     *
     * @param  KanbanBoard           $board  The board.
     * @param  array<string, mixed>  $query  Extra query parameters, such as `card`.
     *
     * @return string|null
     */
    public static function boardUrl( KanbanBoard $board, array $query = [] ): ?string
    {
        $url = self::kanbanInstalled() && Route::has( self::BOARD_ROUTE )
            ? route( self::BOARD_ROUTE, [ 'board' => $board->id ] + $query )
            : null;

        /**
         * Filters the URL a board link in the admin points to.
         *
         * @since 1.0.0
         *
         * @hook ap.ecommerceAdminInertia.kanban.boardUrl
         *
         * @param  string|null           $url    The URL, or null for no link.
         * @param  KanbanBoard           $board  The board.
         * @param  array<string, mixed>  $query  The query parameters.
         *
         * @return string|null
         */
        $url = applyFilters( 'ap.ecommerceAdminInertia.kanban.boardUrl', $url, $board, $query );

        return is_string( $url ) && '' !== $url ? $url : null;
    }

    /**
     * Whether a kanban board satellite is installed and active.
     *
     * @since 1.0.0
     *
     * @return bool
     */
    public static function kanbanInstalled(): bool
    {
        try {
            $satellites = app( SatelliteRegistry::class );

            foreach ( self::KANBAN_PACKAGES as $package ) {
                if ( $satellites->has( $package ) && $satellites->isActive( $package ) ) {
                    return true;
                }
            }
        } catch ( Throwable ) {
            return false;
        }

        return false;
    }
}
