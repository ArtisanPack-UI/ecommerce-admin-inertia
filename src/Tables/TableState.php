<?php

/**
 * Resource table state.
 *
 * @package    ArtisanPack_UI
 * @subpackage EcommerceAdminInertia
 *
 * @since      1.0.0
 */

declare( strict_types=1 );

namespace ArtisanPackUI\EcommerceAdminInertia\Tables;

use Illuminate\Http\Request;

/**
 * What a list screen shows: its search, filters, sort and page size.
 *
 * Read from the request, under the query-string names ecommerce-admin-livewire
 * uses (`q`, `filters[...]`, `sort`, `dir`, `per_page`, `page`), so a URL of
 * either admin opens the same view. The values are raw; {@see ResourceTable}
 * validates them against the screen's filters, sorts and page sizes.
 *
 * Bulk actions and exports send the same keys (in the body or the query
 * string), so "every matching row" means the rows the user was looking at.
 *
 * @package    ArtisanPack_UI
 * @subpackage EcommerceAdminInertia
 *
 * @since      1.0.0
 */
final class TableState
{
    /**
     * Creates the state.
     *
     * @since 1.0.0
     *
     * @param  string                $search     The search text (`q`).
     * @param  array<string, mixed>  $filters    The raw filter values (`filters`).
     * @param  string                $sort       The sort column (`sort`).
     * @param  string                $direction  `asc` or `desc` (`dir`).
     * @param  mixed                 $perPage    The requested page size (`per_page`).
     * @param  int                   $page       The page (`page`).
     */
    public function __construct(
        public readonly string $search = '',
        public readonly array $filters = [],
        public readonly string $sort = '',
        public readonly string $direction = '',
        public readonly mixed $perPage = null,
        public readonly int $page = 1,
    ) {
    }

    /**
     * Reads the state from a request's query string and body.
     *
     * @since 1.0.0
     *
     * @param  Request  $request  The request.
     *
     * @return self
     */
    public static function fromRequest( Request $request ): self
    {
        $search  = $request->input( 'q' );
        $filters = $request->input( 'filters' );
        $sort    = $request->input( 'sort' );
        $dir     = $request->input( 'dir' );
        $page    = $request->input( 'page' );

        return new self(
            is_string( $search ) ? $search : '',
            is_array( $filters ) ? $filters : [],
            is_string( $sort ) ? $sort : '',
            is_string( $dir ) ? $dir : '',
            $request->input( 'per_page' ),
            is_numeric( $page ) && (int) $page > 0 ? (int) $page : 1,
        );
    }
}
