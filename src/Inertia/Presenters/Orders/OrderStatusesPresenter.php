<?php

/**
 * Order statuses page props.
 *
 * @package    ArtisanPack_UI
 * @subpackage EcommerceAdminInertia
 *
 * @since      1.0.0
 */

declare( strict_types=1 );

namespace ArtisanPackUI\EcommerceAdminInertia\Inertia\Presenters\Orders;

use ArtisanPackUI\Ecommerce\Models\OrderSubstatus;
use ArtisanPackUI\Ecommerce\Services\OrderSubstatusService;
use ArtisanPackUI\EcommerceAdminInertia\Inertia\Presenters\StatusBadgePresenter;
use ArtisanPackUI\EcommerceAdminInertia\Spotlight\AdminSpotlight;
use ArtisanPackUI\EcommerceAdminInertia\Support\ActionGuard;
use ArtisanPackUI\EcommerceAdminInertia\Support\AdminRoutes;
use ArtisanPackUI\EcommerceAdminInertia\Support\Authorization;
use ArtisanPackUI\EcommerceAdminInertia\Support\ColorContrast;
use ArtisanPackUI\EcommerceAdminInertia\Support\IconChoices;
use ArtisanPackUI\EcommerceAdminInertia\Support\StatusPresenter;
use Illuminate\Contracts\Auth\Authenticatable;
use Illuminate\Support\Facades\Gate;

/**
 * Builds the order statuses page's props (ecommerce-admin-livewire's
 * `OrderStatuses\Index`): the sub-statuses grouped under each system status,
 * with what the user may do to them.
 *
 * @package    ArtisanPack_UI
 * @subpackage EcommerceAdminInertia
 *
 * @since      1.0.0
 */
final class OrderStatusesPresenter
{
    /**
     * The action-token context of the order statuses page.
     *
     * @since 1.0.0
     *
     * @var string
     */
    public const TOKEN_CONTEXT = 'order-statuses';

    /**
     * The system statuses whose new sub-statuses start terminal.
     *
     * @since 1.0.0
     *
     * @var array<int, string>
     */
    public const TERMINAL_STATUSES = [ 'complete', 'cancelled', 'refunded', 'failed' ];

    /**
     * The page props.
     *
     * @since 1.0.0
     *
     * @param  Authenticatable|null  $user  The current user.
     *
     * @return array<string, mixed>
     */
    public static function present( ?Authenticatable $user ): array
    {
        $substatuses = OrderSubstatus::query()->orderBy( 'position' )->orderBy( 'id' )->get();
        $labels      = StatusPresenter::statuses( 'system' );
        $canUpdate   = Authorization::allows( $user, 'orderSubstatus.update' );
        $canDelete   = Authorization::allows( $user, 'orderSubstatus.delete' );
        $groups      = [];

        foreach ( OrderSubstatusService::systemStatuses() as $status ) {
            $label = $labels[ $status ][0] ?? $status;
            $list  = $substatuses->where( 'system_status', $status )->values();

            $groups[] = [
                'status'      => $status,
                'label'       => $label,
                'count'       => $list->count(),
                'countLabel'  => trans_choice( ':count sub-status|:count sub-statuses', $list->count(), [ 'count' => $list->count() ] ),
                'addLabel'    => __( 'Add sub-status to :status', [ 'status' => $label ] ),
                'listLabel'   => __( ':status sub-statuses', [ 'status' => $label ] ),
                'terminal'    => in_array( $status, self::TERMINAL_STATUSES, true ),
                'substatuses' => $list->map( static fn ( OrderSubstatus $substatus ): array => self::substatus( $substatus, $canUpdate, $canDelete ) )->all(),
            ];
        }

        return [
            'groups'        => $groups,
            'canCreate'     => Gate::forUser( $user )->allows( 'create', OrderSubstatus::class ),
            'canUpdate'     => $canUpdate,
            'canDelete'     => $canDelete,
            'iconPicker'    => IconChoices::isAvailable(),
            'iconOptions'   => IconChoices::isAvailable()
                ? array_map( static fn ( array $option ): array => [ 'value' => $option['id'], 'label' => $option['name'] ], IconChoices::options() )
                : [],
            'contrastCheck' => ColorContrast::isAvailable(),
            'urls'          => [
                'store' => AdminRoutes::url( 'order-statuses.store' ),
            ],
        ];
    }

    /**
     * What the delete confirmation shows for a sub-status, with its token.
     *
     * @since 1.0.0
     *
     * @param  OrderSubstatus  $substatus  The sub-status.
     *
     * @return array<string, mixed>
     */
    public static function deletion( OrderSubstatus $substatus ): array
    {
        $usage       = app( OrderSubstatusService::class )->usage( $substatus );
        $isLast      = OrderSubstatus::query()->where( 'system_status', $substatus->system_status )->count() <= 1;
        $statusLabel = StatusPresenter::statuses( 'system' )[ $substatus->system_status ][0] ?? (string) $substatus->system_status;
        $inUse       = array_sum( $usage ) > 0;

        return [
            'id'          => (int) $substatus->id,
            'title'       => __( 'Delete ":name"?', [ 'name' => $substatus->label ] ),
            'usage'       => $usage,
            'isLast'      => $isLast,
            'blocked'     => $inUse || $isLast,
            'statusLabel' => $statusLabel,
            'message'     => match ( true ) {
                $isLast => [
                    'title'       => __( 'Every order status needs at least one sub-status, so the last one can\'t be deleted.' ),
                    'description' => __( 'Add another sub-status to :status first.', [ 'status' => $statusLabel ] ),
                ],
                $inUse  => [
                    'title'       => __( 'It is still in use by :orders, :cards, and :columns.', [
                        'orders'  => trans_choice( ':count order|:count orders', (int) $usage['orders'], [ 'count' => (int) $usage['orders'] ] ),
                        'cards'   => trans_choice( ':count card|:count cards', (int) $usage['assignments'], [ 'count' => (int) $usage['assignments'] ] ),
                        'columns' => trans_choice( ':count column|:count columns', (int) $usage['columns'], [ 'count' => (int) $usage['columns'] ] ),
                    ] ),
                    'description' => __( 'Move them to another sub-status first.' ),
                ],
                default => [
                    'title'       => null,
                    'description' => __( 'Nothing uses this sub-status. Deleting it cannot be undone.' ),
                ],
            },
            'token'       => $inUse || $isLast ? null : ActionGuard::issue( self::TOKEN_CONTEXT, 'delete', $substatus ),
            'url'         => AdminRoutes::url( 'order-statuses.destroy', [ 'substatus' => $substatus->id ] ),
        ];
    }

    /**
     * One sub-status row.
     *
     * @since 1.0.0
     *
     * @param  OrderSubstatus  $substatus  The sub-status.
     * @param  bool            $canUpdate  Whether the user may change sub-statuses.
     * @param  bool            $canDelete  Whether the user may delete sub-statuses.
     *
     * @return array<string, mixed>
     */
    private static function substatus( OrderSubstatus $substatus, bool $canUpdate, bool $canDelete ): array
    {
        $icon = (string) ( $substatus->icon ?? '' );

        return [
            'id'        => (int) $substatus->id,
            'key'       => (string) $substatus->key,
            'label'     => (string) $substatus->label,
            'color'     => '' === (string) $substatus->color ? null : (string) $substatus->color,
            'chipColor' => ColorContrast::safeHex( $substatus->color ),
            'iconName'  => '' === $icon ? null : $icon,
            'icon'      => IconChoices::exists( $icon ) ? AdminSpotlight::icon( $icon ) : null,
            'terminal'  => (bool) $substatus->is_terminal,
            'badge'     => StatusBadgePresenter::substatus( $substatus ),
            'labels'    => [
                'up'     => __( 'Move :name up', [ 'name' => $substatus->label ] ),
                'down'   => __( 'Move :name down', [ 'name' => $substatus->label ] ),
                'edit'   => __( 'Edit :name', [ 'name' => $substatus->label ] ),
                'delete' => __( 'Delete :name', [ 'name' => $substatus->label ] ),
            ],
            'urls'      => [
                'update' => $canUpdate ? AdminRoutes::url( 'order-statuses.update', [ 'substatus' => $substatus->id ] ) : null,
                'move'   => $canUpdate ? AdminRoutes::url( 'order-statuses.move', [ 'substatus' => $substatus->id ] ) : null,
                'delete' => $canDelete ? AdminRoutes::url( 'order-statuses.deletion', [ 'substatus' => $substatus->id ] ) : null,
            ],
        ];
    }
}
