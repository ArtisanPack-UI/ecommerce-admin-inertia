<?php

/**
 * Customer addresses controller.
 *
 * @package    ArtisanPack_UI
 * @subpackage EcommerceAdminInertia
 *
 * @since      1.0.0
 */

declare( strict_types=1 );

namespace ArtisanPackUI\EcommerceAdminInertia\Http\Controllers;

use ArtisanPackUI\Ecommerce\Exceptions\CustomerWriteException;
use ArtisanPackUI\Ecommerce\Models\Customer;
use ArtisanPackUI\Ecommerce\Models\CustomerAddress;
use ArtisanPackUI\Ecommerce\Services\CustomerAddressService;
use ArtisanPackUI\EcommerceAdminInertia\Http\Controllers\Concerns\AuthorizesEcommerce;
use ArtisanPackUI\EcommerceAdminInertia\Http\Requests\Customers\DeleteCustomerAddressRequest;
use ArtisanPackUI\EcommerceAdminInertia\Http\Requests\Customers\MakeDefaultAddressRequest;
use ArtisanPackUI\EcommerceAdminInertia\Http\Requests\Customers\SaveCustomerAddressRequest;
use ArtisanPackUI\EcommerceAdminInertia\Inertia\Presenters\Customers\AddressesTabPresenter;
use ArtisanPackUI\EcommerceAdminInertia\Inertia\Presenters\Customers\CustomerPresenter;
use ArtisanPackUI\EcommerceAdminInertia\Support\ActionGuard;
use ArtisanPackUI\EcommerceAdminInertia\Support\Toasts;
use Illuminate\Http\RedirectResponse;
use Illuminate\Routing\Controller;
use Illuminate\Validation\ValidationException;

/**
 * The customer page's Addresses tab writes: add, edit, make default and
 * delete. Each needs `update` on the customer and sends the user back.
 *
 * Writes go through the engine's `CustomerAddressService`, which keeps one
 * default of each kind per customer and records the change in the
 * customer's activity. An address of another customer, or one deleted
 * meanwhile, is "no longer there". Deleting needs the tab's one-time token.
 *
 * @package    ArtisanPack_UI
 * @subpackage EcommerceAdminInertia
 *
 * @since      1.0.0
 */
class CustomerAddressesController extends Controller
{
    use AuthorizesEcommerce;

    /**
     * Adds an address.
     *
     * @since 1.0.0
     *
     * @param  SaveCustomerAddressRequest  $request  The request.
     *
     * @throws ValidationException When the engine refuses the address.
     *
     * @return RedirectResponse
     */
    public function store( SaveCustomerAddressRequest $request ): RedirectResponse
    {
        $this->write( fn () => app( CustomerAddressService::class )->create( $request->customer(), $request->addressAttributes(), $this->actorId() ) );

        Toasts::success( __( 'Address added.' ) );

        return back( 303 );
    }

    /**
     * Saves an edited address.
     *
     * @since 1.0.0
     *
     * @param  SaveCustomerAddressRequest  $request  The request.
     * @param  string                      $customer  The customer id.
     * @param  string                      $address  The address id.
     *
     * @throws ValidationException When the engine refuses the address.
     *
     * @return RedirectResponse
     */
    public function update( SaveCustomerAddressRequest $request, string $customer, string $address ): RedirectResponse
    {
        $model = self::find( $request->customer(), $address );

        if ( null === $model ) {
            return self::gone();
        }

        $this->write( fn () => app( CustomerAddressService::class )->update( $model, $request->addressAttributes(), $this->actorId() ) );

        Toasts::success( __( 'Address saved.' ) );

        return back( 303 );
    }

    /**
     * Makes an address the default shipping or billing address.
     *
     * @since 1.0.0
     *
     * @param  MakeDefaultAddressRequest  $request   The request.
     * @param  string                     $customer  The customer id.
     * @param  string                     $address   The address id.
     *
     * @return RedirectResponse
     */
    public function makeDefault( MakeDefaultAddressRequest $request, string $customer, string $address ): RedirectResponse
    {
        $model = self::find( $request->customer(), $address );

        if ( null === $model ) {
            return self::gone();
        }

        $kind = (string) $request->validated( 'kind' );

        try {
            app( CustomerAddressService::class )->update( $model, [ 'is_default_' . $kind => true ], $this->actorId() );
        } catch ( CustomerWriteException $exception ) {
            Toasts::error( __( 'The address could not be updated.' ), (string) ( $exception->errors[0]['message'] ?? $exception->getMessage() ) );

            return back( 303 );
        }

        Toasts::success( 'shipping' === $kind ? __( 'Default shipping address set.' ) : __( 'Default billing address set.' ) );

        return back( 303 );
    }

    /**
     * Deletes an address, once per action token.
     *
     * @since 1.0.0
     *
     * @param  DeleteCustomerAddressRequest  $request   The request.
     * @param  string                        $customer  The customer id.
     * @param  string                        $address   The address id.
     *
     * @return RedirectResponse
     */
    public function destroy( DeleteCustomerAddressRequest $request, string $customer, string $address ): RedirectResponse
    {
        $model = self::find( $request->customer(), $address );

        if ( null === $model ) {
            return self::gone();
        }

        $deleted = ActionGuard::run(
            (string) $request->validated( 'token' ),
            CustomerPresenter::TOKEN_CONTEXT,
            'delete-address',
            function () use ( $model ): bool {
                app( CustomerAddressService::class )->delete( $model, $this->actorId() );

                return true;
            },
            $request->customer(),
        );

        if ( true === $deleted ) {
            Toasts::success( __( 'Address deleted.' ) );
        }

        return back( 303 );
    }

    /**
     * Runs an address write, turning the engine's refusal into field errors.
     *
     * @since 1.0.0
     *
     * @param  callable(): mixed  $write  The write.
     *
     * @throws ValidationException When the engine refuses the address.
     *
     * @return void
     */
    private function write( callable $write ): void
    {
        try {
            $write();
        } catch ( CustomerWriteException $exception ) {
            $fields   = array_keys( AddressesTabPresenter::emptyAddress() );
            $messages = [];

            foreach ( $exception->errors as $error ) {
                $field = (string) ( $error['field'] ?? '' );

                $messages[ in_array( $field, $fields, true ) ? $field : 'address' ][] = (string) $error['message'];
            }

            throw ValidationException::withMessages( [] === $messages ? [ 'address' => $exception->getMessage() ] : $messages );
        }
    }

    /**
     * One of the customer's addresses.
     *
     * @since 1.0.0
     *
     * @param  Customer  $customer   The customer.
     * @param  string    $addressId  The address id.
     *
     * @return CustomerAddress|null
     */
    private static function find( Customer $customer, string $addressId ): ?CustomerAddress
    {
        return CustomerAddress::query()->where( 'customer_id', $customer->id )->find( (int) $addressId );
    }

    /**
     * Warns that the address is gone and sends the user back.
     *
     * @since 1.0.0
     *
     * @return RedirectResponse
     */
    private static function gone(): RedirectResponse
    {
        Toasts::warning( __( 'That address no longer exists.' ) );

        return back( 303 );
    }
}
