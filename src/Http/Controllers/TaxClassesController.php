<?php

/**
 * Tax classes controller.
 *
 * @package    ArtisanPack_UI
 * @subpackage EcommerceAdminInertia
 *
 * @since      1.0.0
 */

declare( strict_types=1 );

namespace ArtisanPackUI\EcommerceAdminInertia\Http\Controllers;

use ArtisanPackUI\Ecommerce\Models\TaxClass;
use ArtisanPackUI\EcommerceAdminInertia\Http\Controllers\Concerns\AuthorizesEcommerce;
use ArtisanPackUI\EcommerceAdminInertia\Http\Requests\Tax\SaveTaxClassRequest;
use ArtisanPackUI\EcommerceAdminInertia\Inertia\Presenters\TaxPresenter;
use ArtisanPackUI\EcommerceAdminInertia\Support\ActionGuard;
use ArtisanPackUI\EcommerceAdminInertia\Support\Toasts;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Routing\Controller;
use Illuminate\Support\Facades\DB;

/**
 * The tax classes of the tax screen: added, relabelled and deleted.
 *
 * A class cannot be deleted while rates, products or shipping methods use
 * it, or while it is the store's default or shipping tax class; that is
 * checked again under a lock when the delete runs. Deleting first asks
 * `deletion` (JSON) for what the confirmation shows and its action token.
 *
 * @package    ArtisanPack_UI
 * @subpackage EcommerceAdminInertia
 *
 * @since      1.0.0
 */
class TaxClassesController extends Controller
{
    use AuthorizesEcommerce;

    /**
     * Adds a class.
     *
     * @since 1.0.0
     *
     * @param  SaveTaxClassRequest  $request  The request.
     *
     * @return RedirectResponse
     */
    public function store( SaveTaxClassRequest $request ): RedirectResponse
    {
        $class = TaxClass::query()->create( [
            'key'   => (string) $request->validated( 'key' ),
            'label' => trim( (string) $request->validated( 'label' ) ),
        ] );

        Toasts::success( __( 'Tax class ":label" added.', [ 'label' => $class->label ] ) );

        return back( 303 );
    }

    /**
     * Relabels a class. One deleted meanwhile is left alone.
     *
     * @since 1.0.0
     *
     * @param  SaveTaxClassRequest  $request  The request.
     *
     * @return RedirectResponse
     */
    public function update( SaveTaxClassRequest $request ): RedirectResponse
    {
        $class = $request->taxClass();

        if ( null === $class ) {
            return back( 303 );
        }

        $class->forceFill( [ 'label' => trim( (string) $request->validated( 'label' ) ) ] )->save();

        Toasts::success( __( 'Tax class ":label" saved.', [ 'label' => $class->label ] ) );

        return back( 303 );
    }

    /**
     * What the delete confirmation shows, with its action token.
     *
     * @since 1.0.0
     *
     * @param  string  $class  The class id.
     *
     * @return JsonResponse
     */
    public function deletion( string $class ): JsonResponse
    {
        $model = $this->find( $class );

        abort_if( null === $model, 404 );

        return new JsonResponse( TaxPresenter::classDeletion( $model ) );
    }

    /**
     * Deletes a class, once per action token, unless something still uses it.
     *
     * @since 1.0.0
     *
     * @param  Request  $request  The request: `token`.
     * @param  string   $class    The class id.
     *
     * @return RedirectResponse
     */
    public function destroy( Request $request, string $class ): RedirectResponse
    {
        $model = $this->find( $class );

        if ( null === $model ) {
            return back( 303 );
        }

        $label   = (string) $model->label;
        $blocked = null;

        $deleted = ActionGuard::run( (string) $request->input( 'token' ), TaxPresenter::TOKEN_CONTEXT, 'delete-class', static function () use ( $model, &$blocked ): bool {
            return DB::transaction( static function () use ( $model, &$blocked ): bool {
                // Re-checked under a lock so a rate or product added meanwhile still blocks the delete.
                $locked  = TaxClass::query()->lockForUpdate()->find( $model->id );
                $blocked = null === $locked ? null : TaxPresenter::classBlocker( $locked );

                if ( null === $locked || null !== $blocked ) {
                    return false;
                }

                $locked->delete();

                return true;
            } );
        }, $model );

        if ( null !== $blocked ) {
            Toasts::error( __( 'The tax class was not deleted.' ), $blocked );

            return back( 303 );
        }

        if ( true === $deleted ) {
            Toasts::success( __( 'Tax class ":label" deleted.', [ 'label' => $label ] ) );
        }

        return back( 303 );
    }

    /**
     * A class the user may delete, or null when it's gone.
     *
     * A missing class is authorized by the `taxRate.delete` ability alone,
     * so the answer is the same 403 whether or not it exists.
     *
     * @since 1.0.0
     *
     * @param  string  $id  The class id.
     *
     * @return TaxClass|null
     */
    private function find( string $id ): ?TaxClass
    {
        $class = TaxClass::query()->find( (int) $id );

        null === $class
            ? $this->authorizeEcommerceAbility( 'taxRate.delete' )
            : $this->authorizeEcommerce( 'delete', $class );

        return $class;
    }
}
