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
     * The products list.
     *
     * @since 1.0.0
     *
     * @var string
     */
    public const PRODUCTS_INDEX = self::PREFIX . 'Products/Index';

    /**
     * The product create/edit form.
     *
     * @since 1.0.0
     *
     * @var string
     */
    public const PRODUCTS_FORM = self::PREFIX . 'Products/Form';

    /**
     * The product CSV import.
     *
     * @since 1.0.0
     *
     * @var string
     */
    public const PRODUCTS_IMPORT = self::PREFIX . 'Products/Import';

    /**
     * The category tree.
     *
     * @since 1.0.0
     *
     * @var string
     */
    public const CATEGORIES_INDEX = self::PREFIX . 'Categories/Index';

    /**
     * The tags list.
     *
     * @since 1.0.0
     *
     * @var string
     */
    public const TAGS_INDEX = self::PREFIX . 'Tags/Index';

    /**
     * The inventory list.
     *
     * @since 1.0.0
     *
     * @var string
     */
    public const INVENTORY_INDEX = self::PREFIX . 'Inventory/Index';

    /**
     * The digital files list.
     *
     * @since 1.0.0
     *
     * @var string
     */
    public const DIGITAL_FILES_INDEX = self::PREFIX . 'DigitalFiles/Index';

    /**
     * The license keys list.
     *
     * @since 1.0.0
     *
     * @var string
     */
    public const LICENSE_KEYS_INDEX = self::PREFIX . 'LicenseKeys/Index';

    /**
     * The reviews moderation list.
     *
     * @since 1.0.0
     *
     * @var string
     */
    public const REVIEWS_INDEX = self::PREFIX . 'Reviews/Index';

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
     * The settings screen (one tab per settings group, custom tab or
     * Satellites).
     *
     * @since 1.0.0
     *
     * @var string
     */
    public const SETTINGS_SHOW = self::PREFIX . 'Settings/Show';

    /**
     * A report: its range and options, key figures, chart and table.
     *
     * @since 1.0.0
     *
     * @var string
     */
    public const REPORTS_SHOW = self::PREFIX . 'Reports/Show';

    /**
     * The kanban boards list.
     *
     * @since 1.0.0
     *
     * @var string
     */
    public const KANBAN_BOARDS_INDEX = self::PREFIX . 'KanbanBoards/Index';

    /**
     * A kanban board's page (details, routing rules, columns and automations).
     *
     * @since 1.0.0
     *
     * @var string
     */
    public const KANBAN_BOARDS_EDIT = self::PREFIX . 'KanbanBoards/Edit';

    /**
     * The notification templates list.
     *
     * @since 1.0.0
     *
     * @var string
     */
    public const NOTIFICATIONS_INDEX = self::PREFIX . 'Notifications/Index';

    /**
     * The notification template editor.
     *
     * @since 1.0.0
     *
     * @var string
     */
    public const NOTIFICATIONS_EDIT = self::PREFIX . 'Notifications/Edit';

    /**
     * The webhook subscriptions list.
     *
     * @since 1.0.0
     *
     * @var string
     */
    public const WEBHOOKS_INDEX = self::PREFIX . 'Webhooks/Index';

    /**
     * A webhook subscription's page, with its deliveries log.
     *
     * @since 1.0.0
     *
     * @var string
     */
    public const WEBHOOKS_SHOW = self::PREFIX . 'Webhooks/Show';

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
