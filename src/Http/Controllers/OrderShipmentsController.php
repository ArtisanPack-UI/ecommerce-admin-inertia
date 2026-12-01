<?php

/**
 * Order fulfillment panel controller.
 *
 * @package    ArtisanPack_UI
 * @subpackage EcommerceAdminInertia
 *
 * @since      1.0.0
 */

declare( strict_types=1 );

namespace ArtisanPackUI\EcommerceAdminInertia\Http\Controllers;

use ArtisanPackUI\Ecommerce\Models\Shipment;
use ArtisanPackUI\Ecommerce\Services\ShipmentService;
use ArtisanPackUI\Ecommerce\ValueObjects\ShippingLabel;
use ArtisanPackUI\Ecommerce\ValueObjects\TrackingStatus;
use ArtisanPackUI\EcommerceAdminInertia\Http\Requests\Orders\BuyShippingLabelRequest;
use ArtisanPackUI\EcommerceAdminInertia\Http\Requests\Orders\StoreShipmentRequest;
use ArtisanPackUI\EcommerceAdminInertia\Http\Requests\Orders\UpdateShipmentTrackingRequest;
use ArtisanPackUI\EcommerceAdminInertia\Inertia\Presenters\Orders\StatusPanelPresenter;
use ArtisanPackUI\EcommerceAdminInertia\Orders\Fulfillment;
use ArtisanPackUI\EcommerceAdminInertia\Support\ActionGuard;
use ArtisanPackUI\EcommerceAdminInertia\Support\NavBadges;
use ArtisanPackUI\EcommerceAdminInertia\Support\Toasts;
use Exception;
use Illuminate\Http\RedirectResponse;
use Illuminate\Routing\Controller;
use Illuminate\Validation\ValidationException;
use InvalidArgumentException;

/**
 * The fulfillment panel's writes (ecommerce-admin-livewire's
 * `Orders\FulfillmentPanel`): create a shipment, update its tracking, and
 * buy its label. All need `update` on the order.
 *
 * @package    ArtisanPack_UI
 * @subpackage EcommerceAdminInertia
 *
 * @since      1.0.0
 */
class OrderShipmentsController extends Controller
{
    /**
     * Creates a shipment of the chosen units, once per action token.
     *
     * @since 1.0.0
     *
     * @param  StoreShipmentRequest  $request  The request.
     *
     * @throws ValidationException When the order can't ship, nothing was chosen, or the engine refuses.
     *
     * @return RedirectResponse
     */
    public function store( StoreShipmentRequest $request ): RedirectResponse
    {
        $order  = $request->order();
        $reason = Fulfillment::unshippableReason( $order );

        if ( null !== $reason ) {
            throw ValidationException::withMessages( [ 'shipment' => $reason ] );
        }

        $remaining  = app( ShipmentService::class )->remainingQuantities( $order );
        $quantities = [];

        foreach ( (array) $request->input( 'quantities', [] ) as $id => $quantity ) {
            if ( array_key_exists( (int) $id, $remaining ) && is_numeric( $quantity ) && (int) $quantity > 0 ) {
                $quantities[ (int) $id ] = (int) $quantity;
            }
        }

        if ( [] === $quantities ) {
            throw ValidationException::withMessages( [ 'quantities' => __( 'Choose at least one item to ship.' ) ] );
        }

        $attributes = array_filter( [
            'carrier'         => trim( (string) $request->validated( 'carrier' ) ),
            'service'         => trim( (string) $request->validated( 'service' ) ),
            'tracking_number' => trim( (string) $request->validated( 'tracking_number' ) ),
            'tracking_url'    => trim( (string) $request->validated( 'tracking_url' ) ),
        ], static fn ( string $value ): bool => '' !== $value );

        $method = (string) $request->validated( 'method' );

        try {
            $shipment = ActionGuard::run(
                (string) $request->validated( 'token' ),
                StatusPanelPresenter::TOKEN_CONTEXT,
                'shipment',
                static fn (): Shipment => app( ShipmentService::class )->create( $order, $method, $quantities, $attributes ),
                $order,
            );
        } catch ( InvalidArgumentException $exception ) {
            throw ValidationException::withMessages( [ 'shipment' => $exception->getMessage() ] );
        }

        if ( ! $shipment instanceof Shipment ) {
            return back( 303 );
        }

        NavBadges::flush();
        Toasts::success( trans_choice( 'Shipment created with :count unit.|Shipment created with :count units.', array_sum( $quantities ), [ 'count' => array_sum( $quantities ) ] ) );

        return back( 303 );
    }

    /**
     * Updates a shipment's status and tracking.
     *
     * @since 1.0.0
     *
     * @param  UpdateShipmentTrackingRequest  $request   The request.
     * @param  string                         $order     The order id.
     * @param  string                         $shipment  The shipment id.
     *
     * @throws ValidationException When the engine refuses the status.
     *
     * @return RedirectResponse
     */
    public function tracking( UpdateShipmentTrackingRequest $request, string $order, string $shipment ): RedirectResponse
    {
        $model = Fulfillment::shipment( $request->order(), (int) $shipment );

        if ( null === $model ) {
            Toasts::error( __( 'That shipment is not on this order.' ) );

            return back( 303 );
        }

        try {
            app( ShipmentService::class )->updateTracking( $model, new TrackingStatus(
                (string) $request->validated( 'status' ),
                null,
                null,
                trim( (string) $request->validated( 'tracking_number' ) ),
                trim( (string) $request->validated( 'tracking_url' ) ),
            ) );
        } catch ( InvalidArgumentException $exception ) {
            throw ValidationException::withMessages( [ 'status' => $exception->getMessage() ] );
        }

        NavBadges::flush();
        Toasts::success( __( 'Tracking updated.' ) );

        return back( 303 );
    }

    /**
     * Buys a label for a shipment from a label provider, once per action token.
     *
     * @since 1.0.0
     *
     * @param  BuyShippingLabelRequest  $request   The request.
     * @param  string                   $order     The order id.
     * @param  string                   $shipment  The shipment id.
     *
     * @throws ValidationException When the chosen provider isn't installed.
     *
     * @return RedirectResponse
     */
    public function label( BuyShippingLabelRequest $request, string $order, string $shipment ): RedirectResponse
    {
        $providers = Fulfillment::labelProviders();
        $model     = Fulfillment::shipment( $request->order(), (int) $shipment );

        if ( [] === $providers ) {
            Toasts::error( __( 'No shipping label provider is installed.' ) );

            return back( 303 );
        }

        if ( null === $model ) {
            Toasts::error( __( 'That shipment is not on this order.' ) );

            return back( 303 );
        }

        if ( null !== $model->label_id ) {
            Toasts::error( __( 'This shipment already has a label.' ) );

            return back( 303 );
        }

        $chosen   = $request->validated( 'provider' );
        $provider = is_string( $chosen ) && '' !== $chosen ? $chosen : (string) array_key_first( $providers );

        if ( ! array_key_exists( $provider, $providers ) ) {
            throw ValidationException::withMessages( [ 'provider' => __( 'Choose a label provider.' ) ] );
        }

        try {
            $label = ActionGuard::run(
                (string) $request->validated( 'token' ),
                StatusPanelPresenter::TOKEN_CONTEXT,
                'label',
                static fn (): ShippingLabel => app( ShipmentService::class )->buyLabel( $model, $provider ),
                $model,
            );
        } catch ( Exception $exception ) {
            Toasts::error( __( 'The label could not be bought.' ), $exception->getMessage() );

            return back( 303 );
        }

        if ( ! $label instanceof ShippingLabel ) {
            return back( 303 );
        }

        Toasts::success(
            __( 'Label bought.' ),
            null === $label->trackingNumber ? null : __( 'Tracking number :number.', [ 'number' => $label->trackingNumber ] ),
        );

        return back( 303 );
    }
}
