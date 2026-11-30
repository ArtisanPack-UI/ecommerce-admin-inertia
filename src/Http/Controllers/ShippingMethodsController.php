<?php

/**
 * Shipping methods controller.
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
use ArtisanPackUI\EcommerceAdminInertia\Http\Requests\Shipping\SaveShippingMethodRequest;
use ArtisanPackUI\EcommerceAdminInertia\Inertia\Presenters\ShippingPresenter;
use ArtisanPackUI\EcommerceAdminInertia\Registries\ConfigFormRegistry;
use ArtisanPackUI\EcommerceAdminInertia\Support\ActionGuard;
use ArtisanPackUI\EcommerceAdminInertia\Support\ConfigForms;
use ArtisanPackUI\EcommerceAdminInertia\Support\Toasts;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Routing\Controller;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Validator;
use Illuminate\Validation\ValidationException;

/**
 * A shipping zone's methods (the method drawer of ecommerce-admin-livewire's
 * `Shipping\Index`): added, edited, moved up and down within the zone, and
 * deleted.
 *
 * A method's type is a `ShippingMethodTypeRegistry` type or a live-rate
 * provider (`provider:{key}`); its settings render from the
 * `shipping-method` config form, which the drawer loads from `config` (JSON)
 * whenever the type changes. Every action is authorized through the
 * method's zone (`update`), as in Livewire.
 *
 * @package    ArtisanPack_UI
 * @subpackage EcommerceAdminInertia
 *
 * @since      1.0.0
 */
class ShippingMethodsController extends Controller
{
    use AuthorizesEcommerce;

    /**
     * The config-form registry the method settings come from.
     *
     * @since 1.0.0
     *
     * @var string
     */
    public const CONFIG_REGISTRY = 'shipping-method';

    /**
     * The longest settings JSON a type without a config form takes.
     *
     * @since 1.0.0
     *
     * @var int
     */
    public const MAX_CONFIG_JSON = 20000;

    /**
     * A method type's settings form: empty for a new method or a changed
     * type, filled from the method (`method`) when it keeps its type.
     *
     * @since 1.0.0
     *
     * @param  Request  $request  The request: `key`, `method`.
     *
     * @return JsonResponse
     */
    public function config( Request $request ): JsonResponse
    {
        $method = $request->filled( 'method' ) ? $this->find( (string) $request->input( 'method' ) ) : null;

        if ( null === $method ) {
            $this->authorizeEcommerceAbility( 'shippingZone.update' );
        }

        $key = $request->input( 'key' );
        $key = is_string( $key ) ? mb_substr( trim( $key ), 0, 120 ) : '';

        $config = null !== $method && $key === (string) $method->key ? (array) $method->config : [];

        return new JsonResponse( [
            'configForm' => '' === $key ? null : ConfigForms::present( self::CONFIG_REGISTRY, $key, $config ),
        ] );
    }

    /**
     * Adds a method to a zone. A zone deleted meanwhile gets a warning.
     *
     * @since 1.0.0
     *
     * @param  SaveShippingMethodRequest  $request  The request.
     *
     * @return RedirectResponse
     */
    public function store( SaveShippingMethodRequest $request ): RedirectResponse
    {
        $zone = $request->zone();

        if ( null === $zone ) {
            Toasts::warning( __( 'This shipping zone was deleted.' ), __( 'Someone deleted it while you were editing, so your changes were not saved.' ) );

            return back( 303 );
        }

        $data             = $this->attributes( $request );
        $data['position'] = (int) ShippingMethod::query()->where( 'zone_id', $zone->id )->max( 'position' ) + 1;
        $method           = $zone->methods()->create( $data );

        Toasts::success( __( 'Shipping method ":name" saved.', [ 'name' => $method->label ] ) );

        return back( 303 );
    }

    /**
     * Updates a method. One deleted meanwhile (or whose zone was) is not
     * recreated.
     *
     * @since 1.0.0
     *
     * @param  SaveShippingMethodRequest  $request  The request.
     *
     * @return RedirectResponse
     */
    public function update( SaveShippingMethodRequest $request ): RedirectResponse
    {
        $method = $request->shippingMethod();

        if ( null === $method || null === $method->zone ) {
            Toasts::warning(
                null === $method ? __( 'This shipping method was deleted.' ) : __( 'This shipping zone was deleted.' ),
                __( 'Someone deleted it while you were editing, so your changes were not saved.' ),
            );

            return back( 303 );
        }

        $method->fill( $this->attributes( $request ) )->save();

        Toasts::success( __( 'Shipping method ":name" saved.', [ 'name' => $method->label ] ) );

        return back( 303 );
    }

    /**
     * Moves a method one place up (`direction` -1) or down (1) within its zone.
     *
     * @since 1.0.0
     *
     * @param  Request  $request  The request.
     * @param  string   $method   The method id.
     *
     * @return RedirectResponse
     */
    public function move( Request $request, string $method ): RedirectResponse
    {
        $model  = $this->find( $method );
        $offset = (int) $request->input( 'direction' );

        if ( null === $model || ! in_array( $offset, [ -1, 1 ], true ) ) {
            return back( 303 );
        }

        $siblings = ShippingMethod::query()
            ->where( 'zone_id', $model->zone_id )
            ->orderBy( 'position' )
            ->orderBy( 'id' )
            ->pluck( 'id' )
            ->map( static fn ( mixed $sibling ): int => (int) $sibling )
            ->all();

        $from = array_search( (int) $model->id, $siblings, true );
        $to   = false === $from ? false : $from + $offset;

        if ( false === $to || $to < 0 || $to >= count( $siblings ) ) {
            return back( 303 );
        }

        [ $siblings[ $from ], $siblings[ $to ] ] = [ $siblings[ $to ], $siblings[ $from ] ];

        DB::transaction( static function () use ( $siblings ): void {
            foreach ( $siblings as $position => $siblingId ) {
                ShippingMethod::query()->whereKey( $siblingId )->update( [ 'position' => $position ] );
            }
        } );

        return back( 303 );
    }

    /**
     * What the delete confirmation shows, with its action token.
     *
     * @since 1.0.0
     *
     * @param  string  $method  The method id.
     *
     * @return JsonResponse
     */
    public function deletion( string $method ): JsonResponse
    {
        $model = $this->find( $method );

        abort_if( null === $model, 404 );

        return new JsonResponse( ShippingPresenter::methodDeletion( $model ) );
    }

    /**
     * Deletes a method, once per action token.
     *
     * @since 1.0.0
     *
     * @param  Request  $request  The request: `token`.
     * @param  string   $method   The method id.
     *
     * @return RedirectResponse
     */
    public function destroy( Request $request, string $method ): RedirectResponse
    {
        $model = $this->find( $method );

        if ( null === $model ) {
            return back( 303 );
        }

        $name    = (string) $model->label;
        $deleted = ActionGuard::run( (string) $request->input( 'token' ), ShippingPresenter::TOKEN_CONTEXT, 'delete-method', static function () use ( $model ): bool {
            $model->delete();

            return true;
        }, $model );

        if ( true === $deleted ) {
            Toasts::success( __( 'Shipping method ":name" deleted.', [ 'name' => $name ] ) );
        }

        return back( 303 );
    }

    /**
     * The method attributes to write, with the type's settings validated.
     *
     * A type without a config form takes its settings as JSON text that
     * must decode to an object of at most {@see self::MAX_CONFIG_JSON}
     * characters; anything else is refused on `config` (L-C1).
     *
     * @since 1.0.0
     *
     * @param  SaveShippingMethodRequest  $request  The request.
     *
     * @throws ValidationException When the settings are invalid.
     *
     * @return array{key: string, label: string, tax_class_key: string|null, is_active: bool, config: array<string, mixed>}
     */
    private function attributes( SaveShippingMethodRequest $request ): array
    {
        $key = (string) $request->validated( 'key' );

        if ( ! app( ConfigFormRegistry::class )->has( self::CONFIG_REGISTRY, $key ) ) {
            $raw = $request->input( 'config' );

            Validator::make( [ 'config' => $raw ], [ 'config' => [ 'nullable', 'string', 'max:' . self::MAX_CONFIG_JSON ] ] )->validate();

            $decoded = is_string( $raw ) ? json_decode( $raw, true ) : null;

            if ( ! is_array( $decoded ) || ( array_is_list( $decoded ) && [] !== $decoded ) ) {
                throw ValidationException::withMessages( [ 'config' => __( 'The settings must be a JSON object.' ) ] );
            }
        }

        $classKey = $request->validated( 'tax_class_key' );

        return [
            'key'           => $key,
            'label'         => trim( (string) $request->validated( 'label' ) ),
            'tax_class_key' => is_string( $classKey ) && '' !== $classKey ? $classKey : null,
            'is_active'     => $request->boolean( 'is_active' ),
            'config'        => ConfigForms::validate( $request->all(), self::CONFIG_REGISTRY, $key ),
        ];
    }

    /**
     * A method the user may change (through its zone), or null when it's gone.
     *
     * A missing method is authorized by the `shippingZone.update` ability
     * alone, so the answer is the same 403 whether or not it exists.
     *
     * @since 1.0.0
     *
     * @param  string  $id  The method id.
     *
     * @return ShippingMethod|null
     */
    private function find( string $id ): ?ShippingMethod
    {
        $method = ShippingMethod::query()->with( 'zone' )->find( (int) $id );
        $zone   = $method?->zone;

        $zone instanceof ShippingZone
            ? $this->authorizeEcommerce( 'update', $zone )
            : $this->authorizeEcommerceAbility( 'shippingZone.update' );

        return $method;
    }
}
