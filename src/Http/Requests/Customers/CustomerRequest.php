<?php

/**
 * Customer write request.
 *
 * @package    ArtisanPack_UI
 * @subpackage EcommerceAdminInertia
 *
 * @since      1.0.0
 */

declare( strict_types=1 );

namespace ArtisanPackUI\EcommerceAdminInertia\Http\Requests\Customers;

use ArtisanPackUI\Ecommerce\Models\Customer;
use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Support\Facades\Gate;
use Symfony\Component\HttpKernel\Exception\NotFoundHttpException;

/**
 * A write on one customer (`{customer}` in the route).
 *
 * Authorizes before validating, as the Livewire screens did: the user must
 * be able to view the customer and hold the request's {@see self::ability()}.
 * Anyone else gets a 403, whatever they sent.
 *
 * @package    ArtisanPack_UI
 * @subpackage EcommerceAdminInertia
 *
 * @since      1.0.0
 */
abstract class CustomerRequest extends FormRequest
{
    /**
     * The customer, once loaded.
     *
     * @since 1.0.0
     *
     * @var Customer|null
     */
    private ?Customer $loadedCustomer = null;

    /**
     * The customer the request writes to.
     *
     * @since 1.0.0
     *
     * @return Customer
     */
    public function customer(): Customer
    {
        if ( null !== $this->loadedCustomer ) {
            return $this->loadedCustomer;
        }

        $customer = Customer::query()->find( (int) $this->route( 'customer' ) );

        // A missing customer answers 404 only to users who may list
        // customers, so others can't probe which ids exist.
        if ( null === $customer ) {
            if ( ! Gate::forUser( $this->user() )->allows( 'viewAny', Customer::class ) ) {
                $this->failedAuthorization();
            }

            throw new NotFoundHttpException();
        }

        return $this->loadedCustomer = $customer;
    }

    /**
     * Whether the user may view the customer and do the request's ability.
     *
     * @since 1.0.0
     *
     * @return bool
     */
    public function authorize(): bool
    {
        $gate = Gate::forUser( $this->user() );

        return $gate->allows( 'view', $this->customer() ) && $gate->allows( $this->ability(), $this->customer() );
    }

    /**
     * The validation rules. Subclasses add theirs.
     *
     * @since 1.0.0
     *
     * @return array<string, mixed>
     */
    public function rules(): array
    {
        return [];
    }

    /**
     * The customer policy ability the request needs, besides `view`.
     *
     * @since 1.0.0
     *
     * @return string
     */
    protected function ability(): string
    {
        return 'update';
    }

    /**
     * Answers 403 with the admin's message.
     *
     * @since 1.0.0
     *
     * @throws AuthorizationException Always.
     *
     * @return void
     */
    protected function failedAuthorization(): void
    {
        throw new AuthorizationException( __( 'You are not allowed to do that.' ) );
    }

    /**
     * Trims the given string inputs.
     *
     * @since 1.0.0
     *
     * @param  array<int, string>  $keys  The input keys.
     *
     * @return void
     */
    protected function trimInputs( array $keys ): void
    {
        $trimmed = [];

        foreach ( $keys as $key ) {
            $value = $this->input( $key );

            if ( is_string( $value ) ) {
                $trimmed[ $key ] = trim( $value );
            }
        }

        $this->merge( $trimmed );
    }
}
