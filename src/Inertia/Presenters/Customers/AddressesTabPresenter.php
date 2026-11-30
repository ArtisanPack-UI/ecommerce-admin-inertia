<?php

/**
 * Customer addresses tab presenter.
 *
 * @package    ArtisanPack_UI
 * @subpackage EcommerceAdminInertia
 *
 * @since      1.0.0
 */

declare( strict_types=1 );

namespace ArtisanPackUI\EcommerceAdminInertia\Inertia\Presenters\Customers;

use ArtisanPackUI\Ecommerce\Models\Customer;
use ArtisanPackUI\Ecommerce\Models\CustomerAddress;
use ArtisanPackUI\EcommerceAdminInertia\Inertia\Presenters\AddressPresenter;
use ArtisanPackUI\EcommerceAdminInertia\Support\ActionGuard;
use ArtisanPackUI\EcommerceAdminInertia\Support\AdminRoutes;
use Illuminate\Contracts\Auth\Authenticatable;
use Illuminate\Support\Facades\Gate;

/**
 * The customer page's Addresses tab (ecommerce-admin-livewire's
 * `Customers\AddressesTab`): the saved addresses, defaults first, with
 * their default-shipping and default-billing flags.
 *
 * With `customer.update` the tab can add (`POST urls.store`), edit
 * (`PATCH` an address's `urls.update`), make an address the default for
 * shipping or billing (`POST urls.default` with `kind`) and delete it
 * (`DELETE urls.destroy` with `deleteToken`, after asking). Each write sends
 * the user back to the page. The form posts `label`, `is_default_shipping`,
 * `is_default_billing` and the {@see AddressPresenter::FIELDS}.
 *
 * @package    ArtisanPack_UI
 * @subpackage EcommerceAdminInertia
 *
 * @since      1.0.0
 */
final class AddressesTabPresenter
{
    /**
     * The tab's props, or null for a user who may not view the customer.
     *
     * @since 1.0.0
     *
     * @param  Customer              $customer  The customer.
     * @param  Authenticatable|null  $user      The current user.
     *
     * @return array<string, mixed>|null
     */
    public static function present( Customer $customer, ?Authenticatable $user ): ?array
    {
        $gate = Gate::forUser( $user );

        if ( ! $gate->allows( 'view', $customer ) ) {
            return null;
        }

        $canUpdate = $gate->allows( 'update', $customer );
        $addresses = CustomerAddress::query()
            ->where( 'customer_id', $customer->id )
            ->orderByDesc( 'is_default_shipping' )
            ->orderByDesc( 'is_default_billing' )
            ->orderBy( 'id' )
            ->get();

        return [
            'canUpdate'   => $canUpdate,
            'addresses'   => $addresses->map( static fn ( CustomerAddress $address ): array => self::address( $customer, $address, $canUpdate ) )->values()->all(),
            'form'        => $canUpdate ? AddressPresenter::form() : null,
            'empty'       => self::emptyAddress(),
            'deleteToken' => $canUpdate && $addresses->isNotEmpty() ? ActionGuard::issue( CustomerPresenter::TOKEN_CONTEXT, 'delete-address', $customer ) : null,
            'urls'        => [
                'store' => $canUpdate && AdminRoutes::has( 'customers.addresses.store' ) ? AdminRoutes::url( 'customers.addresses.store', [ 'customer' => $customer->getKey() ] ) : null,
            ],
        ];
    }

    /**
     * The form's starting state.
     *
     * @since 1.0.0
     *
     * @return array<string, bool|string>
     */
    public static function emptyAddress(): array
    {
        return [ 'label' => '', 'is_default_shipping' => false, 'is_default_billing' => false ] + array_fill_keys( AddressPresenter::FIELDS, '' );
    }

    /**
     * One saved address.
     *
     * @since 1.0.0
     *
     * @param  Customer         $customer   The customer.
     * @param  CustomerAddress  $address    The address.
     * @param  bool             $canUpdate  Whether the user may change it.
     *
     * @return array<string, mixed>
     */
    private static function address( Customer $customer, CustomerAddress $address, bool $canUpdate ): array
    {
        $label = trim( (string) $address->label );
        $line  = trim( (string) $address->address1 );
        $keys  = [ 'customer' => $customer->getKey(), 'address' => $address->getKey() ];

        return [
            'id'                => (int) $address->id,
            'title'             => '' !== $label ? $label : ( '' !== $line ? $line : __( 'Address' ) ),
            'isDefaultShipping' => (bool) $address->is_default_shipping,
            'isDefaultBilling'  => (bool) $address->is_default_billing,
            'address'           => AddressPresenter::present( $address->only( AddressPresenter::FIELDS ) ),
            'values'            => [
                ...array_map(
                    static fn ( mixed $value ): string => is_scalar( $value ) ? (string) $value : '',
                    $address->only( [ 'label', ...AddressPresenter::FIELDS ] ),
                ),
                'is_default_shipping' => (bool) $address->is_default_shipping,
                'is_default_billing'  => (bool) $address->is_default_billing,
            ],
            'urls'              => $canUpdate ? [
                'update'  => AdminRoutes::url( 'customers.addresses.update', $keys ),
                'default' => AdminRoutes::url( 'customers.addresses.default', $keys ),
                'destroy' => AdminRoutes::url( 'customers.addresses.destroy', $keys ),
            ] : null,
        ];
    }
}
