<?php

/**
 * License keys table.
 *
 * @package    ArtisanPack_UI
 * @subpackage EcommerceAdminInertia
 *
 * @since      1.0.0
 */

declare( strict_types=1 );

namespace ArtisanPackUI\EcommerceAdminInertia\Tables\Catalog;

use ArtisanPackUI\Ecommerce\Models\LicenseKey;
use ArtisanPackUI\Ecommerce\Support\LocalizedDate;
use ArtisanPackUI\EcommerceAdminInertia\Inertia\Presenters\Catalog\LicenseKeysPresenter;
use ArtisanPackUI\EcommerceAdminInertia\Queries\LicenseKeysQuery;
use ArtisanPackUI\EcommerceAdminInertia\Queries\ResourceQuery;
use ArtisanPackUI\EcommerceAdminInertia\Support\AdminRoutes;
use ArtisanPackUI\EcommerceAdminInertia\Support\Authorization;
use ArtisanPackUI\EcommerceAdminInertia\Tables\ResourceTable;
use Illuminate\Database\Eloquent\Model;

/**
 * The license keys list (spec §7.6): each key (masked for users who may
 * only revoke), its product, order, customer, activation usage, expiry and
 * status, with Export.
 *
 * The screen opens with `licenseKey.view` or `licenseKey.revoke`. Keys are
 * stored encrypted, so they match a search only in full (through their
 * HMAC), and only for users who may view them.
 *
 * @package    ArtisanPack_UI
 * @subpackage EcommerceAdminInertia
 *
 * @since      1.0.0
 */
class LicenseKeysTable extends ResourceTable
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
        return 'license-keys';
    }

    /**
     * Refuses (403) a user with neither `licenseKey.view` nor
     * `licenseKey.revoke`.
     *
     * @since 1.0.0
     *
     * @return void
     */
    public function authorize(): void
    {
        $user = $this->user();

        if ( ! Authorization::allows( $user, 'licenseKey.view' ) && ! Authorization::allows( $user, 'licenseKey.revoke' ) ) {
            self::deny();
        }
    }

    /**
     * The search hint: keys are searchable only by users who may view them.
     *
     * @since 1.0.0
     *
     * @return string
     */
    public function searchHint(): string
    {
        return LicenseKeysPresenter::canViewKeys( $this->user() )
            ? __( 'Search by order, customer, or a full license key.' )
            : __( 'Search by order or customer.' );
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
        return new LicenseKeysQuery( LicenseKeysPresenter::canViewKeys( $this->user() ) );
    }

    /**
     * The ability that opens the table ({@see self::authorize()} also takes
     * `licenseKey.revoke`).
     *
     * @since 1.0.0
     *
     * @return string
     */
    protected function ability(): string
    {
        return 'licenseKey.view';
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
        return __( 'License keys' );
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
        return 'license-keys';
    }

    /**
     * A row's name: the key as the user may see it.
     *
     * @since 1.0.0
     *
     * @param  Model  $row  The key.
     *
     * @return string
     */
    protected function rowLabel( Model $row ): string
    {
        return $row instanceof LicenseKey ? LicenseKeysPresenter::displayKey( $row, $this->user() ) : (string) $row->getKey();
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
                'key'   => 'key',
                'label' => __( 'Key' ),
                'value' => static fn ( LicenseKey $key ): string => LicenseKeysPresenter::displayKey( $key, $user ),
            ],
            [
                'key'   => 'product',
                'label' => __( 'Product' ),
                'value' => static fn ( LicenseKey $key ): string => (string) ( $key->orderItem?->product_snapshot['name'] ?? '' ),
            ],
            [
                'key'       => 'order',
                'label'     => __( 'Order' ),
                'component' => 'licenseKeyOrder',
                'value'     => static function ( LicenseKey $key ): ?array {
                    $order = $key->orderItem?->order;

                    return null === $order ? null : [
                        'number' => (string) $order->order_number,
                        'url'    => AdminRoutes::has( 'orders.show' ) ? AdminRoutes::url( 'orders.show', [ 'order' => $order->getKey() ] ) : null,
                    ];
                },
                'export'    => static fn ( LicenseKey $key ): string => (string) ( $key->orderItem?->order?->order_number ?? '' ),
            ],
            [
                'key'   => 'customer',
                'label' => __( 'Customer' ),
                'value' => static fn ( LicenseKey $key ): string => LicenseKeysPresenter::customer( $key ),
            ],
            [
                'key'       => 'activations',
                'label'     => __( 'Activations' ),
                'sortable'  => true,
                'component' => 'licenseKeyActivations',
                'value'     => static fn ( LicenseKey $key ): array => LicenseKeysPresenter::usage( $key ),
                'export'    => static fn ( LicenseKey $key ): string => null === $key->activations_limit
                    ? (string) $key->activations_count
                    : __( ':used of :limit', [ 'used' => $key->activations_count, 'limit' => $key->activations_limit ] ),
            ],
            [
                'key'      => 'expires',
                'label'    => __( 'Expires' ),
                'sortable' => true,
                'value'    => static fn ( LicenseKey $key ): string => null === $key->expires_at ? __( 'Never' ) : LocalizedDate::format( $key->expires_at ),
                'export'   => static fn ( LicenseKey $key ): string => $key->expires_at?->format( DATE_ATOM ) ?? '',
            ],
            [
                'key'       => 'status',
                'label'     => __( 'Status' ),
                'component' => 'licenseKeyStatus',
                'value'     => static fn ( LicenseKey $key ): array => LicenseKeysPresenter::statusBadge( $key ),
                'export'    => static fn ( LicenseKey $key ): string => LicenseKeysPresenter::statusBadge( $key )['label'],
            ],
            [
                'key'         => 'actions',
                'label'       => __( 'Actions' ),
                'labelHidden' => true,
                'component'   => 'licenseKeyActions',
                'exportable'  => false,
                'value'       => static function ( LicenseKey $key ) use ( $user ): array {
                    $display = LicenseKeysPresenter::displayKey( $key, $user );

                    return [
                        'activationsUrl' => AdminRoutes::url( 'license-keys.activations', [ 'key' => $key->getKey() ] ),
                        'revoke'         => LicenseKeysPresenter::revocation( $key, $user ),
                        'labels'         => [
                            'activations' => __( 'Activations of :key', [ 'key' => $display ] ),
                            'revoke'      => __( 'Revoke :key', [ 'key' => $display ] ),
                        ],
                    ];
                },
            ],
        ];
    }

    /**
     * The filters: status.
     *
     * @since 1.0.0
     *
     * @return array<int, array<string, mixed>>
     */
    protected function filters(): array
    {
        $options = [];

        foreach ( LicenseKeysPresenter::statuses() as $id => $name ) {
            $options[] = [ 'id' => $id, 'name' => $name ];
        }

        return [
            [ 'key' => 'status', 'label' => __( 'Status' ), 'type' => 'select', 'options' => $options ],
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
