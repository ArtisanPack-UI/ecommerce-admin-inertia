<?php

/**
 * Tax rates table.
 *
 * @package    ArtisanPack_UI
 * @subpackage EcommerceAdminInertia
 *
 * @since      1.0.0
 */

declare( strict_types=1 );

namespace ArtisanPackUI\EcommerceAdminInertia\Tables;

use ArtisanPackUI\Ecommerce\Models\TaxClass;
use ArtisanPackUI\Ecommerce\Models\TaxRate;
use ArtisanPackUI\EcommerceAdminInertia\Queries\ResourceQuery;
use ArtisanPackUI\EcommerceAdminInertia\Queries\TaxRatesQuery;
use ArtisanPackUI\EcommerceAdminInertia\Support\AdminRoutes;
use ArtisanPackUI\EcommerceAdminInertia\Support\Authorization;
use ArtisanPackUI\EcommerceAdminInertia\Support\Countries;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Gate;

/**
 * The tax rates table (spec §7.6), ported from the rates table of
 * ecommerce-admin-livewire's `Tax\Index`.
 *
 * Columns, filters (class, country, active), sorting and bulk actions
 * (switch on, switch off, delete, export) match the Livewire table. Rates
 * are edited in their row: each row carries `form` (the values the row's
 * controls start from) and `urls.update`. Deleting one rate is the `delete`
 * bulk action on that row alone, so it confirms with the same token.
 *
 * @package    ArtisanPack_UI
 * @subpackage EcommerceAdminInertia
 *
 * @since      1.0.0
 */
class TaxRatesTable extends ResourceTable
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
        return 'tax-rates';
    }

    /**
     * The table's query.
     *
     * @since 1.0.0
     *
     * @return ResourceQuery
     */
    protected function query(): ResourceQuery
    {
        return new TaxRatesQuery();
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
        return 'taxRate.viewAny';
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
        return __( 'Tax rates' );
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
        return 'tax';
    }

    /**
     * A row's accessible name: the label and country.
     *
     * @since 1.0.0
     *
     * @param  Model  $row  The rate.
     *
     * @return string
     */
    protected function rowLabel( Model $row ): string
    {
        return $row->getAttribute( 'label' ) . ' (' . $row->getAttribute( 'country_code' ) . ')';
    }

    /**
     * Extra row data: the values the row's edit controls start from, the
     * update URL and the action names.
     *
     * @since 1.0.0
     *
     * @param  Model  $row  The rate.
     *
     * @return array<string, mixed>
     */
    protected function rowData( Model $row ): array
    {
        $canUpdate = Authorization::allows( $this->user(), 'taxRate.update' );
        $label     = (string) $row->getAttribute( 'label' );

        return [
            'form'   => [
                'tax_class_key'       => (string) $row->getAttribute( 'tax_class_key' ),
                'country_code'        => (string) $row->getAttribute( 'country_code' ),
                'region_code'         => (string) ( $row->getAttribute( 'region_code' ) ?? '' ),
                'postal_pattern'      => (string) ( $row->getAttribute( 'postal_pattern' ) ?? '' ),
                'rate_ubps'           => (int) $row->getAttribute( 'rate_ubps' ),
                'label'               => $label,
                'is_compound'         => (bool) $row->getAttribute( 'is_compound' ),
                'is_shipping_taxable' => (bool) $row->getAttribute( 'is_shipping_taxable' ),
                'priority'            => (int) $row->getAttribute( 'priority' ),
                'is_active'           => (bool) $row->getAttribute( 'is_active' ),
            ],
            'labels' => [
                'edit'   => __( 'Edit :name', [ 'name' => $label ] ),
                'delete' => __( 'Delete :name', [ 'name' => $label ] ),
            ],
            'urls'   => [
                'update' => $canUpdate ? AdminRoutes::url( 'tax.rates.update', [ 'rate' => $row->getKey() ] ) : null,
            ],
        ];
    }

    /**
     * The columns, as in the Livewire rates table.
     *
     * `taxRateCode` cells are a code (or null for "All"), `taxRateFlag` a
     * boolean, `taxRateActive` the active badge and `taxRateActions` the
     * row's edit and delete buttons.
     *
     * @since 1.0.0
     *
     * @return array<int, array<string, mixed>>
     */
    protected function columns(): array
    {
        $yes = static fn ( bool $value ): string => $value ? __( 'Yes' ) : __( 'No' );

        return [
            [
                'key'      => 'class',
                'label'    => __( 'Class' ),
                'sortable' => true,
                'value'    => static fn ( TaxRate $rate ): string => (string) ( $rate->taxClass?->label ?? $rate->tax_class_key ),
                'export'   => static fn ( TaxRate $rate ): string => (string) $rate->tax_class_key,
            ],
            [
                'key'       => 'country',
                'label'     => __( 'Country' ),
                'sortable'  => true,
                'component' => 'taxRateCountry',
                'value'     => static fn ( TaxRate $rate ): array => [ 'code' => (string) $rate->country_code, 'name' => Countries::name( (string) $rate->country_code ) ],
                'export'    => static fn ( TaxRate $rate ): string => (string) $rate->country_code,
            ],
            [
                'key'       => 'region',
                'label'     => __( 'Region' ),
                'sortable'  => true,
                'component' => 'taxRateCode',
                'value'     => static fn ( TaxRate $rate ): array => [ 'code' => '' === (string) $rate->region_code ? null : (string) $rate->region_code ],
                'export'    => static fn ( TaxRate $rate ): string => (string) ( $rate->region_code ?? '' ),
            ],
            [
                'key'       => 'postal',
                'label'     => __( 'Postal codes' ),
                'component' => 'taxRateCode',
                'value'     => static fn ( TaxRate $rate ): array => [ 'code' => '' === (string) $rate->postal_pattern ? null : (string) $rate->postal_pattern ],
                'export'    => static fn ( TaxRate $rate ): string => (string) ( $rate->postal_pattern ?? '' ),
            ],
            [
                'key'      => 'rate',
                'label'    => __( 'Rate' ),
                'sortable' => true,
                'numeric'  => true,
                'value'    => static fn ( TaxRate $rate ): string => $rate->percent() . '%',
                'export'   => static fn ( TaxRate $rate ): string => $rate->percent(),
            ],
            [
                'key'      => 'label',
                'label'    => __( 'Label' ),
                'sortable' => true,
                'value'    => static fn ( TaxRate $rate ): string => (string) $rate->label,
            ],
            [
                'key'       => 'compound',
                'label'     => __( 'Compound' ),
                'component' => 'taxRateFlag',
                'value'     => static fn ( TaxRate $rate ): array => [ 'value' => (bool) $rate->is_compound ],
                'export'    => static fn ( TaxRate $rate ): string => $yes( (bool) $rate->is_compound ),
            ],
            [
                'key'       => 'shipping',
                'label'     => __( 'Taxes shipping' ),
                'component' => 'taxRateFlag',
                'value'     => static fn ( TaxRate $rate ): array => [ 'value' => (bool) $rate->is_shipping_taxable ],
                'export'    => static fn ( TaxRate $rate ): string => $yes( (bool) $rate->is_shipping_taxable ),
            ],
            [
                'key'      => 'priority',
                'label'    => __( 'Priority' ),
                'sortable' => true,
                'numeric'  => true,
                'value'    => static fn ( TaxRate $rate ): string => (string) (int) $rate->priority,
                'export'   => static fn ( TaxRate $rate ): int => (int) $rate->priority,
            ],
            [
                'key'       => 'active',
                'label'     => __( 'Active' ),
                'component' => 'taxRateActive',
                'value'     => static fn ( TaxRate $rate ): array => [
                    'active' => (bool) $rate->is_active,
                    'label'  => $rate->is_active ? __( 'Active' ) : __( 'Inactive' ),
                ],
                'export'    => static fn ( TaxRate $rate ): string => $yes( (bool) $rate->is_active ),
            ],
            [
                'key'         => 'actions',
                'label'       => __( 'Actions' ),
                'labelHidden' => true,
                'numeric'     => true,
                'component'   => 'taxRateActions',
                'value'       => static fn (): array => [],
                'exportable'  => false,
            ],
        ];
    }

    /**
     * The filters: tax class, country (those rates use) and active.
     *
     * @since 1.0.0
     *
     * @return array<int, array<string, mixed>>
     */
    protected function filters(): array
    {
        return [
            [
                'key'     => 'class',
                'label'   => __( 'Tax class' ),
                'type'    => 'select',
                'options' => TaxClass::query()->orderBy( 'label' )->get( [ 'key', 'label' ] )
                    ->map( static fn ( TaxClass $class ): array => [ 'id' => (string) $class->key, 'name' => (string) $class->label ] )
                    ->all(),
            ],
            [
                'key'     => 'country',
                'label'   => __( 'Country' ),
                'type'    => 'select',
                'options' => TaxRate::query()->distinct()->orderBy( 'country_code' )->pluck( 'country_code' )
                    ->map( static fn ( mixed $code ): array => [ 'id' => (string) $code, 'name' => Countries::name( (string) $code ) ] )
                    ->sortBy( 'name' )
                    ->values()
                    ->all(),
            ],
            [ 'key' => 'active', 'label' => __( 'Active' ), 'type' => 'boolean' ],
        ];
    }

    /**
     * The bulk actions: switch on, switch off (`taxRate.update`), delete
     * (`taxRate.delete`, confirmed) and export.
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
                'icon'    => 'play',
                'ability' => 'taxRate.update',
                'handler' => fn ( Builder $selection ): string => $this->setActive( $selection, true ),
            ],
            [
                'key'     => 'deactivate',
                'label'   => __( 'Switch off' ),
                'icon'    => 'pause',
                'ability' => 'taxRate.update',
                'handler' => fn ( Builder $selection ): string => $this->setActive( $selection, false ),
            ],
            [
                'key'     => 'delete',
                'label'   => __( 'Delete' ),
                'icon'    => 'trash',
                'ability' => 'taxRate.delete',
                'confirm' => __( 'Delete the selected tax rates? Orders already placed keep the tax they were charged.' ),
                'handler' => fn ( Builder $selection ): string => $this->deleteSelection( $selection ),
            ],
            $this->exportBulkAction(),
        ];
    }

    /**
     * Switches the selected rates on or off.
     *
     * @since 1.0.0
     *
     * @param  Builder<TaxRate>  $selection  Selected rates.
     * @param  bool              $active     New state.
     *
     * @return string
     */
    private function setActive( Builder $selection, bool $active ): string
    {
        [ $ids, $denied ] = $this->allowedRateIds( $selection, 'update' );
        $changed          = TaxRate::query()->whereKey( $ids )->where( 'is_active', ! $active )->update( [ 'is_active' => $active, 'updated_at' => Carbon::now() ] );

        return self::withDeniedNote( $active
            ? trans_choice( ':count rate switched on.|:count rates switched on.', $changed, [ 'count' => $changed ] )
            : trans_choice( ':count rate switched off.|:count rates switched off.', $changed, [ 'count' => $changed ] ), $denied );
    }

    /**
     * Deletes the selected rates.
     *
     * @since 1.0.0
     *
     * @param  Builder<TaxRate>  $selection  Selected rates.
     *
     * @return string
     */
    private function deleteSelection( Builder $selection ): string
    {
        [ $ids, $denied ] = $this->allowedRateIds( $selection, 'delete' );
        $deleted          = TaxRate::query()->whereKey( $ids )->delete();

        return self::withDeniedNote( trans_choice( ':count tax rate deleted.|:count tax rates deleted.', $deleted, [ 'count' => $deleted ] ), $denied );
    }

    /**
     * The selected rate ids the user may `$ability`, checked against the
     * policy on each rate, and how many were denied.
     *
     * @since 1.0.0
     *
     * @param  Builder<TaxRate>  $selection  Selected rates.
     * @param  string            $ability    `update` or `delete`.
     *
     * @return array{0: array<int, int>, 1: int}
     */
    private function allowedRateIds( Builder $selection, string $ability ): array
    {
        $gate   = Gate::forUser( $this->user() );
        $ids    = [];
        $denied = 0;

        foreach ( ( clone $selection )->reorder()->get() as $rate ) {
            if ( $gate->allows( $ability, $rate ) ) {
                $ids[] = (int) $rate->id;
            } else {
                ++$denied;
            }
        }

        return [ $ids, $denied ];
    }
}
