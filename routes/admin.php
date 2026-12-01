<?php

/**
 * Admin routes.
 *
 * Every route is a controller action, so the routes survive `route:cache`.
 * Paths sit under `admin.route_prefix` and names under
 * `admin.route_name_prefix` (`artisanpack.ecommerce.admin.` by default, the
 * names ecommerce-admin-livewire uses). Every route runs
 * `admin.middleware`, then the access check, the mutation limiter (which
 * counts only writes) and the admin's Inertia middleware. They are named by
 * class, not by their `ecommerce-admin.*` aliases, which
 * ecommerce-admin-livewire registers too.
 *
 * @package    ArtisanPack_UI
 * @subpackage EcommerceAdminInertia
 *
 * @since      1.0.0
 */

declare( strict_types=1 );

use ArtisanPackUI\EcommerceAdminInertia\Http\Controllers\CategoriesController;
use ArtisanPackUI\EcommerceAdminInertia\Http\Controllers\CustomerAddressesController;
use ArtisanPackUI\EcommerceAdminInertia\Http\Controllers\CustomerPreferencesController;
use ArtisanPackUI\EcommerceAdminInertia\Http\Controllers\CustomersController;
use ArtisanPackUI\EcommerceAdminInertia\Http\Controllers\DashboardController;
use ArtisanPackUI\EcommerceAdminInertia\Http\Controllers\DigitalFilesController;
use ArtisanPackUI\EcommerceAdminInertia\Http\Controllers\InventoryController;
use ArtisanPackUI\EcommerceAdminInertia\Http\Controllers\KanbanAutomationsController;
use ArtisanPackUI\EcommerceAdminInertia\Http\Controllers\KanbanBoardsController;
use ArtisanPackUI\EcommerceAdminInertia\Http\Controllers\KanbanColumnsController;
use ArtisanPackUI\EcommerceAdminInertia\Http\Controllers\LicenseKeysController;
use ArtisanPackUI\EcommerceAdminInertia\Http\Controllers\NavigationController;
use ArtisanPackUI\EcommerceAdminInertia\Http\Controllers\NotesController;
use ArtisanPackUI\EcommerceAdminInertia\Http\Controllers\NotificationsController;
use ArtisanPackUI\EcommerceAdminInertia\Http\Controllers\OrderBoardsController;
use ArtisanPackUI\EcommerceAdminInertia\Http\Controllers\OrderEditsController;
use ArtisanPackUI\EcommerceAdminInertia\Http\Controllers\OrderRefundsController;
use ArtisanPackUI\EcommerceAdminInertia\Http\Controllers\OrdersController;
use ArtisanPackUI\EcommerceAdminInertia\Http\Controllers\OrderShipmentsController;
use ArtisanPackUI\EcommerceAdminInertia\Http\Controllers\OrderStatusController;
use ArtisanPackUI\EcommerceAdminInertia\Http\Controllers\OrderStatusesController;
use ArtisanPackUI\EcommerceAdminInertia\Http\Controllers\PickerController;
use ArtisanPackUI\EcommerceAdminInertia\Http\Controllers\ProductImportsController;
use ArtisanPackUI\EcommerceAdminInertia\Http\Controllers\ProductsController;
use ArtisanPackUI\EcommerceAdminInertia\Http\Controllers\PromotionCouponsController;
use ArtisanPackUI\EcommerceAdminInertia\Http\Controllers\PromotionsController;
use ArtisanPackUI\EcommerceAdminInertia\Http\Controllers\ReportsController;
use ArtisanPackUI\EcommerceAdminInertia\Http\Controllers\ReviewsController;
use ArtisanPackUI\EcommerceAdminInertia\Http\Controllers\SettingsController;
use ArtisanPackUI\EcommerceAdminInertia\Http\Controllers\ShippingController;
use ArtisanPackUI\EcommerceAdminInertia\Http\Controllers\ShippingMethodsController;
use ArtisanPackUI\EcommerceAdminInertia\Http\Controllers\SpotlightController;
use ArtisanPackUI\EcommerceAdminInertia\Http\Controllers\TagsController;
use ArtisanPackUI\EcommerceAdminInertia\Http\Controllers\TaxClassesController;
use ArtisanPackUI\EcommerceAdminInertia\Http\Controllers\TaxController;
use ArtisanPackUI\EcommerceAdminInertia\Http\Controllers\TaxImportController;
use ArtisanPackUI\EcommerceAdminInertia\Http\Controllers\TimelineController;
use ArtisanPackUI\EcommerceAdminInertia\Http\Controllers\WebhookDeliveriesController;
use ArtisanPackUI\EcommerceAdminInertia\Http\Controllers\WebhooksController;
use ArtisanPackUI\EcommerceAdminInertia\Http\Middleware\EnsureAdminAccess;
use ArtisanPackUI\EcommerceAdminInertia\Http\Middleware\HandleAdminInertiaRequests;
use ArtisanPackUI\EcommerceAdminInertia\Http\Middleware\ThrottleAdminMutations;
use ArtisanPackUI\EcommerceAdminInertia\Support\AdminRoutes;
use ArtisanPackUI\EcommerceAdminInertia\Support\Subjects;
use ArtisanPackUI\EcommerceAdminInertia\Tables\ResourceTableRoutes;
use Illuminate\Support\Facades\Route;

Route::prefix( AdminRoutes::pathPrefix() )
    ->middleware( [
        ...(array) config( 'artisanpack.ecommerce-admin-inertia.admin.middleware', [ 'web', 'auth' ] ),
        EnsureAdminAccess::class,
        ThrottleAdminMutations::class,
        HandleAdminInertiaRequests::class,
    ] )
    ->name( AdminRoutes::prefix() )
    ->group( static function (): void {
        Route::get( '/', [ DashboardController::class, 'show' ] )->name( 'dashboard' );

        // The command palette's search, behind the full admin middleware
        // (2FA, verified, password confirmation, ...).
        Route::get( 'spotlight', [ SpotlightController::class, 'search' ] )->name( 'spotlight' );

        // The sidebar navigation with fresh badge counts (JSON).
        Route::get( 'nav', [ NavigationController::class, 'index' ] )->name( 'nav' );

        // Entity pickers search as the user types (JSON).
        Route::get( 'pickers/{type}', [ PickerController::class, 'search' ] )->where( 'type', '[A-Za-z0-9_-]+' )->name( 'pickers.search' );

        // Notes on an order or customer, and any subject's timeline (JSON).
        Route::post( 'notes/{subjectType}/{subject}', [ NotesController::class, 'store' ] )
            ->where( 'subjectType', 'order|customer' )->whereNumber( 'subject' )->name( 'notes.store' );
        Route::delete( 'notes/{subjectType}/{subject}/{note}', [ NotesController::class, 'destroy' ] )
            ->where( 'subjectType', 'order|customer' )->whereNumber( [ 'subject', 'note' ] )->name( 'notes.destroy' );
        Route::get( 'timeline/{subjectType}/{subject}', [ TimelineController::class, 'index' ] )
            ->where( 'subjectType', Subjects::PATTERN )->whereNumber( 'subject' )->name( 'timeline.index' );

        // Orders: the list (with its bulk and export routes) and an order's page.
        Route::get( 'orders', [ OrdersController::class, 'index' ] )->name( 'orders.index' );
        ResourceTableRoutes::register( 'orders', OrdersController::class );
        Route::get( 'orders/{order}', [ OrdersController::class, 'show' ] )->whereNumber( 'order' )->name( 'orders.show' );

        // The order page's panels: status, boards, fulfillment, refunds and edits.
        Route::prefix( 'orders/{order}' )->whereNumber( 'order' )->name( 'orders.' )->group( static function (): void {
            Route::post( 'status', [ OrderStatusController::class, 'update' ] )->name( 'status.update' );
            Route::post( 'substatus', [ OrderStatusController::class, 'substatus' ] )->name( 'substatus.update' );
            Route::post( 'cancel', [ OrderStatusController::class, 'cancel' ] )->name( 'cancel' );

            Route::post( 'boards', [ OrderBoardsController::class, 'store' ] )->name( 'boards.store' );
            Route::delete( 'boards/{board}', [ OrderBoardsController::class, 'destroy' ] )->whereNumber( 'board' )->name( 'boards.destroy' );

            Route::post( 'shipments', [ OrderShipmentsController::class, 'store' ] )->name( 'shipments.store' );
            Route::patch( 'shipments/{shipment}/tracking', [ OrderShipmentsController::class, 'tracking' ] )->whereNumber( 'shipment' )->name( 'shipments.tracking' );
            Route::post( 'shipments/{shipment}/label', [ OrderShipmentsController::class, 'label' ] )->whereNumber( 'shipment' )->name( 'shipments.label' );

            Route::post( 'refunds', [ OrderRefundsController::class, 'store' ] )->name( 'refunds.store' );

            Route::get( 'edits/product', [ OrderEditsController::class, 'product' ] )->name( 'edits.product' );
            Route::post( 'edits/preview', [ OrderEditsController::class, 'preview' ] )
                ->defaults( ThrottleAdminMutations::READ_DEFAULT, true )->name( 'edits.preview' );
            Route::post( 'edits', [ OrderEditsController::class, 'store' ] )->name( 'edits.store' );
            Route::post( 'edits/{edit}/rollback', [ OrderEditsController::class, 'rollback' ] )->whereNumber( 'edit' )->name( 'edits.rollback' );
        } );

        // Order statuses: the sub-statuses of each system status.
        Route::get( 'order-statuses', [ OrderStatusesController::class, 'index' ] )->name( 'order-statuses.index' );
        Route::post( 'order-statuses', [ OrderStatusesController::class, 'store' ] )->name( 'order-statuses.store' );
        Route::put( 'order-statuses/{substatus}', [ OrderStatusesController::class, 'update' ] )->whereNumber( 'substatus' )->name( 'order-statuses.update' );
        Route::post( 'order-statuses/{substatus}/move', [ OrderStatusesController::class, 'move' ] )->whereNumber( 'substatus' )->name( 'order-statuses.move' );
        Route::get( 'order-statuses/{substatus}/delete', [ OrderStatusesController::class, 'deletion' ] )->whereNumber( 'substatus' )->name( 'order-statuses.deletion' );
        Route::delete( 'order-statuses/{substatus}', [ OrderStatusesController::class, 'destroy' ] )->whereNumber( 'substatus' )->name( 'order-statuses.destroy' );

        // Products: the list (with its bulk, export and catalog export
        // routes), the form, a product's variants for the grouped and bundled
        // panels (JSON), and the CSV import with its polled progress (JSON).
        Route::get( 'products', [ ProductsController::class, 'index' ] )->name( 'products.index' );
        ResourceTableRoutes::register( 'products', ProductsController::class );
        Route::get( 'products/export-catalog', [ ProductsController::class, 'exportCatalog' ] )->name( 'products.export-catalog' );
        Route::get( 'products/create', [ ProductsController::class, 'create' ] )->name( 'products.create' );
        Route::post( 'products', [ ProductsController::class, 'store' ] )->name( 'products.store' );
        Route::get( 'products/import', [ ProductImportsController::class, 'show' ] )->name( 'products.import' );
        Route::post( 'products/import', [ ProductImportsController::class, 'upload' ] )->name( 'products.import.upload' );
        Route::get( 'products/import/sample', [ ProductImportsController::class, 'sample' ] )->name( 'products.import.sample' );
        Route::prefix( 'products/import/{import}' )->whereUuid( 'import' )->name( 'products.import.' )->group( static function (): void {
            Route::post( 'check', [ ProductImportsController::class, 'check' ] )->name( 'check' );
            Route::post( 'mapping', [ ProductImportsController::class, 'editMapping' ] )->name( 'edit-mapping' );
            Route::post( 'apply', [ ProductImportsController::class, 'apply' ] )->name( 'apply' );
            Route::post( 'resume', [ ProductImportsController::class, 'resume' ] )->name( 'resume' );
            Route::delete( '/', [ ProductImportsController::class, 'discard' ] )->name( 'discard' );
            Route::get( 'errors', [ ProductImportsController::class, 'errors' ] )->name( 'errors' );
            Route::get( 'progress', [ ProductImportsController::class, 'progress' ] )->name( 'progress' );
        } );
        Route::get( 'products/{product}/edit', [ ProductsController::class, 'edit' ] )->whereNumber( 'product' )->name( 'products.edit' );
        Route::put( 'products/{product}', [ ProductsController::class, 'update' ] )->whereNumber( 'product' )->name( 'products.update' );
        Route::get( 'products/{product}/variants', [ ProductsController::class, 'variants' ] )->whereNumber( 'product' )->name( 'products.variants' );

        // Catalog lists: categories, tags, inventory, digital files, license keys and reviews.
        Route::get( 'categories', [ CategoriesController::class, 'index' ] )->name( 'categories.index' );
        Route::post( 'categories', [ CategoriesController::class, 'store' ] )->name( 'categories.store' );
        Route::get( 'categories/{category}/edit', [ CategoriesController::class, 'edit' ] )->whereNumber( 'category' )->name( 'categories.edit' );
        Route::put( 'categories/{category}', [ CategoriesController::class, 'update' ] )->whereNumber( 'category' )->name( 'categories.update' );
        Route::post( 'categories/{category}/move', [ CategoriesController::class, 'move' ] )->whereNumber( 'category' )->name( 'categories.move' );
        Route::get( 'categories/{category}/delete', [ CategoriesController::class, 'deletion' ] )->whereNumber( 'category' )->name( 'categories.deletion' );
        Route::delete( 'categories/{category}', [ CategoriesController::class, 'destroy' ] )->whereNumber( 'category' )->name( 'categories.destroy' );

        Route::get( 'tags', [ TagsController::class, 'index' ] )->name( 'tags.index' );
        ResourceTableRoutes::register( 'tags', TagsController::class );
        Route::post( 'tags', [ TagsController::class, 'store' ] )->name( 'tags.store' );
        Route::get( 'tags/merge', [ TagsController::class, 'merge' ] )->name( 'tags.merge' );
        Route::patch( 'tags/{tag}', [ TagsController::class, 'update' ] )->whereNumber( 'tag' )->name( 'tags.update' );

        Route::get( 'inventory', [ InventoryController::class, 'index' ] )->name( 'inventory.index' );
        ResourceTableRoutes::register( 'inventory', InventoryController::class );
        Route::get( 'inventory/{item}/adjust', [ InventoryController::class, 'adjustment' ] )->whereNumber( 'item' )->name( 'inventory.adjustment' );
        Route::post( 'inventory/{item}/adjust', [ InventoryController::class, 'adjust' ] )->whereNumber( 'item' )->name( 'inventory.adjust' );
        Route::patch( 'inventory/{item}/threshold', [ InventoryController::class, 'threshold' ] )->whereNumber( 'item' )->name( 'inventory.threshold' );
        Route::patch( 'inventory/{item}/backorder', [ InventoryController::class, 'backorder' ] )->whereNumber( 'item' )->name( 'inventory.backorder' );
        Route::post( 'inventory/bulk-adjust/check', [ InventoryController::class, 'checkBulkAdjust' ] )->name( 'inventory.bulk-adjust.check' );
        Route::post( 'inventory/bulk-adjust', [ InventoryController::class, 'applyBulkAdjust' ] )->name( 'inventory.bulk-adjust.apply' );

        Route::get( 'digital-files', [ DigitalFilesController::class, 'index' ] )->name( 'digital-files.index' );
        ResourceTableRoutes::register( 'digital-files', DigitalFilesController::class );
        Route::post( 'digital-files', [ DigitalFilesController::class, 'store' ] )->name( 'digital-files.store' );
        Route::get( 'digital-files/variants', [ DigitalFilesController::class, 'variants' ] )->name( 'digital-files.variants' );
        Route::get( 'digital-files/{file}/edit', [ DigitalFilesController::class, 'edit' ] )->whereNumber( 'file' )->name( 'digital-files.edit' );
        Route::put( 'digital-files/{file}', [ DigitalFilesController::class, 'update' ] )->whereNumber( 'file' )->name( 'digital-files.update' );

        Route::get( 'license-keys', [ LicenseKeysController::class, 'index' ] )->name( 'license-keys.index' );
        ResourceTableRoutes::register( 'license-keys', LicenseKeysController::class );
        Route::get( 'license-keys/{key}/activations', [ LicenseKeysController::class, 'activations' ] )->whereNumber( 'key' )->name( 'license-keys.activations' );
        Route::post( 'license-keys/{key}/revoke', [ LicenseKeysController::class, 'revoke' ] )->whereNumber( 'key' )->name( 'license-keys.revoke' );
        Route::delete( 'license-keys/{key}/activations/{activation}', [ LicenseKeysController::class, 'deactivate' ] )
            ->whereNumber( [ 'key', 'activation' ] )->name( 'license-keys.activations.destroy' );

        Route::get( 'reviews', [ ReviewsController::class, 'index' ] )->name( 'reviews.index' );
        ResourceTableRoutes::register( 'reviews', ReviewsController::class );
        Route::get( 'reviews/{review}', [ ReviewsController::class, 'show' ] )->whereNumber( 'review' )->name( 'reviews.show' );
        Route::post( 'reviews/{review}/moderate', [ ReviewsController::class, 'moderate' ] )->whereNumber( 'review' )->name( 'reviews.moderate' );
        Route::post( 'reviews/{review}/reject', [ ReviewsController::class, 'reject' ] )->whereNumber( 'review' )->name( 'reviews.reject' );

        // Customers: the list (with its bulk and export routes), a customer's
        // page, its details edit and delete, and its tabs' writes.
        Route::get( 'customers', [ CustomersController::class, 'index' ] )->name( 'customers.index' );
        ResourceTableRoutes::register( 'customers', CustomersController::class );
        Route::get( 'customers/{customer}', [ CustomersController::class, 'show' ] )->whereNumber( 'customer' )->name( 'customers.show' );
        Route::prefix( 'customers/{customer}' )->whereNumber( 'customer' )->name( 'customers.' )->group( static function (): void {
            Route::patch( '/', [ CustomersController::class, 'update' ] )->name( 'update' );
            Route::delete( '/', [ CustomersController::class, 'destroy' ] )->name( 'destroy' );

            Route::post( 'addresses', [ CustomerAddressesController::class, 'store' ] )->name( 'addresses.store' );
            Route::patch( 'addresses/{address}', [ CustomerAddressesController::class, 'update' ] )->whereNumber( 'address' )->name( 'addresses.update' );
            Route::post( 'addresses/{address}/default', [ CustomerAddressesController::class, 'makeDefault' ] )->whereNumber( 'address' )->name( 'addresses.default' );
            Route::delete( 'addresses/{address}', [ CustomerAddressesController::class, 'destroy' ] )->whereNumber( 'address' )->name( 'addresses.destroy' );

            Route::put( 'preferences', [ CustomerPreferencesController::class, 'update' ] )->name( 'preferences.update' );
        } );

        // Promotions: the list (with its bulk and export routes), the
        // form, the rule summary preview (JSON) and a promotion's coupon codes.
        Route::get( 'promotions', [ PromotionsController::class, 'index' ] )->name( 'promotions.index' );
        ResourceTableRoutes::register( 'promotions', PromotionsController::class );
        Route::get( 'promotions/create', [ PromotionsController::class, 'create' ] )->name( 'promotions.create' );
        Route::post( 'promotions', [ PromotionsController::class, 'store' ] )->name( 'promotions.store' );
        Route::post( 'promotions/rules/summary', [ PromotionsController::class, 'summary' ] )
            ->defaults( ThrottleAdminMutations::READ_DEFAULT, true )->name( 'promotions.rules.summary' );
        Route::get( 'promotions/{promotion}/edit', [ PromotionsController::class, 'edit' ] )->whereNumber( 'promotion' )->name( 'promotions.edit' );
        Route::put( 'promotions/{promotion}', [ PromotionsController::class, 'update' ] )->whereNumber( 'promotion' )->name( 'promotions.update' );

        Route::prefix( 'promotions/{promotion}/coupons' )->whereNumber( 'promotion' )->name( 'promotions.coupons.' )->group( static function (): void {
            Route::post( '/', [ PromotionCouponsController::class, 'store' ] )->name( 'store' );
            Route::post( 'generate', [ PromotionCouponsController::class, 'generate' ] )->name( 'generate' );
            Route::get( 'export', [ PromotionCouponsController::class, 'export' ] )->name( 'export' );
            Route::patch( '{coupon}', [ PromotionCouponsController::class, 'update' ] )->whereNumber( 'coupon' )->name( 'update' );
            Route::delete( '{coupon}', [ PromotionCouponsController::class, 'destroy' ] )->whereNumber( 'coupon' )->name( 'destroy' );
        } );

        // Shipping: zones in match order, and each zone's methods.
        Route::get( 'shipping', [ ShippingController::class, 'index' ] )->name( 'shipping.index' );
        Route::post( 'shipping/zones', [ ShippingController::class, 'store' ] )->name( 'shipping.zones.store' );
        Route::put( 'shipping/zones/{zone}', [ ShippingController::class, 'update' ] )->whereNumber( 'zone' )->name( 'shipping.zones.update' );
        Route::get( 'shipping/zones/{zone}/delete', [ ShippingController::class, 'deletion' ] )->whereNumber( 'zone' )->name( 'shipping.zones.deletion' );
        Route::delete( 'shipping/zones/{zone}', [ ShippingController::class, 'destroy' ] )->whereNumber( 'zone' )->name( 'shipping.zones.destroy' );
        Route::get( 'shipping/methods/config', [ ShippingMethodsController::class, 'config' ] )->name( 'shipping.methods.config' );
        Route::post( 'shipping/zones/{zone}/methods', [ ShippingMethodsController::class, 'store' ] )->whereNumber( 'zone' )->name( 'shipping.methods.store' );
        Route::put( 'shipping/methods/{method}', [ ShippingMethodsController::class, 'update' ] )->whereNumber( 'method' )->name( 'shipping.methods.update' );
        Route::post( 'shipping/methods/{method}/move', [ ShippingMethodsController::class, 'move' ] )->whereNumber( 'method' )->name( 'shipping.methods.move' );
        Route::get( 'shipping/methods/{method}/delete', [ ShippingMethodsController::class, 'deletion' ] )->whereNumber( 'method' )->name( 'shipping.methods.deletion' );
        Route::delete( 'shipping/methods/{method}', [ ShippingMethodsController::class, 'destroy' ] )->whereNumber( 'method' )->name( 'shipping.methods.destroy' );

        // Tax: the classes, the rates table (with its bulk and export
        // routes) and the rates CSV import, which checks a file before it
        // applies it.
        Route::get( 'tax', [ TaxController::class, 'index' ] )->name( 'tax.index' );
        ResourceTableRoutes::register( 'tax', TaxController::class );
        Route::post( 'tax/rates', [ TaxController::class, 'store' ] )->name( 'tax.rates.store' );
        Route::get( 'tax/rates/download', [ TaxController::class, 'download' ] )->name( 'tax.rates.download' );
        Route::put( 'tax/rates/{rate}', [ TaxController::class, 'update' ] )->whereNumber( 'rate' )->name( 'tax.rates.update' );
        Route::post( 'tax/classes', [ TaxClassesController::class, 'store' ] )->name( 'tax.classes.store' );
        Route::put( 'tax/classes/{class}', [ TaxClassesController::class, 'update' ] )->whereNumber( 'class' )->name( 'tax.classes.update' );
        Route::get( 'tax/classes/{class}/delete', [ TaxClassesController::class, 'deletion' ] )->whereNumber( 'class' )->name( 'tax.classes.deletion' );
        Route::delete( 'tax/classes/{class}', [ TaxClassesController::class, 'destroy' ] )->whereNumber( 'class' )->name( 'tax.classes.destroy' );
        Route::post( 'tax/import/check', [ TaxImportController::class, 'check' ] )->name( 'tax.import.check' );
        Route::post( 'tax/import', [ TaxImportController::class, 'store' ] )->name( 'tax.import.store' );
        Route::get( 'tax/import/sample', [ TaxImportController::class, 'sample' ] )->name( 'tax.import.sample' );

        // Settings: one tab per settings group, custom tab or Satellites; a
        // group's form saves here, and a changed setting resets to its default.
        Route::get( 'settings/{group}', [ SettingsController::class, 'show' ] )->where( 'group', '[a-z0-9_-]+' )->name( 'settings.show' );
        Route::put( 'settings/{group}', [ SettingsController::class, 'update' ] )->where( 'group', '[a-z0-9_-]+' )->name( 'settings.update' );
        Route::post( 'settings/{group}/reset', [ SettingsController::class, 'reset' ] )->where( 'group', '[a-z0-9_-]+' )->name( 'settings.reset' );

        // Reports: one report on the shared frame, its range and options in
        // the query string, and its table as CSV.
        Route::get( 'reports/{report}', [ ReportsController::class, 'show' ] )->where( 'report', '[a-z0-9_-]+' )->name( 'reports.show' );
        Route::get( 'reports/{report}/export', [ ReportsController::class, 'export' ] )->where( 'report', '[a-z0-9_-]+' )->name( 'reports.export' );

        // Kanban boards: the list (create, make default, reorder, delete), a
        // board's page with its routing rules, the rule summary preview
        // (JSON), and the board's columns and automations.
        Route::get( 'kanban-boards', [ KanbanBoardsController::class, 'index' ] )->name( 'kanban-boards.index' );
        Route::post( 'kanban-boards', [ KanbanBoardsController::class, 'store' ] )->name( 'kanban-boards.store' );
        Route::post( 'kanban-boards/rules/summary', [ KanbanBoardsController::class, 'summary' ] )
            ->defaults( ThrottleAdminMutations::READ_DEFAULT, true )->name( 'kanban-boards.rules.summary' );
        Route::get( 'kanban-boards/{board}/edit', [ KanbanBoardsController::class, 'edit' ] )->whereNumber( 'board' )->name( 'kanban-boards.edit' );
        Route::prefix( 'kanban-boards/{board}' )->whereNumber( 'board' )->name( 'kanban-boards.' )->group( static function (): void {
            Route::put( '/', [ KanbanBoardsController::class, 'update' ] )->name( 'update' );
            Route::post( 'default', [ KanbanBoardsController::class, 'makeDefault' ] )->name( 'default' );
            Route::post( 'move', [ KanbanBoardsController::class, 'move' ] )->name( 'move' );
            Route::get( 'delete', [ KanbanBoardsController::class, 'deletion' ] )->name( 'deletion' );
            Route::delete( '/', [ KanbanBoardsController::class, 'destroy' ] )->name( 'destroy' );

            Route::post( 'columns', [ KanbanColumnsController::class, 'store' ] )->name( 'columns.store' );
            Route::put( 'columns/{column}', [ KanbanColumnsController::class, 'update' ] )->whereNumber( 'column' )->name( 'columns.update' );
            Route::post( 'columns/{column}/move', [ KanbanColumnsController::class, 'move' ] )->whereNumber( 'column' )->name( 'columns.move' );
            Route::get( 'columns/{column}/delete', [ KanbanColumnsController::class, 'deletion' ] )->whereNumber( 'column' )->name( 'columns.deletion' );
            Route::delete( 'columns/{column}', [ KanbanColumnsController::class, 'destroy' ] )->whereNumber( 'column' )->name( 'columns.destroy' );

            Route::get( 'automations/config', [ KanbanAutomationsController::class, 'config' ] )->name( 'automations.config' );
            Route::post( 'automations', [ KanbanAutomationsController::class, 'store' ] )->name( 'automations.store' );
            Route::put( 'automations/{automation}', [ KanbanAutomationsController::class, 'update' ] )->whereNumber( 'automation' )->name( 'automations.update' );
            Route::post( 'automations/{automation}/toggle', [ KanbanAutomationsController::class, 'toggle' ] )->whereNumber( 'automation' )->name( 'automations.toggle' );
            Route::get( 'automations/{automation}/delete', [ KanbanAutomationsController::class, 'deletion' ] )->whereNumber( 'automation' )->name( 'automations.deletion' );
            Route::delete( 'automations/{automation}', [ KanbanAutomationsController::class, 'destroy' ] )->whereNumber( 'automation' )->name( 'automations.destroy' );
        } );

        // Notifications: the templates list and a template's editor, with its
        // live preview (JSON), save, on/off, reset, translations and test send.
        Route::get( 'notifications', [ NotificationsController::class, 'index' ] )->name( 'notifications.index' );
        Route::get( 'notifications/{template}/edit', [ NotificationsController::class, 'edit' ] )->whereNumber( 'template' )->name( 'notifications.edit' );
        Route::prefix( 'notifications/{template}' )->whereNumber( 'template' )->name( 'notifications.' )->group( static function (): void {
            Route::put( '/', [ NotificationsController::class, 'update' ] )->name( 'update' );
            Route::post( 'preview', [ NotificationsController::class, 'preview' ] )
                ->defaults( ThrottleAdminMutations::READ_DEFAULT, true )->name( 'preview' );
            Route::patch( 'active', [ NotificationsController::class, 'active' ] )->name( 'active' );
            Route::post( 'reset', [ NotificationsController::class, 'reset' ] )->name( 'reset' );
            Route::post( 'translations', [ NotificationsController::class, 'storeTranslation' ] )->name( 'translations.store' );
            Route::post( 'test', [ NotificationsController::class, 'test' ] )->name( 'test' );
        } );

        // Webhooks: the subscriptions list (with its bulk and export routes)
        // and a subscription's page with its deliveries log, a delivery's
        // drawer (JSON) and replay.
        Route::get( 'webhooks', [ WebhooksController::class, 'index' ] )->name( 'webhooks.index' );
        ResourceTableRoutes::register( 'webhooks', WebhooksController::class );
        Route::post( 'webhooks', [ WebhooksController::class, 'store' ] )->name( 'webhooks.store' );
        Route::get( 'webhooks/{subscription}', [ WebhooksController::class, 'show' ] )->whereNumber( 'subscription' )->name( 'webhooks.show' );
        Route::prefix( 'webhooks/{subscription}' )->whereNumber( 'subscription' )->name( 'webhooks.' )->group( static function (): void {
            Route::put( '/', [ WebhooksController::class, 'update' ] )->name( 'update' );
            Route::delete( '/', [ WebhooksController::class, 'destroy' ] )->name( 'destroy' );
            Route::post( 'rotate', [ WebhooksController::class, 'rotate' ] )->name( 'rotate' );
            Route::post( 'enable', [ WebhooksController::class, 'enable' ] )->name( 'enable' );
            Route::post( 'send-missed', [ WebhooksController::class, 'sendMissed' ] )->name( 'send-missed' );

            Route::post( 'deliveries/bulk', [ WebhookDeliveriesController::class, 'bulk' ] )->name( 'deliveries.bulk' );
            Route::get( 'deliveries/export', [ WebhookDeliveriesController::class, 'export' ] )->name( 'deliveries.export' );
            Route::get( 'deliveries/{delivery}', [ WebhookDeliveriesController::class, 'show' ] )->whereNumber( 'delivery' )->name( 'deliveries.show' );
            Route::post( 'deliveries/{delivery}/replay', [ WebhookDeliveriesController::class, 'replay' ] )->whereNumber( 'delivery' )->name( 'deliveries.replay' );
        } );
    } );
