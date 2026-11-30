<?php

/**
 * Shipping zones controller.
 *
 * @package    ArtisanPack_UI
 * @subpackage EcommerceAdminInertia
 *
 * @since      1.0.0
 */

declare( strict_types=1 );

namespace ArtisanPackUI\EcommerceAdminInertia\Http\Controllers;

use ArtisanPackUI\Ecommerce\Models\ShippingMethod;
use ArtisanPackUI\Ecommerce\Models\ShippingZone;
use ArtisanPackUI\EcommerceAdminInertia\Http\Controllers\Concerns\AuthorizesEcommerce;
use ArtisanPackUI\EcommerceAdminInertia\Http\Requests\Shipping\SaveShippingZoneRequest;
use ArtisanPackUI\EcommerceAdminInertia\Inertia\Pages;
use ArtisanPackUI\EcommerceAdminInertia\Inertia\Presenters\ShippingPresenter;
use ArtisanPackUI\EcommerceAdminInertia\Support\ActionGuard;
use ArtisanPackUI\EcommerceAdminInertia\Support\Toasts;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Routing\Controller;
use Illuminate\Support\Facades\DB;
use Inertia\Inertia;
use Inertia\Response;

/**
 * The shipping screen (ecommerce-admin-livewire's `Shipping\Index`):
 * zones ordered by priority, each with its methods, and the zone writes.
 *
 * The engine has no shipping write service, so zones are written directly
 * under the `shippingZone` abilities, with the same rules as the engine's
 * REST requests. Each write is authorized against the zone record (L-S6).
 * Deleting a zone deletes its methods; it first asks `deletion` (JSON) for
 * what the confirmation shows and its action token. Methods are in
 * {@see ShippingMethodsController}.
 *
 * @package    ArtisanPack_UI
 * @subpackage EcommerceAdminInertia
 *
 * @since      1.0.0
 */
class ShippingController extends Controller
{
    use AuthorizesEcommerce;

    /**
     * The shipping page.
     *
     * @since 1.0.0
     *
     * @param  Request  $request  The request.
     *
     * @return Response
     */
    public function index( Request $request ): Response
    {
        $this->authorizeEcommerce( 'viewAny', ShippingZone::class );

        return Inertia::render( Pages::SHIPPING_INDEX, ShippingPresenter::present( $request->user() ) );
    }

    /**
     * Creates a zone.
     *
     * @since 1.0.0
     *
     * @param  SaveShippingZoneRequest  $request  The request.
     *
     * @return RedirectResponse
     */
    public function store( SaveShippingZoneRequest $request ): RedirectResponse
    {
        $zone = ShippingZone::query()->create( $request->zoneAttributes() );

        Toasts::success( __( 'Shipping zone ":name" saved.', [ 'name' => $zone->name ] ) );

        return back( 303 );
    }

    /**
     * Updates a zone. One deleted meanwhile is not recreated.
     *
     * @since 1.0.0
     *
     * @param  SaveShippingZoneRequest  $request  The request.
     *
     * @return RedirectResponse
     */
    public function update( SaveShippingZoneRequest $request ): RedirectResponse
    {
        $zone = $request->zone();

        if ( null === $zone ) {
            Toasts::warning( __( 'This shipping zone was deleted.' ), __( 'Someone deleted it while you were editing, so your changes were not saved.' ) );

            return back( 303 );
        }

        $zone->fill( $request->zoneAttributes() )->save();

        Toasts::success( __( 'Shipping zone ":name" saved.', [ 'name' => $zone->name ] ) );

        return back( 303 );
    }

    /**
     * What the delete confirmation shows, with its action token.
     *
     * @since 1.0.0
     *
     * @param  string  $zone  The zone id.
     *
     * @return JsonResponse
     */
    public function deletion( string $zone ): JsonResponse
    {
        $model = $this->find( 'delete', $zone );

        abort_if( null === $model, 404 );

        return new JsonResponse( ShippingPresenter::zoneDeletion( $model ) );
    }

    /**
     * Deletes a zone and its methods, once per action token.
     *
     * @since 1.0.0
     *
     * @param  Request  $request  The request: `token`.
     * @param  string   $zone     The zone id.
     *
     * @return RedirectResponse
     */
    public function destroy( Request $request, string $zone ): RedirectResponse
    {
        $model = $this->find( 'delete', $zone );

        if ( null === $model ) {
            return back( 303 );
        }

        $name = (string) $model->name;

        $deleted = ActionGuard::run( (string) $request->input( 'token' ), ShippingPresenter::TOKEN_CONTEXT, 'delete-zone', static fn (): bool => DB::transaction( static function () use ( $model ): bool {
            ShippingMethod::query()->where( 'zone_id', $model->id )->delete();
            $model->delete();

            return true;
        } ), $model );

        if ( true === $deleted ) {
            Toasts::success( __( 'Shipping zone ":name" deleted.', [ 'name' => $name ] ) );
        }

        return back( 303 );
    }

    /**
     * A zone the user may act on, or null when it's gone.
     *
     * A missing zone is authorized by the `shippingZone.{action}` ability
     * alone, so the answer is the same 403 whether or not it exists.
     *
     * @since 1.0.0
     *
     * @param  string  $action  `update` or `delete`.
     * @param  string  $id      The zone id.
     *
     * @return ShippingZone|null
     */
    private function find( string $action, string $id ): ?ShippingZone
    {
        $zone = ShippingZone::query()->find( (int) $id );

        null === $zone
            ? $this->authorizeEcommerceAbility( 'shippingZone.' . $action )
            : $this->authorizeEcommerce( $action, $zone );

        return $zone;
    }
}
