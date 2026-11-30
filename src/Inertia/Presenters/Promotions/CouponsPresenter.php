<?php

/**
 * Promotion coupons panel props.
 *
 * @package    ArtisanPack_UI
 * @subpackage EcommerceAdminInertia
 *
 * @since      1.0.0
 */

declare( strict_types=1 );

namespace ArtisanPackUI\EcommerceAdminInertia\Inertia\Presenters\Promotions;

use ArtisanPackUI\Ecommerce\Models\Coupon;
use ArtisanPackUI\Ecommerce\Models\Promotion;
use ArtisanPackUI\Ecommerce\Support\LocalizedDate;
use ArtisanPackUI\EcommerceAdminInertia\Support\ActionGuard;
use ArtisanPackUI\EcommerceAdminInertia\Support\AdminRoutes;
use Illuminate\Contracts\Auth\Authenticatable;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Facades\Gate;

/**
 * The codes of a `coupon` promotion (ecommerce-admin-livewire's
 * `Promotions\CouponsPanel`): the code list with its search and paging,
 * what the user may do, and the add, generate, rename, delete and export
 * routes.
 *
 * The engine records usage per promotion, not per code. A satellite that
 * does track codes can supply per-code counts through the
 * `ap.ecommerceAdminInertia.coupons.usage` filter; the "Uses" column shows
 * when it does (`showUses`).
 *
 * @package    ArtisanPack_UI
 * @subpackage EcommerceAdminInertia
 *
 * @since      1.0.0
 */
final class CouponsPresenter
{
    /**
     * The action-token context of the coupons panel.
     *
     * @since 1.0.0
     *
     * @var string
     */
    public const TOKEN_CONTEXT = 'promotion.coupons';

    /**
     * The characters generated codes use: no 0/O, 1/I/L.
     *
     * @since 1.0.0
     *
     * @var string
     */
    public const ALPHABET = 'ABCDEFGHJKMNPQRSTUVWXYZ23456789';

    /**
     * The most codes one generate run makes.
     *
     * @since 1.0.0
     *
     * @var int
     */
    public const MAX_GENERATE = 1000;

    /**
     * The characters a code may contain once normalized.
     *
     * @since 1.0.0
     *
     * @var string
     */
    public const CODE_PATTERN = '/^[A-Z0-9][A-Z0-9_-]*$/D';

    /**
     * The longest code the `ecommerce_coupons.code` column holds.
     *
     * @since 1.0.0
     *
     * @var int
     */
    public const MAX_LENGTH = 80;

    /**
     * Codes per page.
     *
     * @since 1.0.0
     *
     * @var int
     */
    public const PER_PAGE = 25;

    /**
     * The coupons prop (typed as `PromotionCouponsProps` in `-core`).
     *
     * @since 1.0.0
     *
     * @param  Promotion             $promotion  The promotion.
     * @param  Authenticatable|null  $user       The current user.
     * @param  string                $search     The code search.
     * @param  int                   $page       The page.
     *
     * @return array<string, mixed>
     */
    public static function present( Promotion $promotion, ?Authenticatable $user, string $search = '', int $page = 1 ): array
    {
        $gate   = Gate::forUser( $user );
        $search = Coupon::normalize( mb_substr( $search, 0, self::MAX_LENGTH ) );
        $codes  = self::query( $promotion, $search )->orderBy( 'code' )->paginate( self::PER_PAGE, [ '*' ], 'codes-page', $page )->withQueryString();

        /**
         * Filters per-code use counts for a coupon promotion's code list.
         *
         * The engine counts uses per promotion, not per code. A satellite
         * that tracks codes returns `code => count` for the codes on the
         * page; the list then shows a "Uses" column.
         *
         * @since 1.0.0
         *
         * @hook ap.ecommerceAdminInertia.coupons.usage
         *
         * @param  array<string, int>  $counts     Code => uses (empty).
         * @param  Promotion           $promotion  The promotion.
         * @param  array<int, string>  $codes      The codes on the page.
         *
         * @return array<string, int>
         */
        $usage = array_filter(
            (array) applyFilters( 'ap.ecommerceAdminInertia.coupons.usage', [], $promotion, array_map( static fn ( Coupon $coupon ): string => (string) $coupon->code, $codes->items() ) ),
            'is_numeric',
        );

        $probe     = new Coupon( [ 'promotion_id' => $promotion->id ] );
        $canCreate = $gate->allows( 'create', Coupon::class ) && $gate->allows( 'update', $promotion );
        $canUpdate = $gate->allows( 'update', $probe );
        $canDelete = $gate->allows( 'delete', $probe );
        $canExport = $gate->allows( 'view', $promotion );
        $total     = Coupon::query()->where( 'promotion_id', $promotion->id )->count();

        return [
            'isCoupon'    => Promotion::SOURCE_COUPON === $promotion->source_type,
            'search'      => $search,
            'total'       => $total,
            'totalLabel'  => trans_choice( ':count code in all|:count codes in all', $total, [ 'count' => $total ] ),
            'timesUsed'   => (int) $promotion->times_used,
            'showUses'    => [] !== $usage,
            'codes'       => array_map( static fn ( Coupon $coupon ): array => [
                'id'          => (int) $coupon->id,
                'code'        => (string) $coupon->code,
                'created'     => null === $coupon->created_at ? null : [ 'iso' => $coupon->created_at->toIso8601String(), 'label' => LocalizedDate::format( $coupon->created_at ) ],
                'uses'        => isset( $usage[ $coupon->code ] ) ? (int) $usage[ $coupon->code ] : null,
                'updateUrl'   => $canUpdate ? self::url( 'promotions.coupons.update', $promotion, $coupon ) : null,
                'deleteUrl'   => $canDelete ? self::url( 'promotions.coupons.destroy', $promotion, $coupon ) : null,
                'deleteToken' => $canDelete ? ActionGuard::issue( self::TOKEN_CONTEXT, 'delete-code', $coupon ) : null,
            ], $codes->items() ),
            'pagination'  => [
                'currentPage' => $codes->currentPage(),
                'lastPage'    => $codes->lastPage(),
                'perPage'     => $codes->perPage(),
                'total'       => $codes->total(),
                'from'        => $codes->firstItem(),
                'to'          => $codes->lastItem(),
                'prevUrl'     => $codes->previousPageUrl(),
                'nextUrl'     => $codes->nextPageUrl(),
            ],
            'can'         => [
                'create' => $canCreate,
                'update' => $canUpdate,
                'delete' => $canDelete,
                'export' => $canExport,
            ],
            'urls'        => [
                'store'    => $canCreate ? self::url( 'promotions.coupons.store', $promotion ) : null,
                'generate' => $canCreate ? self::url( 'promotions.coupons.generate', $promotion ) : null,
                'export'   => $canExport ? self::url( 'promotions.coupons.export', $promotion ) : null,
            ],
            'limits'      => [
                'maxGenerate'     => self::MAX_GENERATE,
                'maxLength'       => self::MAX_LENGTH,
                'maxPrefix'       => 20,
                'minRandom'       => 4,
                'maxRandom'       => 32,
                'defaultCount'    => 10,
                'defaultRandom'   => 8,
            ],
        ];
    }

    /**
     * The promotion's codes matching a normalized search.
     *
     * @since 1.0.0
     *
     * @param  Promotion  $promotion  The promotion.
     * @param  string     $search     The normalized search.
     *
     * @return Builder<Coupon>
     */
    public static function query( Promotion $promotion, string $search = '' ): Builder
    {
        $query = Coupon::query()->where( 'promotion_id', $promotion->id );

        if ( '' !== $search ) {
            $pattern = '%' . str_replace( [ '\\', '%', '_' ], [ '\\\\', '\\%', '\\_' ], $search ) . '%';

            $query->whereRaw( $query->getQuery()->getGrammar()->wrap( 'code' ) . ' LIKE ? ESCAPE ?', [ $pattern, '\\' ] );
        }

        return $query;
    }

    /**
     * A coupons route's URL, or null when the route is missing.
     *
     * @since 1.0.0
     *
     * @param  string       $name       The route name after the prefix.
     * @param  Promotion    $promotion  The promotion.
     * @param  Coupon|null  $coupon     The coupon, for a code's route.
     *
     * @return string|null
     */
    private static function url( string $name, Promotion $promotion, ?Coupon $coupon = null ): ?string
    {
        if ( ! AdminRoutes::has( $name ) ) {
            return null;
        }

        return AdminRoutes::url( $name, [ 'promotion' => $promotion->id ] + ( null === $coupon ? [] : [ 'coupon' => $coupon->id ] ) );
    }
}
