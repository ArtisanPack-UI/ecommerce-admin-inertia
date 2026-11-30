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

use ArtisanPackUI\EcommerceAdminInertia\Http\Controllers\CustomerAddressesController;
use ArtisanPackUI\EcommerceAdminInertia\Http\Controllers\CustomerPreferencesController;
use ArtisanPackUI\EcommerceAdminInertia\Http\Controllers\CustomersController;
use ArtisanPackUI\EcommerceAdminInertia\Http\Controllers\DashboardController;
use ArtisanPackUI\EcommerceAdminInertia\Http\Controllers\NavigationController;
use ArtisanPackUI\EcommerceAdminInertia\Http\Controllers\NotesController;
use ArtisanPackUI\EcommerceAdminInertia\Http\Controllers\OrderBoardsController;
use ArtisanPackUI\EcommerceAdminInertia\Http\Controllers\OrderEditsController;
use ArtisanPackUI\EcommerceAdminInertia\Http\Controllers\OrderRefundsController;
use ArtisanPackUI\EcommerceAdminInertia\Http\Controllers\OrdersController;
use ArtisanPackUI\EcommerceAdminInertia\Http\Controllers\OrderShipmentsController;
use ArtisanPackUI\EcommerceAdminInertia\Http\Controllers\OrderStatusController;
use ArtisanPackUI\EcommerceAdminInertia\Http\Controllers\OrderStatusesController;
use ArtisanPackUI\EcommerceAdminInertia\Http\Controllers\PickerController;
use ArtisanPackUI\EcommerceAdminInertia\Http\Controllers\ShippingController;
use ArtisanPackUI\EcommerceAdminInertia\Http\Controllers\ShippingMethodsController;

use ArtisanPackUI\EcommerceAdminInertia\Http\Controllers\PromotionCouponsController;
use ArtisanPackUI\EcommerceAdminInertia\Http\Controllers\PromotionsController;
use ArtisanPackUI\EcommerceAdminInertia\Http\Controllers\SpotlightController;
use ArtisanPackUI\EcommerceAdminInertia\Http\Controllers\TaxClassesController;
use ArtisanPackUI\EcommerceAdminInertia\Http\Controllers\TaxController;
use ArtisanPackUI\EcommerceAdminInertia\Http\Controllers\TaxImportController;
use ArtisanPackUI\EcommerceAdminInertia\Http\Controllers\TimelineController;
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

        // Shipping (#10): zones in match order, and each zone's methods.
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

        // Tax (#10): the classes, the rates table (with its bulk and export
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
        Route::post( 'tax/import/check', [ TaxImportController::class, 'check' ] )
            ->defaults( ThrottleAdminMutations::READ_DEFAULT, true )->name( 'tax.import.check' );
        Route::post( 'tax/import', [ TaxImportController::class, 'store' ] )->name( 'tax.import.store' );
        Route::get( 'tax/import/sample', [ TaxImportController::class, 'sample' ] )->name( 'tax.import.sample' );

        // Promotions (#9): the list (with its bulk and export routes), the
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
    } );
