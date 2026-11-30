<?php

/**
 * Promotion coupon codes controller.
 *
 * @package    ArtisanPack_UI
 * @subpackage EcommerceAdminInertia
 *
 * @since      1.0.0
 */

declare( strict_types=1 );

namespace ArtisanPackUI\EcommerceAdminInertia\Http\Controllers;

use ArtisanPackUI\Ecommerce\Models\Coupon;
use ArtisanPackUI\Ecommerce\Models\Promotion;
use ArtisanPackUI\Ecommerce\Services\ActivityLogService;
use ArtisanPackUI\EcommerceAdminInertia\Http\Controllers\Concerns\AuthorizesEcommerce;
use ArtisanPackUI\EcommerceAdminInertia\Http\Requests\Promotions\CouponRequest;
use ArtisanPackUI\EcommerceAdminInertia\Http\Requests\Promotions\GenerateCouponsRequest;
use ArtisanPackUI\EcommerceAdminInertia\Http\Requests\Promotions\RenameCouponRequest;
use ArtisanPackUI\EcommerceAdminInertia\Http\Requests\Promotions\StoreCouponRequest;
use ArtisanPackUI\EcommerceAdminInertia\Inertia\Presenters\Promotions\CouponsPresenter;
use ArtisanPackUI\EcommerceAdminInertia\Support\ActionGuard;
use ArtisanPackUI\EcommerceAdminInertia\Support\Csv;
use ArtisanPackUI\EcommerceAdminInertia\Support\Toasts;
use Illuminate\Database\UniqueConstraintViolationException;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Routing\Controller;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;
use Symfony\Component\HttpFoundation\StreamedResponse;

/**
 * The codes of a `coupon` promotion (ecommerce-admin-livewire's
 * `Promotions\CouponsPanel`): add, rename and delete codes, bulk-generate
 * them, and export them to CSV. The list itself is the promotion form's lazy
 * `coupons` prop.
 *
 * Codes are unique across the store and stored normalized (trimmed and
 * upper-cased), so `welcome10` and `WELCOME10` are the same code. Generated
 * codes use an alphabet without look-alike characters (no 0/O, 1/I/L).
 * Automatic promotions apply without a code, so they take none.
 *
 * @package    ArtisanPack_UI
 * @subpackage EcommerceAdminInertia
 *
 * @since      1.0.0
 */
class PromotionCouponsController extends Controller
{
    use AuthorizesEcommerce;

    /**
     * Adds one code.
     *
     * @since 1.0.0
     *
     * @param  StoreCouponRequest  $request  The request.
     *
     * @throws ValidationException When the promotion takes no codes or the code was taken meanwhile.
     *
     * @return RedirectResponse
     */
    public function store( StoreCouponRequest $request ): RedirectResponse
    {
        $promotion = $request->promotion();

        $this->ensureAcceptsCodes( $promotion, 'code' );

        try {
            $coupon = Coupon::query()->create( [ 'promotion_id' => $promotion->id, 'code' => (string) $request->validated( 'code' ) ] );
        } catch ( UniqueConstraintViolationException ) {
            throw ValidationException::withMessages( [ 'code' => CouponRequest::codeMessages()['*.unique'] ] );
        }

        Toasts::success( __( 'Code :code added.', [ 'code' => $coupon->code ] ) );

        return back( 303 );
    }

    /**
     * Renames a code. A code that is gone (or another promotion's) is left alone.
     *
     * @since 1.0.0
     *
     * @param  RenameCouponRequest  $request  The request.
     *
     * @throws ValidationException When the code was taken meanwhile.
     *
     * @return RedirectResponse
     */
    public function update( RenameCouponRequest $request ): RedirectResponse
    {
        $coupon = $request->coupon();

        if ( null === $coupon ) {
            return back( 303 );
        }

        try {
            $coupon->fill( [ 'code' => (string) $request->validated( 'code' ) ] )->save();
        } catch ( UniqueConstraintViolationException ) {
            throw ValidationException::withMessages( [ 'code' => CouponRequest::codeMessages()['*.unique'] ] );
        }

        Toasts::success( __( 'Code renamed to :code.', [ 'code' => $coupon->code ] ) );

        return back( 303 );
    }

    /**
     * Deletes a code, once per action token (`token`, from the coupons prop).
     *
     * @since 1.0.0
     *
     * @param  Request  $request    The request.
     * @param  string   $promotion  The promotion id.
     * @param  string   $coupon     The coupon id.
     *
     * @return RedirectResponse
     */
    public function destroy( Request $request, string $promotion, string $coupon ): RedirectResponse
    {
        $model = $this->findPromotion( $promotion );

        $this->authorizeEcommerce( 'view', $model );

        $code = Coupon::query()->where( 'promotion_id', $model->id )->find( (int) $coupon );

        $this->authorizeEcommerce( 'delete', $code ?? new Coupon( [ 'promotion_id' => $model->id ] ) );

        if ( null === $code ) {
            return back( 303 );
        }

        $deleted = ActionGuard::run( (string) $request->input( 'token' ), CouponsPresenter::TOKEN_CONTEXT, 'delete-code', static function () use ( $code ): bool {
            $code->delete();

            return true;
        }, $model );

        if ( true === $deleted ) {
            Toasts::success( __( 'Code :code deleted. It no longer works at checkout.', [ 'code' => $code->code ] ) );
        }

        return back( 303 );
    }

    /**
     * Generates a batch of unique random codes.
     *
     * @since 1.0.0
     *
     * @param  GenerateCouponsRequest  $request  The request.
     *
     * @throws ValidationException When the promotion takes no codes, too few unused codes are left, or a code was taken meanwhile.
     *
     * @return RedirectResponse
     */
    public function generate( GenerateCouponsRequest $request ): RedirectResponse
    {
        $promotion = $request->promotion();

        $this->ensureAcceptsCodes( $promotion, 'count' );

        $count  = (int) $request->validated( 'count' );
        $prefix = (string) $request->validated( 'prefix' );
        $length = (int) $request->validated( 'length' );
        $codes  = self::uniqueCodes( $count, $prefix, $length );

        if ( count( $codes ) < $count ) {
            throw ValidationException::withMessages( [ 'length' => __( 'Not enough unused codes of this length. Use a longer length or another prefix.' ) ] );
        }

        $now = Carbon::now();

        try {
            DB::transaction( static function () use ( $codes, $now, $promotion, $prefix, $length ): void {
                foreach ( array_chunk( $codes, 500 ) as $chunk ) {
                    Coupon::query()->insert( array_map(
                        static fn ( string $code ): array => [ 'promotion_id' => $promotion->id, 'code' => $code, 'created_at' => $now, 'updated_at' => $now ],
                        $chunk,
                    ) );
                }

                app( ActivityLogService::class )->record( $promotion, 'coupons.generated', [ 'count' => count( $codes ), 'prefix' => $prefix, 'length' => $length ] );
            } );
        } catch ( UniqueConstraintViolationException ) {
            throw ValidationException::withMessages( [ 'count' => __( 'Another code was added with the same text while generating. Nothing was saved; try again.' ) ] );
        }

        Toasts::success( trans_choice( ':count code generated.|:count codes generated.', count( $codes ), [ 'count' => count( $codes ) ] ) );

        return back( 303 );
    }

    /**
     * Downloads every code of the promotion as CSV.
     *
     * The list already shows every code to anyone who can view the
     * promotion, so the export follows the same rule.
     *
     * @since 1.0.0
     *
     * @param  string  $promotion  The promotion id.
     *
     * @return StreamedResponse
     */
    public function export( string $promotion ): StreamedResponse
    {
        $model = $this->findPromotion( $promotion );

        $this->authorizeEcommerce( 'view', $model );

        $rows = [];

        foreach ( Coupon::query()->where( 'promotion_id', $model->id )->orderBy( 'code' )->lazy( 500 ) as $coupon ) {
            $rows[] = [ (string) $coupon->code, $coupon->created_at?->format( DATE_ATOM ) ?? '' ];
        }

        $csv  = Csv::build( [ __( 'Code' ), __( 'Created' ) ], $rows );
        $name = 'coupons-' . $model->key . '-' . Carbon::now()->format( 'Y-m-d-His' ) . '.csv';

        return response()->streamDownload( static function () use ( $csv ): void {
            echo $csv;
        }, $name, [ 'Content-Type' => 'text/csv; charset=UTF-8' ] );
    }

    /**
     * `$count` random codes that no coupon uses yet.
     *
     * @since 1.0.0
     *
     * @param  int     $count   How many.
     * @param  string  $prefix  Normalized prefix.
     * @param  int     $length  Random characters per code.
     *
     * @return array<int, string>
     */
    private static function uniqueCodes( int $count, string $prefix, int $length ): array
    {
        $codes = [];
        $last  = strlen( CouponsPresenter::ALPHABET ) - 1;

        for ( $attempt = 0; $attempt < 10 && count( $codes ) < $count; $attempt++ ) {
            $batch = [];

            for ( $i = 0, $needed = ( $count - count( $codes ) ) * 2; $i < $needed; $i++ ) {
                $code = $prefix;

                for ( $c = 0; $c < $length; $c++ ) {
                    $code .= CouponsPresenter::ALPHABET[ random_int( 0, $last ) ];
                }

                if ( ! isset( $codes[ $code ] ) ) {
                    $batch[ $code ] = true;
                }
            }

            $taken = [];

            foreach ( array_chunk( array_keys( $batch ), 500 ) as $chunk ) {
                $taken = [ ...$taken, ...Coupon::query()->whereIn( 'code', $chunk )->pluck( 'code' )->all() ];
            }

            foreach ( array_diff( array_keys( $batch ), $taken ) as $code ) {
                if ( count( $codes ) === $count ) {
                    break;
                }

                $codes[ $code ] = true;
            }
        }

        return array_map( 'strval', array_keys( $codes ) );
    }

    /**
     * Refuses codes for a promotion that applies automatically.
     *
     * @since 1.0.0
     *
     * @param  Promotion  $promotion  The promotion.
     * @param  string     $field      The field the error goes on.
     *
     * @throws ValidationException When the promotion is not a coupon promotion.
     *
     * @return void
     */
    private function ensureAcceptsCodes( Promotion $promotion, string $field ): void
    {
        if ( Promotion::SOURCE_COUPON !== $promotion->source_type ) {
            throw ValidationException::withMessages( [ $field => __( 'This promotion applies automatically, so it has no codes. Make it a coupon promotion first.' ) ] );
        }
    }

    /**
     * A promotion by id: a 404 for users who may list promotions, a 403 for
     * anyone else, when it does not exist.
     *
     * @since 1.0.0
     *
     * @param  string  $id  The promotion id.
     *
     * @return Promotion
     */
    private function findPromotion( string $id ): Promotion
    {
        $promotion = Promotion::query()->find( (int) $id );

        if ( null === $promotion ) {
            $this->authorizeEcommerce( 'viewAny', Promotion::class );

            abort( 404 );
        }

        return $promotion;
    }
}
