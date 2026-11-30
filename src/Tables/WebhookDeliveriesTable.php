<?php

/**
 * Webhook deliveries table.
 *
 * @package    ArtisanPack_UI
 * @subpackage EcommerceAdminInertia
 *
 * @since      1.0.0
 */

declare( strict_types=1 );

namespace ArtisanPackUI\EcommerceAdminInertia\Tables;

use ArtisanPackUI\Ecommerce\Models\WebhookDelivery;
use ArtisanPackUI\EcommerceAdminInertia\Inertia\Presenters\WebhooksPresenter;
use ArtisanPackUI\EcommerceAdminInertia\Queries\ResourceQuery;
use ArtisanPackUI\EcommerceAdminInertia\Queries\WebhookDeliveriesQuery;
use ArtisanPackUI\EcommerceAdminInertia\Support\AdminRoutes;
use ArtisanPackUI\EcommerceAdminInertia\Support\Webhooks;
use Illuminate\Database\Eloquent\Model;

/**
 * One subscription's deliveries log (spec §7.8): event, status, attempts,
 * next retry and created, newest first, filterable by event and status, with
 * Export. Delivered at stays in the CSV and the drawer, not the grid.
 *
 * Its bulk and export routes are nested under the subscription
 * (`webhooks/{subscription}/deliveries/bulk` and `.../export`), so the
 * table builds their URLs itself.
 *
 * @package    ArtisanPack_UI
 * @subpackage EcommerceAdminInertia
 *
 * @since      1.0.0
 */
class WebhookDeliveriesTable extends ResourceTable
{
    /**
     * Creates the table.
     *
     * @since 1.0.0
     *
     * @param  int  $subscriptionId  The subscription whose deliveries are listed.
     */
    public function __construct( private readonly int $subscriptionId )
    {
    }

    /**
     * The screen key.
     *
     * @since 1.0.0
     *
     * @return string
     */
    public function screen(): string
    {
        return 'webhook-deliveries';
    }

    /**
     * The table prop, with the nested bulk and export URLs.
     *
     * @since 1.0.0
     *
     * @param  TableState  $state  The requested state.
     *
     * @return array<string, mixed>
     */
    public function props( TableState $state ): array
    {
        $props         = parent::props( $state );
        $parameters    = [ 'subscription' => $this->subscriptionId ];
        $props['urls'] = [
            'bulk'   => AdminRoutes::has( 'webhooks.deliveries.bulk' ) ? AdminRoutes::url( 'webhooks.deliveries.bulk', $parameters ) : null,
            'export' => AdminRoutes::has( 'webhooks.deliveries.export' ) ? AdminRoutes::url( 'webhooks.deliveries.export', $parameters ) : null,
        ];

        return $props;
    }

    /**
     * The query.
     *
     * @since 1.0.0
     *
     * @return ResourceQuery
     */
    protected function query(): ResourceQuery
    {
        return new WebhookDeliveriesQuery( $this->subscriptionId );
    }

    /**
     * The ability that opens the table. Webhook subscriptions have no `view`
     * ability; the screen uses `viewAny`.
     *
     * @since 1.0.0
     *
     * @return string
     */
    protected function ability(): string
    {
        return 'webhookSubscription.viewAny';
    }

    /**
     * The caption.
     *
     * @since 1.0.0
     *
     * @return string
     */
    protected function caption(): string
    {
        return __( 'Deliveries' );
    }

    /**
     * A row's name: "Delivery :id (:event)".
     *
     * @since 1.0.0
     *
     * @param  Model  $row  The delivery.
     *
     * @return string
     */
    protected function rowLabel( Model $row ): string
    {
        return __( 'Delivery :id (:event)', [ 'id' => $row->getKey(), 'event' => (string) $row->getAttribute( 'event' ) ] );
    }

    /**
     * The scope of the bulk actions' tokens: the subscription.
     *
     * @since 1.0.0
     *
     * @param  string  $key  The action key.
     *
     * @return mixed
     */
    protected function bulkActionTokenSubject( string $key ): mixed
    {
        return $this->subscriptionId;
    }

    /**
     * The columns.
     *
     * @since 1.0.0
     *
     * @return array<int, array<string, mixed>>
     */
    protected function columns(): array
    {
        $subscriptionId = $this->subscriptionId;

        return [
            [
                'key'    => 'event',
                'label'  => __( 'Event' ),
                'value'  => static fn ( WebhookDelivery $delivery ): string => (string) $delivery->event,
                'export' => static fn ( WebhookDelivery $delivery ): string => (string) $delivery->event,
            ],
            [
                'key'       => 'status',
                'label'     => __( 'Status' ),
                'component' => 'webhookDeliveryStatus',
                'value'     => static fn ( WebhookDelivery $delivery ): array => WebhooksPresenter::deliveryStatus( $delivery ),
                'export'    => static fn ( WebhookDelivery $delivery ): string => Webhooks::statusLabel( Webhooks::status( $delivery ) ),
            ],
            [
                'key'      => 'attempts',
                'label'    => __( 'Attempts' ),
                'sortable' => true,
                'numeric'  => true,
                'value'    => static fn ( WebhookDelivery $delivery ): string => (string) (int) $delivery->attempts,
                'export'   => static fn ( WebhookDelivery $delivery ): int => (int) $delivery->attempts,
            ],
            [
                'key'       => 'next_retry',
                'label'     => __( 'Next retry' ),
                'component' => 'webhookTime',
                'value'     => static fn ( WebhookDelivery $delivery ): ?array => WebhooksPresenter::nextRetry( $delivery ),
                'export'    => static fn ( WebhookDelivery $delivery ): string => null === $delivery->delivered_at ? Webhooks::dateTime( $delivery->next_retry_at ) : '',
            ],
            [
                'key'      => 'delivered',
                'label'    => __( 'Delivered at' ),
                'sortable' => true,
                'listed'   => false,
                'value'    => static fn ( WebhookDelivery $delivery ): string => Webhooks::dateTime( $delivery->delivered_at ),
            ],
            [
                'key'      => 'created',
                'label'    => __( 'Created' ),
                'sortable' => true,
                'value'    => static fn ( WebhookDelivery $delivery ): string => Webhooks::dateTime( $delivery->created_at ),
            ],
            [
                'key'         => 'actions',
                'label'       => __( 'Actions' ),
                'labelHidden' => true,
                'numeric'     => true,
                'component'   => 'webhookDeliveryActions',
                'exportable'  => false,
                'value'       => static fn ( WebhookDelivery $delivery ): array => [
                    'url'   => AdminRoutes::url( 'webhooks.deliveries.show', [ 'subscription' => $subscriptionId, 'delivery' => $delivery->getKey() ] ),
                    'label' => __( 'Details of delivery :id', [ 'id' => $delivery->getKey() ] ),
                ],
            ],
        ];
    }

    /**
     * The filters: event (the events this subscription was sent) and status.
     *
     * @since 1.0.0
     *
     * @return array<int, array<string, mixed>>
     */
    protected function filters(): array
    {
        $events = WebhookDelivery::query()
            ->where( 'subscription_id', $this->subscriptionId )
            ->distinct()
            ->orderBy( 'event' )
            ->pluck( 'event' )
            ->map( static fn ( mixed $event ): array => [ 'id' => (string) $event, 'name' => (string) $event ] )
            ->all();

        return [
            [ 'key' => 'event', 'label' => __( 'Event' ), 'type' => 'select', 'options' => $events ],
            [ 'key' => 'status', 'label' => __( 'Status' ), 'type' => 'select', 'options' => Webhooks::statusOptions() ],
        ];
    }

    /**
     * The bulk actions: Export.
     *
     * @since 1.0.0
     *
     * @return array<int, array<string, mixed>>
     */
    protected function bulkActions(): array
    {
        return [ $this->exportBulkAction() ];
    }
}
