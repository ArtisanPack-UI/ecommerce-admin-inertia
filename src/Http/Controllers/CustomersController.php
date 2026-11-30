<?php

/**
 * Customers list and detail controller.
 *
 * @package    ArtisanPack_UI
 * @subpackage EcommerceAdminInertia
 *
 * @since      1.0.0
 */

declare( strict_types=1 );

namespace ArtisanPackUI\EcommerceAdminInertia\Http\Controllers;

use ArtisanPackUI\Ecommerce\Models\Customer;
use ArtisanPackUI\Ecommerce\Services\CustomerService;
use ArtisanPackUI\EcommerceAdminInertia\Http\Controllers\Concerns\AuthorizesEcommerce;
use ArtisanPackUI\EcommerceAdminInertia\Http\Controllers\Concerns\HandlesResourceTable;
use ArtisanPackUI\EcommerceAdminInertia\Http\Requests\Customers\DeleteCustomerRequest;
use ArtisanPackUI\EcommerceAdminInertia\Http\Requests\Customers\UpdateCustomerRequest;
use ArtisanPackUI\EcommerceAdminInertia\Inertia\Pages;
use ArtisanPackUI\EcommerceAdminInertia\Inertia\Presenters\Customers\CustomerPresenter;
use ArtisanPackUI\EcommerceAdminInertia\Support\ActionGuard;
use ArtisanPackUI\EcommerceAdminInertia\Support\AdminRoutes;
use ArtisanPackUI\EcommerceAdminInertia\Support\NavBadges;
use ArtisanPackUI\EcommerceAdminInertia\Support\Toasts;
use ArtisanPackUI\EcommerceAdminInertia\Tables\CustomersTable;
use ArtisanPackUI\EcommerceAdminInertia\Tables\ResourceTable;
use ArtisanPackUI\EcommerceAdminInertia\Tables\TableState;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Routing\Controller;
use Illuminate\Validation\ValidationException;
use Inertia\Inertia;
use Inertia\Response;

/**
 * The customers list (`EcommerceAdmin/Customers/Index`), a customer's page
 * (`EcommerceAdmin/Customers/Show`), and the page's details edit and
 * delete-and-anonymize.
 *
 * @package    ArtisanPack_UI
 * @subpackage EcommerceAdminInertia
 *
 * @since      1.0.0
 */
class CustomersController extends Controller
{
    use AuthorizesEcommerce;
    use HandlesResourceTable;

    /**
     * The customers list.
     *
     * @since 1.0.0
     *
     * @param  Request  $request  The request.
     *
     * @return Response
     */
    public function index( Request $request ): Response
    {
        $this->authorizeEcommerce( 'viewAny', Customer::class );

        return Inertia::render( Pages::CUSTOMERS_INDEX, [
            'table' => $this->resourceTable( $request )->props( TableState::fromRequest( $request ) ),
        ] );
    }

    /**
     * A customer's page, on the tab the `tab` query parameter names.
     *
     * A missing customer is a 404 only for users who may list customers;
     * anyone else gets a 403, so ids can't be probed.
     *
     * @since 1.0.0
     *
     * @param  Request  $request   The request.
     * @param  string   $customer  The customer id.
     *
     * @return Response
     */
    public function show( Request $request, string $customer ): Response
    {
        $model = Customer::query()->find( (int) $customer );

        if ( null === $model ) {
            $this->authorizeEcommerce( 'viewAny', Customer::class );

            abort( 404 );
        }

        $this->authorizeEcommerce( 'view', $model );

        $tab = $request->query( 'tab' );

        return Inertia::render( Pages::CUSTOMERS_SHOW, ( new CustomerPresenter( $model, $request->user(), is_string( $tab ) ? $tab : '' ) )->props() );
    }

    /**
     * Saves the name, phone, and marketing consent.
     *
     * The engine locks the row, stamps or clears the consent time, and fires
     * `ap.ecommerce.customer.updated` after commit for satellites and
     * webhooks.
     *
     * @since 1.0.0
     *
     * @param  UpdateCustomerRequest  $request  The request.
     *
     * @return RedirectResponse
     */
    public function update( UpdateCustomerRequest $request ): RedirectResponse
    {
        // Only the fields sent change, so a partial PATCH can't clear the
        // name or withdraw marketing consent by leaving them out.
        $profile = [];

        foreach ( $request->validated() as $field => $value ) {
            $profile[ $field ] = 'accepts_marketing' === $field ? (bool) $value : (string) ( $value ?? '' );
        }

        app( CustomerService::class )->updateProfile( $request->customer(), $profile );

        Toasts::success( __( 'Customer saved.' ) );

        return back( 303 );
    }

    /**
     * Deletes and anonymizes the customer (plan §19.6), once per action
     * token, then returns to the list.
     *
     * @since 1.0.0
     *
     * @param  DeleteCustomerRequest  $request  The request.
     *
     * @throws ValidationException When the typed email doesn't match.
     *
     * @return RedirectResponse
     */
    public function destroy( DeleteCustomerRequest $request ): RedirectResponse
    {
        $customer = $request->customer();

        if ( ! $request->confirmationMatches() ) {
            throw ValidationException::withMessages( [ 'confirmation' => __( 'Type the customer\'s email exactly to confirm.' ) ] );
        }

        $deleted = ActionGuard::run(
            (string) $request->validated( 'token' ),
            CustomerPresenter::TOKEN_CONTEXT,
            'delete',
            function () use ( $customer ): bool {
                app( CustomerService::class )->delete( $customer, $this->actorId() );

                return true;
            },
            $customer,
        );

        if ( true !== $deleted ) {
            return back( 303 );
        }

        NavBadges::flush();
        Toasts::success( __( 'Customer deleted. Their orders were kept and anonymized.' ) );

        return AdminRoutes::has( 'customers.index' ) ? redirect( AdminRoutes::url( 'customers.index' ), 303 ) : back( 303 );
    }

    /**
     * The customers table.
     *
     * @since 1.0.0
     *
     * @param  Request  $request  The request.
     *
     * @return ResourceTable
     */
    protected function resourceTable( Request $request ): ResourceTable
    {
        return new CustomersTable();
    }
}
