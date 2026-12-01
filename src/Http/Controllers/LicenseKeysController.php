<?php

/**
 * License keys list controller.
 *
 * @package    ArtisanPack_UI
 * @subpackage EcommerceAdminInertia
 *
 * @since      1.0.0
 */

declare( strict_types=1 );

namespace ArtisanPackUI\EcommerceAdminInertia\Http\Controllers;

use ArtisanPackUI\Ecommerce\Models\LicenseActivation;
use ArtisanPackUI\Ecommerce\Models\LicenseKey;
use ArtisanPackUI\Ecommerce\Services\LicenseService;
use ArtisanPackUI\EcommerceAdminInertia\Http\Controllers\Concerns\AuthorizesEcommerce;
use ArtisanPackUI\EcommerceAdminInertia\Http\Controllers\Concerns\HandlesResourceTable;
use ArtisanPackUI\EcommerceAdminInertia\Http\Requests\Catalog\RevokeLicenseKeyRequest;
use ArtisanPackUI\EcommerceAdminInertia\Inertia\Pages;
use ArtisanPackUI\EcommerceAdminInertia\Inertia\Presenters\Catalog\LicenseKeysPresenter;
use ArtisanPackUI\EcommerceAdminInertia\Support\ActionGuard;
use ArtisanPackUI\EcommerceAdminInertia\Support\Authorization;
use ArtisanPackUI\EcommerceAdminInertia\Support\Toasts;
use ArtisanPackUI\EcommerceAdminInertia\Tables\Catalog\LicenseKeysTable;
use ArtisanPackUI\EcommerceAdminInertia\Tables\ResourceTable;
use ArtisanPackUI\EcommerceAdminInertia\Tables\TableState;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Routing\Controller;
use Inertia\Inertia;
use Inertia\Response;

/**
 * The license keys list (`EcommerceAdmin/LicenseKeys/Index`, spec §7.6):
 * the keys, the machines each is active on (`GET
 * license-keys/{key}/activations`, JSON), freeing an activation slot and
 * revoking a key, each once per confirmation token.
 *
 * @package    ArtisanPack_UI
 * @subpackage EcommerceAdminInertia
 *
 * @since      1.0.0
 */
class LicenseKeysController extends Controller
{
    use AuthorizesEcommerce;
    use HandlesResourceTable;

    /**
     * The license keys list.
     *
     * @since 1.0.0
     *
     * @param  Request  $request  The request.
     *
     * @return Response
     */
    public function index( Request $request ): Response
    {
        $table = new LicenseKeysTable();
        $table->authorize();

        return Inertia::render( Pages::LICENSE_KEYS_INDEX, [
            'table'       => $table->props( TableState::fromRequest( $request ) ),
            'searchHint'  => $table->searchHint(),
            'canViewKeys' => LicenseKeysPresenter::canViewKeys( $request->user() ),
            'canRevoke'   => Authorization::allows( $request->user(), 'licenseKey.revoke' ),
        ] );
    }

    /**
     * The machines a key is active on (JSON).
     *
     * @since 1.0.0
     *
     * @param  Request  $request  The request.
     * @param  string   $key      The key id.
     *
     * @return JsonResponse
     */
    public function activations( Request $request, string $key ): JsonResponse
    {
        ( new LicenseKeysTable() )->authorize();

        $user  = $request->user();
        $model = LicenseKey::query()
            ->with( [ 'orderItem.order.customer', 'activations' => static fn ( $query ) => $query->orderByDesc( 'last_seen_at' ) ] )
            ->find( (int) $key );

        abort_if( null === $model, 404 );

        // The screen-wide check has no record; the policy also gets the key.
        if ( ! Authorization::allows( $user, 'licenseKey.view', $model ) && ! Authorization::allows( $user, 'licenseKey.revoke', $model ) ) {
            $this->denyEcommerce();
        }

        return new JsonResponse( LicenseKeysPresenter::drawer( $model, $user ) );
    }

    /**
     * Frees an activation slot, once per token. The machine's software
     * stops validating.
     *
     * @since 1.0.0
     *
     * @param  Request  $request     The request.
     * @param  string   $key         The key id.
     * @param  string   $activation  The activation id.
     *
     * @return RedirectResponse
     */
    public function deactivate( Request $request, string $key, string $activation ): RedirectResponse
    {
        $this->authorizeEcommerceAbility( 'licenseKey.revoke' );

        $license = LicenseKey::query()->find( (int) $key );

        abort_if( null === $license, 404 );

        $this->authorizeEcommerce( 'revoke', $license );

        $machine = $license->activations()->whereKey( (int) $activation )->first();

        if ( null === $machine ) {
            // An activation of another key is not this screen's to touch.
            abort_if( LicenseActivation::query()->whereKey( (int) $activation )->exists(), 404 );

            Toasts::warning( __( 'That machine was already deactivated.' ) );

            return back( 303 );
        }

        $removed = ActionGuard::run(
            (string) $request->input( 'token' ),
            LicenseKeysPresenter::TOKEN_CONTEXT,
            'deactivate',
            static fn (): bool => app( LicenseService::class )->deactivate( $license, (string) $machine->machine_fingerprint ),
            $machine,
        );

        if ( false === $removed ) {
            Toasts::warning( __( 'That machine was already deactivated.' ) );
        } elseif ( true === $removed ) {
            Toasts::success( __( 'Activation slot freed.' ) );
        }

        return back( 303 );
    }

    /**
     * Revokes a key, once per token. It stops validating on every machine.
     *
     * @since 1.0.0
     *
     * @param  RevokeLicenseKeyRequest  $request  The request.
     *
     * @return RedirectResponse
     */
    public function revoke( RevokeLicenseKeyRequest $request ): RedirectResponse
    {
        $key = $request->licenseKey();

        if ( null === $key || $key->is_revoked ) {
            return back( 303 );
        }

        $reason  = trim( (string) $request->validated( 'reason' ) );
        $revoked = ActionGuard::run(
            (string) $request->validated( 'token' ),
            LicenseKeysPresenter::TOKEN_CONTEXT,
            'revoke',
            static fn (): LicenseKey => app( LicenseService::class )->revoke( $key, '' === $reason ? null : sanitizeText( $reason ) ),
            $key,
        );

        if ( $revoked instanceof LicenseKey ) {
            Toasts::success( __( 'License key :key revoked.', [ 'key' => LicenseKeysPresenter::displayKey( $revoked, $request->user() ) ] ) );
        }

        return back( 303 );
    }

    /**
     * The license keys table.
     *
     * @since 1.0.0
     *
     * @param  Request  $request  The request.
     *
     * @return ResourceTable
     */
    protected function resourceTable( Request $request ): ResourceTable
    {
        return new LicenseKeysTable();
    }
}
