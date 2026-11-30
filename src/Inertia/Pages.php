<?php

/**
 * Admin page names.
 *
 * @package    ArtisanPack_UI
 * @subpackage EcommerceAdminInertia
 *
 * @since      1.0.0
 */

declare( strict_types=1 );

namespace ArtisanPackUI\EcommerceAdminInertia\Inertia;

/**
 * The stack-neutral names of the admin's Inertia pages.
 *
 * Every page name is `EcommerceAdmin/` followed by the screen's path, which
 * mirrors the ecommerce-admin-livewire component it ports
 * (`Livewire\Orders\Index` becomes `EcommerceAdmin/Orders/Index`). The
 * names carry no file extension or stack, so the same controller serves
 * `@artisanpack-ui/ecommerce-admin-react` and
 * `@artisanpack-ui/ecommerce-admin-vue`: each exports a resolver that maps
 * these names to its own page components.
 *
 * @package    ArtisanPack_UI
 * @subpackage EcommerceAdminInertia
 *
 * @since      1.0.0
 */
final class Pages
{
    /**
     * The prefix every admin page name starts with.
     *
     * @since 1.0.0
     *
     * @var string
     */
    public const PREFIX = 'EcommerceAdmin/';

    /**
     * The dashboard.
     *
     * @since 1.0.0
     *
     * @var string
     */
    public const DASHBOARD = self::PREFIX . 'Dashboard';

    /**
     * The orders list.
     *
     * @since 1.0.0
     *
     * @var string
     */
    public const ORDERS_INDEX = self::PREFIX . 'Orders/Index';

    /**
     * An order's detail page.
     *
     * @since 1.0.0
     *
     * @var string
     */
    public const ORDERS_SHOW = self::PREFIX . 'Orders/Show';

    /**
     * The order statuses (sub-statuses) manager.
     *
     * @since 1.0.0
     *
     * @var string
     */
    public const ORDER_STATUSES_INDEX = self::PREFIX . 'OrderStatuses/Index';

    /**
     * The customers list.
     *
     * @since 1.0.0
     *
     * @var string
     */
    public const CUSTOMERS_INDEX = self::PREFIX . 'Customers/Index';

    /**
     * A customer's detail page.
     *
     * @since 1.0.0
     *
     * @var string
     */
    public const CUSTOMERS_SHOW = self::PREFIX . 'Customers/Show';

    /**
     * The promotions list.
     *
     * @since 1.0.0
     *
     * @var string
     */
    public const PROMOTIONS_INDEX = self::PREFIX . 'Promotions/Index';

    /**
     * The promotion form (create and edit, with the coupons, usage and
     * activity tabs).
     *
     * @since 1.0.0
     *
     * @var string
     */
    public const PROMOTIONS_FORM = self::PREFIX . 'Promotions/Form';

    /**
     * The shipping zones and methods screen.
     *
     * @since 1.0.0
     *
     * @var string
     */
    public const SHIPPING_INDEX = self::PREFIX . 'Shipping/Index';

    /**
     * The tax classes and rates screen.
     *
     * @since 1.0.0
     *
     * @var string
     */
    public const TAX_INDEX = self::PREFIX . 'Tax/Index';

    /**
     * Whether a page name belongs to the admin.
     *
     * @since 1.0.0
     *
     * @param  string  $name  The page name.
     *
     * @return bool
     */
    public static function isAdminPage( string $name ): bool
    {
        return str_starts_with( $name, self::PREFIX ) && strlen( $name ) > strlen( self::PREFIX );
    }
}
