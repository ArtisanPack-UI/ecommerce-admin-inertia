<?php

/**
 * Webhook subscriptions table.
 *
 * @package    ArtisanPack_UI
 * @subpackage EcommerceAdminInertia
 *
 * @since      1.0.0
 */

declare( strict_types=1 );

namespace ArtisanPackUI\EcommerceAdminInertia\Tables;

use ArtisanPackUI\Ecommerce\Models\WebhookSubscription;
use ArtisanPackUI\EcommerceAdminInertia\Inertia\Presenters\WebhooksPresenter;
use ArtisanPackUI\EcommerceAdminInertia\Queries\ResourceQuery;
use ArtisanPackUI\EcommerceAdminInertia\Queries\WebhookSubscriptionsQuery;
use ArtisanPackUI\EcommerceAdminInertia\Support\AdminRoutes;
use ArtisanPackUI\EcommerceAdminInertia\Support\Authorization;
use ArtisanPackUI\EcommerceAdminInertia\Support\Webhooks;
use Illuminate\Database\Eloquent\Model;

/**
 * The webhook subscriptions table (spec §7.8): name with its URL below,
 * events, state, last success, last failure and consecutive failures, with
 * Export. The URL has no column of its own but stays in the CSV.
 *
 * Each row carries its form values and update URL for the edit drawer, and
 * its actions cell the Re-enable URL (for a disabled subscription) and the
 * rotate and delete confirmations with their action tokens.
 *
 * @package    ArtisanPack_UI
 * @subpackage EcommerceAdminInertia
 *
 * @since      1.0.0
 */
class WebhookSubscriptionsTable extends ResourceTable
{
    /**
     * The screen key.
     *
     * @since 1.0.0
     *
     * @return string
     */
    public function screen(): string
    {
        return 'webhooks';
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
        return new WebhookSubscriptionsQuery();
    }

    /**
     * The ability that opens the table.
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
        return __( 'Webhook subscriptions' );
    }

    /**
     * The route-name base.
     *
     * @since 1.0.0
     *
     * @return string|null
     */
    protected function routeBase(): ?string
    {
        return 'webhooks';
    }

    /**
     * A row's name.
     *
     * @since 1.0.0
     *
     * @param  Model  $row  The subscription.
     *
     * @return string
     */
    protected function rowLabel( Model $row ): string
    {
        return (string) ( $row->getAttribute( 'name' ) ?? $row->getKey() );
    }

    /**
     * The edit drawer's values and update URL, for users who may edit.
     *
     * @since 1.0.0
     *
     * @param  Model  $row  The subscription.
     *
     * @return array<string, mixed>
     */
    protected function rowData( Model $row ): array
    {
        if ( ! $row instanceof WebhookSubscription || ! Authorization::allows( $this->user(), 'webhookSubscription.update', $row ) ) {
            return [ 'form' => null, 'urls' => [ 'update' => null ] ];
        }

        return [
            'form' => WebhooksPresenter::form( $row ),
            'urls' => [ 'update' => AdminRoutes::url( 'webhooks.update', [ 'subscription' => $row->getKey() ] ) ],
        ];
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
        $user = $this->user();

        return [
            [
                'key'       => 'name',
                'label'     => __( 'Name' ),
                'sortable'  => true,
                'component' => 'webhookName',
                'value'     => static fn ( WebhookSubscription $subscription ): array => [
                    'name'    => (string) $subscription->name,
                    'url'     => (string) $subscription->url,
                    'showUrl' => AdminRoutes::has( 'webhooks.show' ) ? AdminRoutes::url( 'webhooks.show', [ 'subscription' => $subscription->getKey() ] ) : null,
                ],
                'export'    => static fn ( WebhookSubscription $subscription ): string => (string) $subscription->name,
            ],
            [
                'key'    => 'url',
                'label'  => __( 'URL' ),
                'listed' => false,
                'export' => static fn ( WebhookSubscription $subscription ): string => (string) $subscription->url,
            ],
            [
                'key'       => 'events',
                'label'     => __( 'Events' ),
                'component' => 'webhookEvents',
                'value'     => static fn ( WebhookSubscription $subscription ): array => WebhooksPresenter::events( $subscription ),
                'export'    => static fn ( WebhookSubscription $subscription ): string => implode( ', ', (array) $subscription->events ),
            ],
            [
                'key'       => 'state',
                'label'     => __( 'State' ),
                'component' => 'webhookState',
                'value'     => static fn ( WebhookSubscription $subscription ): array => WebhooksPresenter::state( $subscription ),
                'export'    => static fn ( WebhookSubscription $subscription ): string => $subscription->is_active ? __( 'Active' ) : __( 'Disabled' ),
            ],
            [
                'key'       => 'last_success',
                'label'     => __( 'Last success' ),
                'sortable'  => true,
                'component' => 'webhookTime',
                'value'     => static fn ( WebhookSubscription $subscription ): ?array => WebhooksPresenter::time( $subscription->last_success_at ),
                'export'    => static fn ( WebhookSubscription $subscription ): string => Webhooks::dateTime( $subscription->last_success_at ),
            ],
            [
                'key'       => 'last_failure',
                'label'     => __( 'Last failure' ),
                'sortable'  => true,
                'component' => 'webhookTime',
                'value'     => static fn ( WebhookSubscription $subscription ): ?array => WebhooksPresenter::time( $subscription->last_failure_at ),
                'export'    => static fn ( WebhookSubscription $subscription ): string => Webhooks::dateTime( $subscription->last_failure_at ),
            ],
            [
                'key'       => 'failures',
                'label'     => __( 'Failures' ),
                'sortable'  => true,
                'numeric'   => true,
                'component' => 'webhookFailures',
                'value'     => static fn ( WebhookSubscription $subscription ): array => [ 'count' => (int) $subscription->consecutive_failures ],
                'export'    => static fn ( WebhookSubscription $subscription ): int => (int) $subscription->consecutive_failures,
            ],
            [
                'key'         => 'actions',
                'label'       => __( 'Actions' ),
                'numeric'     => true,
                'labelHidden' => true,
                'component'   => 'webhookActions',
                'exportable'  => false,
                'value'       => static function ( WebhookSubscription $subscription ) use ( $user ): array {
                    $canUpdate = Authorization::allows( $user, 'webhookSubscription.update', $subscription );

                    return [
                        'canEdit'  => $canUpdate,
                        'enable'   => $canUpdate && ! $subscription->is_active ? AdminRoutes::url( 'webhooks.enable', [ 'subscription' => $subscription->getKey() ] ) : null,
                        'rotate'   => WebhooksPresenter::rotation( $subscription, $user ),
                        'delete'   => WebhooksPresenter::deletion( $subscription, $user ),
                        'labels'   => [
                            'enable' => __( 'Re-enable :name', [ 'name' => $subscription->name ] ),
                            'rotate' => __( 'Rotate the secret of :name', [ 'name' => $subscription->name ] ),
                            'edit'   => __( 'Edit :name', [ 'name' => $subscription->name ] ),
                            'delete' => __( 'Delete :name', [ 'name' => $subscription->name ] ),
                        ],
                    ];
                },
            ],
        ];
    }

    /**
     * The filters: state.
     *
     * @since 1.0.0
     *
     * @return array<int, array<string, mixed>>
     */
    protected function filters(): array
    {
        return [
            [
                'key'     => 'active',
                'label'   => __( 'State' ),
                'type'    => 'select',
                'options' => [
                    [ 'id' => '1', 'name' => __( 'Active' ) ],
                    [ 'id' => '0', 'name' => __( 'Disabled' ) ],
                ],
            ],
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
