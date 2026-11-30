<?php

/**
 * Promotions table.
 *
 * @package    ArtisanPack_UI
 * @subpackage EcommerceAdminInertia
 *
 * @since      1.0.0
 */

declare( strict_types=1 );

namespace ArtisanPackUI\EcommerceAdminInertia\Tables;

use ArtisanPackUI\Ecommerce\Models\Promotion;
use ArtisanPackUI\EcommerceAdminInertia\Inertia\Presenters\Promotions\PromotionPresenter;
use ArtisanPackUI\EcommerceAdminInertia\Queries\PromotionsQuery;
use ArtisanPackUI\EcommerceAdminInertia\Queries\ResourceQuery;
use ArtisanPackUI\EcommerceAdminInertia\Support\AdminRoutes;
use ArtisanPackUI\EcommerceAdminInertia\Support\Toasts;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Gate;

/**
 * The promotions list (spec §7.5), ported from ecommerce-admin-livewire's
 * `Promotions\Index`: name, source type, state, window, uses against the
 * limit, priority, and whether the promotion is exclusive.
 *
 * Bulk actions switch promotions on or off (to end one early) and delete
 * them. A promotion that has been used on an order keeps its usage rows as
 * the discount audit trail, so it is kept (with a warning toast) instead of
 * deleted. Rows carry `url`, the promotion's edit page.
 *
 * @package    ArtisanPack_UI
 * @subpackage EcommerceAdminInertia
 *
 * @since      1.0.0
 */
class PromotionsTable extends ResourceTable
{
    /**
     * The table's screen key.
     *
     * @since 1.0.0
     *
     * @return string
     */
    public function screen(): string
    {
        return 'promotions';
    }

    /**
     * Switches the selected promotions on or off.
     *
     * @since 1.0.0
     *
     * @param  Builder<Promotion>  $selection  The selected promotions.
     * @param  bool                $active     The new switch state.
     *
     * @return string
     */
    public function setActive( Builder $selection, bool $active ): string
    {
        $gate    = Gate::forUser( $this->user() );
        $changed = 0;
        $denied  = 0;

        DB::transaction( static function () use ( $selection, $active, $gate, &$changed, &$denied ): void {
            foreach ( ( clone $selection )->reorder()->get() as $promotion ) {
                if ( ! $gate->allows( 'update', $promotion ) ) {
                    ++$denied;

                    continue;
                }

                if ( $promotion->is_active !== $active ) {
                    $promotion->forceFill( [ 'is_active' => $active ] )->save();
                    ++$changed;
                }
            }
        } );

        return self::withDeniedNote( $active
            ? trans_choice( ':count promotion switched on.|:count promotions switched on.', $changed, [ 'count' => $changed ] )
            : trans_choice( ':count promotion switched off.|:count promotions switched off.', $changed, [ 'count' => $changed ] ), $denied );
    }

    /**
     * Deletes the selected promotions that have never been used.
     *
     * @since 1.0.0
     *
     * @param  Builder<Promotion>  $selection  The selected promotions.
     *
     * @return string|null
     */
    public function deleteSelection( Builder $selection ): ?string
    {
        $gate    = Gate::forUser( $this->user() );
        $deleted = 0;
        $kept    = 0;
        $denied  = 0;

        DB::transaction( static function () use ( $selection, $gate, &$deleted, &$kept, &$denied ): void {
            foreach ( ( clone $selection )->reorder()->withExists( 'usages' )->get() as $promotion ) {
                if ( ! $gate->allows( 'delete', $promotion ) ) {
                    ++$denied;

                    continue;
                }

                if ( $promotion->usages_exists ) {
                    ++$kept;

                    continue;
                }

                $promotion->delete();
                ++$deleted;
            }
        } );

        if ( $kept > 0 ) {
            Toasts::warning(
                trans_choice( ':count promotion was kept.|:count promotions were kept.', $kept, [ 'count' => $kept ] ),
                __( 'Promotions used on orders keep their history. Switch them off instead.' ),
            );
        }

        if ( 0 === $deleted && 0 === $denied ) {
            return null;
        }

        return self::withDeniedNote( trans_choice( ':count promotion deleted.|:count promotions deleted.', $deleted, [ 'count' => $deleted ] ), $denied );
    }

    /**
     * The promotions query.
     *
     * @since 1.0.0
     *
     * @return ResourceQuery
     */
    protected function query(): ResourceQuery
    {
        return new PromotionsQuery();
    }

    /**
     * The ability the table needs.
     *
     * @since 1.0.0
     *
     * @return string
     */
    protected function ability(): string
    {
        return 'promotion.viewAny';
    }

    /**
     * The table caption.
     *
     * @since 1.0.0
     *
     * @return string
     */
    protected function caption(): string
    {
        return __( 'Promotions' );
    }

    /**
     * Where the bulk and export routes live.
     *
     * @since 1.0.0
     *
     * @return string|null
     */
    protected function routeBase(): ?string
    {
        return 'promotions';
    }

    /**
     * A row's accessible name: the promotion's name.
     *
     * @since 1.0.0
     *
     * @param  Model  $row  The promotion.
     *
     * @return string
     */
    protected function rowLabel( Model $row ): string
    {
        return (string) $row->getAttribute( 'name' );
    }

    /**
     * Extra row data: the promotion's edit page.
     *
     * @since 1.0.0
     *
     * @param  Model  $row  The promotion.
     *
     * @return array{url: string|null}
     */
    protected function rowData( Model $row ): array
    {
        return [ 'url' => self::editUrl( $row ) ];
    }

    /**
     * The columns, as in the Livewire promotions table.
     *
     * @since 1.0.0
     *
     * @return array<int, array<string, mixed>>
     */
    protected function columns(): array
    {
        return [
            [
                'key'       => 'name',
                'label'     => __( 'Name' ),
                'sortable'  => true,
                'component' => 'promotionName',
                'value'     => static fn ( Promotion $promotion ): array => [
                    'name'  => (string) $promotion->name,
                    'url'   => self::editUrl( $promotion ),
                    'codes' => Promotion::SOURCE_COUPON === $promotion->source_type
                        ? trans_choice( ':count code|:count codes', (int) $promotion->coupons_count, [ 'count' => (int) $promotion->coupons_count ] )
                        : null,
                ],
                'export'    => static fn ( Promotion $promotion ): string => (string) $promotion->name,
            ],
            [
                'key'       => 'source',
                'label'     => __( 'Source' ),
                'component' => 'promotionSource',
                'value'     => static fn ( Promotion $promotion ): array => PromotionPresenter::sourceBadge( $promotion ),
                'export'    => static fn ( Promotion $promotion ): string => PromotionPresenter::sourceLabel( (string) $promotion->source_type ),
            ],
            [
                'key'       => 'state',
                'label'     => __( 'State' ),
                'component' => 'promotionState',
                'value'     => static fn ( Promotion $promotion ): array => PromotionPresenter::stateBadge( $promotion ),
                'export'    => static fn ( Promotion $promotion ): string => PromotionsQuery::state( $promotion ),
            ],
            [
                'key'      => 'window',
                'label'    => __( 'Runs' ),
                'sortable' => true,
                'value'    => static fn ( Promotion $promotion ): string => PromotionPresenter::windowLabel( $promotion ),
                'export'   => static fn ( Promotion $promotion ): string => PromotionPresenter::windowLabel( $promotion ),
            ],
            [
                'key'      => 'uses',
                'label'    => __( 'Uses' ),
                'sortable' => true,
                'numeric'  => true,
                'value'    => static fn ( Promotion $promotion ): string => PromotionPresenter::usesCount( $promotion ),
                'export'   => static fn ( Promotion $promotion ): int => (int) $promotion->times_used,
            ],
            [
                'key'      => 'priority',
                'label'    => __( 'Priority' ),
                'sortable' => true,
                'numeric'  => true,
                'value'    => static fn ( Promotion $promotion ): string => (string) (int) $promotion->priority,
                'export'   => static fn ( Promotion $promotion ): int => (int) $promotion->priority,
            ],
            [
                'key'       => 'exclusive',
                'label'     => __( 'Exclusive' ),
                'component' => 'promotionExclusive',
                'value'     => static fn ( Promotion $promotion ): array => [
                    'exclusive' => (bool) $promotion->is_exclusive,
                    'label'     => $promotion->is_exclusive ? __( 'Exclusive' ) : __( 'Not exclusive' ),
                ],
                'export'    => static fn ( Promotion $promotion ): string => $promotion->is_exclusive ? __( 'Yes' ) : __( 'No' ),
            ],
        ];
    }

    /**
     * The filters: state, source and exclusivity.
     *
     * @since 1.0.0
     *
     * @return array<int, array<string, mixed>>
     */
    protected function filters(): array
    {
        return [
            [
                'key'     => 'state',
                'label'   => __( 'State' ),
                'type'    => 'select',
                'options' => array_map( static fn ( string $state ): array => [ 'id' => $state, 'name' => PromotionPresenter::stateLabel( $state ) ], PromotionsQuery::STATES ),
            ],
            [ 'key' => 'source_type', 'label' => __( 'Source' ), 'type' => 'select', 'options' => PromotionPresenter::sourceOptions() ],
            [ 'key' => 'exclusive', 'label' => __( 'Exclusive' ), 'type' => 'boolean' ],
        ];
    }

    /**
     * The bulk actions: switch on, switch off, delete and export.
     *
     * @since 1.0.0
     *
     * @return array<int, array<string, mixed>>
     */
    protected function bulkActions(): array
    {
        return [
            [
                'key'     => 'activate',
                'label'   => __( 'Switch on' ),
                'icon'    => 'check',
                'ability' => 'promotion.update',
                'handler' => fn ( Builder $selection ): string => $this->setActive( $selection, true ),
            ],
            [
                'key'     => 'deactivate',
                'label'   => __( 'Switch off' ),
                'icon'    => 'minus',
                'ability' => 'promotion.update',
                'handler' => fn ( Builder $selection ): string => $this->setActive( $selection, false ),
            ],
            [
                'key'     => 'delete',
                'label'   => __( 'Delete' ),
                'icon'    => 'trash',
                'ability' => 'promotion.delete',
                'confirm' => __( 'Delete the selected promotions? Their coupon codes stop working at checkout. Promotions already used on orders are kept; switch those off instead.' ),
                'handler' => fn ( Builder $selection ): ?string => $this->deleteSelection( $selection ),
            ],
            $this->exportBulkAction(),
        ];
    }

    /**
     * A promotion's edit page, or null when the route is missing.
     *
     * @since 1.0.0
     *
     * @param  Model  $promotion  The promotion.
     *
     * @return string|null
     */
    private static function editUrl( Model $promotion ): ?string
    {
        return AdminRoutes::has( 'promotions.edit' ) ? AdminRoutes::url( 'promotions.edit', [ 'promotion' => $promotion->getKey() ] ) : null;
    }
}
