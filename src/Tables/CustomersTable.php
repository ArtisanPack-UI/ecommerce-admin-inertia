<?php

/**
 * Customers table.
 *
 * @package    ArtisanPack_UI
 * @subpackage EcommerceAdminInertia
 *
 * @since      1.0.0
 */

declare( strict_types=1 );

namespace ArtisanPackUI\EcommerceAdminInertia\Tables;

use ArtisanPackUI\Ecommerce\Models\Customer;
use ArtisanPackUI\EcommerceAdminInertia\Inertia\Presenters\Customers\CustomerPresenter;
use ArtisanPackUI\EcommerceAdminInertia\Inertia\Presenters\MoneyPresenter;
use ArtisanPackUI\EcommerceAdminInertia\Queries\CustomersQuery;
use ArtisanPackUI\EcommerceAdminInertia\Queries\ResourceQuery;
use ArtisanPackUI\EcommerceAdminInertia\Support\AdminRoutes;
use ArtisanPackUI\EcommerceAdminInertia\Support\MinorUnits;
use ArtisanPackUI\EcommerceAdminInertia\Support\StoreCurrencies;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Number;

/**
 * The customers list (spec §7.4), ported from ecommerce-admin-livewire's
 * `Customers\Index`.
 *
 * Name, email, order count, total spent, last order, marketing consent and
 * whether the customer has an account. Filters: search (name, email,
 * phone), has account, accepts marketing, order-count and spend ranges, and
 * a last-order date range. The only bulk action is export; editing and
 * deleting happen on the customer's page.
 *
 * Rows carry `url`, the customer's page (null when the route is missing).
 *
 * @package    ArtisanPack_UI
 * @subpackage EcommerceAdminInertia
 *
 * @since      1.0.0
 */
class CustomersTable extends ResourceTable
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
        return 'customers';
    }

    /**
     * The customers query.
     *
     * @since 1.0.0
     *
     * @return ResourceQuery
     */
    protected function query(): ResourceQuery
    {
        return new CustomersQuery();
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
        return 'customer.viewAny';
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
        return __( 'Customers' );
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
        return 'customers';
    }

    /**
     * A row's accessible name: the customer's name, or their email.
     *
     * @since 1.0.0
     *
     * @param  Model  $row  The customer.
     *
     * @return string
     */
    protected function rowLabel( Model $row ): string
    {
        return $row instanceof Customer ? ( CustomerPresenter::name( $row ) ?? (string) $row->email ) : (string) $row->getKey();
    }

    /**
     * Extra row data: the customer's page.
     *
     * @since 1.0.0
     *
     * @param  Model  $row  The customer.
     *
     * @return array{url: string|null}
     */
    protected function rowData( Model $row ): array
    {
        return [ 'url' => self::showUrl( $row ) ];
    }

    /**
     * The columns, as in the Livewire customers table.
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
                'component' => 'customerName',
                'value'     => static function ( Customer $customer ): array {
                    $name = CustomerPresenter::name( $customer );

                    return [
                        'name'      => $name,
                        'label'     => $name ?? __( 'No name' ),
                        'linkLabel' => null === $name ? __( 'No name (:email)', [ 'email' => (string) $customer->email ] ) : null,
                        'url'       => self::showUrl( $customer ),
                    ];
                },
                'export'    => static fn ( Customer $customer ): string => CustomerPresenter::name( $customer ) ?? '',
            ],
            [
                'key'      => 'email',
                'label'    => __( 'Email' ),
                'sortable' => true,
                'value'    => static fn ( Customer $customer ): string => (string) $customer->email,
                'export'   => static fn ( Customer $customer ): string => (string) $customer->email,
            ],
            [
                'key'      => 'orders',
                'label'    => __( 'Orders' ),
                'sortable' => true,
                'numeric'  => true,
                'value'    => static fn ( Customer $customer ): string => (string) Number::format( (int) $customer->orders_count, locale: app()->getLocale() ),
                'export'   => static fn ( Customer $customer ): int => (int) $customer->orders_count,
            ],
            [
                'key'       => 'spent',
                'label'     => __( 'Total spent' ),
                'sortable'  => true,
                'numeric'   => true,
                'component' => 'money',
                'value'     => static fn ( Customer $customer ): ?array => MoneyPresenter::present( (int) $customer->total_spent_amount, CustomerPresenter::spentCurrency( $customer ) ),
                'export'    => static fn ( Customer $customer ): string => MinorUnits::toMajor( (int) $customer->total_spent_amount, CustomerPresenter::spentCurrency( $customer ) ),
            ],
            [
                'key'       => 'last_order',
                'label'     => __( 'Last order' ),
                'sortable'  => true,
                'component' => 'customerLastOrder',
                'value'     => static fn ( Customer $customer ): ?array => CustomerPresenter::date( $customer->last_ordered_at ),
                'export'    => static fn ( Customer $customer ): mixed => $customer->last_ordered_at,
            ],
            [
                'key'       => 'marketing',
                'label'     => __( 'Marketing' ),
                'component' => 'customerMarketing',
                'value'     => static fn ( Customer $customer ): array => [
                    'subscribed' => (bool) $customer->accepts_marketing,
                    'label'      => $customer->accepts_marketing ? __( 'Subscribed' ) : __( 'Not subscribed' ),
                ],
                'export'    => static fn ( Customer $customer ): string => $customer->accepts_marketing ? __( 'Yes' ) : __( 'No' ),
            ],
            [
                'key'       => 'account',
                'label'     => __( 'Account' ),
                'component' => 'customerAccount',
                'value'     => static fn ( Customer $customer ): array => [
                    'hasAccount' => null !== $customer->user_id,
                    'label'      => null === $customer->user_id ? __( 'Guest' ) : __( 'Has an account' ),
                ],
                'export'    => static fn ( Customer $customer ): string => null === $customer->user_id ? __( 'Guest' ) : __( 'Has an account' ),
            ],
        ];
    }

    /**
     * The filters, as in the Livewire customers table.
     *
     * @since 1.0.0
     *
     * @return array<int, array<string, mixed>>
     */
    protected function filters(): array
    {
        return [
            [ 'key' => 'has_account', 'label' => __( 'Has an account' ), 'type' => 'boolean' ],
            [ 'key' => 'accepts_marketing', 'label' => __( 'Accepts marketing' ), 'type' => 'boolean' ],
            [ 'key' => 'orders', 'label' => __( 'Number of orders' ), 'type' => 'number-range' ],
            [ 'key' => 'spent', 'label' => __( 'Total spent (:currency)', [ 'currency' => StoreCurrencies::base() ] ), 'type' => 'number-range' ],
            [ 'key' => 'last_order', 'label' => __( 'Last order' ), 'type' => 'date-range' ],
        ];
    }

    /**
     * The bulk actions: export only.
     *
     * @since 1.0.0
     *
     * @return array<int, array<string, mixed>>
     */
    protected function bulkActions(): array
    {
        return [ $this->exportBulkAction() ];
    }

    /**
     * A customer's page, or null when the route is missing.
     *
     * @since 1.0.0
     *
     * @param  Model  $customer  The customer.
     *
     * @return string|null
     */
    private static function showUrl( Model $customer ): ?string
    {
        return AdminRoutes::has( 'customers.show' ) ? AdminRoutes::url( 'customers.show', [ 'customer' => $customer->getKey() ] ) : null;
    }
}
