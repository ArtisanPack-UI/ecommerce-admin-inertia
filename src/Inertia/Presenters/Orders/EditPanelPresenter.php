<?php

/**
 * Order edit panel props.
 *
 * @package    ArtisanPack_UI
 * @subpackage EcommerceAdminInertia
 *
 * @since      1.0.0
 */

declare( strict_types=1 );

namespace ArtisanPackUI\EcommerceAdminInertia\Inertia\Presenters\Orders;

use ArtisanPackUI\Ecommerce\Models\Order;
use ArtisanPackUI\Ecommerce\Models\OrderEdit;
use ArtisanPackUI\Ecommerce\Support\LocalizedDate;
use ArtisanPackUI\EcommerceAdminInertia\Orders\OrderEdits;
use ArtisanPackUI\EcommerceAdminInertia\Support\ActionGuard;
use ArtisanPackUI\EcommerceAdminInertia\Support\AdminRoutes;
use ArtisanPackUI\EcommerceAdminInertia\Support\Authorization;
use ArtisanPackUI\EcommerceAdminInertia\Support\OrderItems;
use ArtisanPackUI\EcommerceAdminInertia\Support\Pickers;
use ArtisanPackUI\EcommerceAdminInertia\Support\ShippingMethods;
use ArtisanPackUI\EcommerceAdminInertia\Support\UserNames;
use Illuminate\Contracts\Auth\Authenticatable;
use Illuminate\Support\Facades\Gate;

/**
 * Builds the edit panel's props (ecommerce-admin-livewire's
 * `Orders\EditPanel`): the edit history with the roll-back of the latest
 * edit, and, when the order can be edited, the editor's starting draft and
 * options.
 *
 * The client keeps the draft, asks `urls.product` for a product's variants
 * and a priced line, `urls.preview` for the changes and new totals (it
 * returns `{ preview }` with a `hash`), and posts the draft with the
 * preview's `hash`, a reason and `editToken` to `urls.apply`.
 *
 * @package    ArtisanPack_UI
 * @subpackage EcommerceAdminInertia
 *
 * @since      1.0.0
 */
final class EditPanelPresenter
{
    /**
     * The panel's props.
     *
     * @since 1.0.0
     *
     * @param  Order                 $order  The order.
     * @param  Authenticatable|null  $user   The current user.
     *
     * @return array<string, mixed>
     */
    public static function present( Order $order, ?Authenticatable $user ): array
    {
        $order->load( 'items' );

        $edits     = OrderEdit::query()->where( 'order_id', $order->id )->orderByDesc( 'id' )->get();
        $blocked   = OrderEdits::blockedReason( $order );
        $started   = OrderEdits::fulfillmentStarted( $order );
        $canEdit   = self::canEdit( $order, $user );
        $actors    = UserNames::for( $edits->pluck( 'actor_user_id' )->all() );
        $currency  = (string) $order->currency;
        $latestId  = (int) $edits->first()?->id;
        $orderKey  = [ 'order' => $order->getKey() ];

        return [
            'blockedReason'      => $blocked,
            'canEdit'            => $canEdit,
            'fulfillmentStarted' => $started,
            'edits'              => $edits->map( static function ( OrderEdit $edit ) use ( $order, $actors, $currency, $canEdit, $latestId, $orderKey ): array {
                $canRollback = $canEdit && (int) $edit->id === $latestId;

                return [
                    'id'            => (int) $edit->id,
                    'label'         => __( 'Edit #:id', [ 'id' => $edit->id ] ),
                    'actor'         => UserNames::label( null === $edit->actor_user_id ? null : (int) $edit->actor_user_id, $actors ),
                    'date'          => null === $edit->created_at ? null : [ 'iso' => $edit->created_at->toIso8601String(), 'label' => LocalizedDate::format( $edit->created_at ) ],
                    'reason'        => filled( $edit->reason ) ? (string) $edit->reason : null,
                    'lines'         => OrderEdits::describeDiff( (array) $edit->diff, OrderItems::names( $order, (array) $edit->pre_edit_snapshot ), $currency ),
                    'canRollback'   => $canRollback,
                    'rollbackTitle' => __( 'Roll back edit #:id?', [ 'id' => $edit->id ] ),
                    'rollbackToken' => $canRollback ? ActionGuard::issue( StatusPanelPresenter::TOKEN_CONTEXT, 'rollback', $edit ) : null,
                    'rollbackUrl'   => $canRollback ? AdminRoutes::url( 'orders.edits.rollback', $orderKey + [ 'edit' => $edit->id ] ) : null,
                ];
            } )->values()->all(),
            'editor'             => $canEdit ? [
                'title'          => __( 'Edit order #:number', [ 'number' => $order->order_number ] ),
                'currency'       => $currency,
                'draft'          => OrderEdits::draft( $order ),
                'itemNames'      => (object) array_map( 'strval', OrderItems::names( $order ) ),
                'variantOptions' => (object) OrderEdits::variantOptions( $order ),
                'methodOptions'  => array_map( static fn ( array $option ): array => [ 'value' => $option['id'], 'label' => $option['name'] ], ShippingMethods::options( $order->shipping_method_key ) ),
                'productPicker'  => Pickers::field( 'product' ),
                'editToken'      => ActionGuard::issue( StatusPanelPresenter::TOKEN_CONTEXT, 'edit', $order ),
                'urls'           => [
                    'product' => AdminRoutes::url( 'orders.edits.product', $orderKey ),
                    'preview' => AdminRoutes::url( 'orders.edits.preview', $orderKey ),
                    'apply'   => AdminRoutes::url( 'orders.edits.store', $orderKey ),
                ],
            ] : null,
        ];
    }

    /**
     * Whether the user may edit the order now.
     *
     * @since 1.0.0
     *
     * @param  Order                 $order  The order.
     * @param  Authenticatable|null  $user   The user.
     *
     * @return bool
     */
    public static function canEdit( Order $order, ?Authenticatable $user ): bool
    {
        return null === OrderEdits::blockedReason( $order )
            && Gate::forUser( $user )->allows( 'update', $order )
            && ( ! OrderEdits::fulfillmentStarted( $order ) || Authorization::allows( $user, 'order.edit-fulfilled', $order ) );
    }
}
