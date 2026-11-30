<?php

declare( strict_types=1 );

use ArtisanPackUI\EcommerceAdminInertia\Support\AdminBroadcasts;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Gate;
use Inertia\Testing\AssertableInertia as Assert;

beforeEach( function (): void {
    grantAbilities( [ 'order.viewAny', 'order.view', 'product.viewAny', 'webhookSubscription.viewAny', 'report.view', 'inventory.viewAny', 'review.viewAny' ] );
    $this->actingAs( $this->user = makeUser() );

    config()->set( 'artisanpack.ecommerce-admin-inertia.realtime.enabled', true );
    config()->set( 'artisanpack.ecommerce.graphql.subscriptions', true );
} );

afterEach( function (): void {
    AdminBroadcasts::fakeGraphQl( null );
} );

it( 'is off when the engine has no admin channel (rebing/graphql-laravel missing)', function (): void {
    expect( AdminBroadcasts::enabled( $this->user ) )->toBeTrue();

    AdminBroadcasts::fakeGraphQl( false );

    expect( AdminBroadcasts::enabled( $this->user ) )->toBeFalse()
        ->and( AdminBroadcasts::graphQlInstalled() )->toBeFalse();

    AdminBroadcasts::fakeGraphQl( null );

    expect( AdminBroadcasts::graphQlInstalled() )->toBe( class_exists( Rebing\GraphQL\GraphQL::class ) );
} );

it( 'is on only when every condition holds', function (): void {
    expect( AdminBroadcasts::enabled( $this->user ) )->toBeTrue()
        ->and( AdminBroadcasts::enabled( null ) )->toBeFalse();

    config()->set( 'artisanpack.ecommerce.graphql.subscriptions', false );
    expect( AdminBroadcasts::enabled( $this->user ) )->toBeFalse();

    config()->set( 'artisanpack.ecommerce.graphql.subscriptions', true );
    Gate::define( 'ecommerce.webhookSubscription.viewAny', static fn (): bool => false );
    expect( AdminBroadcasts::enabled( $this->user ) )->toBeFalse();
} );

it( 'is off by default', function (): void {
    config()->set( 'artisanpack.ecommerce-admin-inertia.realtime.enabled', false );

    $this->get( route( 'artisanpack.ecommerce.admin.dashboard' ) )
        ->assertInertia( fn ( Assert $page ) => $page
            ->where( 'ecommerceAdmin.realtime.enabled', false )
            ->where( 'broadcasts', [] ) );
} );

it( 'shares the channel, the Echo event names and the reload header', function (): void {
    $this->get( route( 'artisanpack.ecommerce.admin.dashboard' ) )
        ->assertInertia( fn ( Assert $page ) => $page->where( 'ecommerceAdmin.realtime', [
            'enabled' => true,
            'channel' => 'ecommerce.admin',
            'events'  => [
                'orderStatusChanged' => '.orderStatusChanged',
                'paymentSucceeded'   => '.paymentSucceeded',
                'stockChanged'       => '.stockChanged',
                'reviewSubmitted'    => '.reviewSubmitted',
            ],
            'header'  => 'X-Ecommerce-Admin-Broadcast',
        ] ) );
} );

it( 'tells the dashboard what to reload and announce for each broadcast', function (): void {
    // A product, so the store is past its first-run state and the widgets show.
    ArtisanPackUI\Ecommerce\Models\Product::factory()->create();

    $this->get( route( 'artisanpack.ecommerce.admin.dashboard' ) )
        ->assertInertia( fn ( Assert $page ) => $page->where( 'broadcasts', [
            [ 'event' => 'orderStatusChanged', 'only' => [ 'widgets', 'ecommerceAdmin' ], 'announcement' => 'Orders changed. The dashboard has been updated.' ],
            [ 'event' => 'paymentSucceeded', 'only' => [ 'widgets', 'ecommerceAdmin' ], 'announcement' => 'Orders changed. The dashboard has been updated.' ],
            [ 'event' => 'stockChanged', 'only' => [ 'widgets', 'ecommerceAdmin' ], 'announcement' => 'Stock changed. The dashboard has been updated.' ],
            [ 'event' => 'reviewSubmitted', 'only' => [ 'widgets', 'ecommerceAdmin' ], 'announcement' => 'A review was submitted. The dashboard has been updated.' ],
        ] ) );
} );

it( 'leaves order broadcasts off a dashboard that shows no orders', function (): void {
    Gate::define( 'ecommerce.report.view', static fn (): bool => false );
    Gate::define( 'ecommerce.order.viewAny', static fn (): bool => false );

    expect( AdminBroadcasts::enabled( $this->user ) )->toBeFalse();

    // With the channel's own abilities kept, but nothing about orders on screen.
    Gate::define( 'ecommerce.order.viewAny', static fn (): bool => true );
    removeAllFilters( ArtisanPackUI\EcommerceAdminInertia\Support\DashboardWidgets::FILTER );
    addFilter( ArtisanPackUI\EcommerceAdminInertia\Support\DashboardWidgets::FILTER, static fn ( array $widgets ): array => array_values( array_filter( $widgets, static fn ( array $widget ): bool => 'low-stock' === $widget['key'] ) ) );

    $this->get( route( 'artisanpack.ecommerce.admin.dashboard' ) )
        ->assertInertia( fn ( Assert $page ) => $page->where( 'broadcasts', fn ( $broadcasts ): bool => [ 'stockChanged', 'reviewSubmitted' ] === collect( $broadcasts )->pluck( 'event' )->all() ) );

    removeAllFilters( ArtisanPackUI\EcommerceAdminInertia\Support\DashboardWidgets::FILTER );
} );

it( 'reads the broadcast a reload is for, ignoring unknown ones', function (): void {
    $request = Request::create( '/ecommerce-admin' );

    expect( AdminBroadcasts::fromRequest( $request ) )->toBeNull();

    $request->headers->set( AdminBroadcasts::HEADER, 'paymentSucceeded' );
    expect( AdminBroadcasts::fromRequest( $request ) )->toBe( 'paymentSucceeded' );

    $request->headers->set( AdminBroadcasts::HEADER, 'dropTables' );
    expect( AdminBroadcasts::fromRequest( $request ) )->toBeNull();
} );

it( 'reads the order id from a broadcast payload and ignores malformed ones', function (): void {
    expect( AdminBroadcasts::orderId( [ 'data' => [ 'orderStatusChanged' => [ 'order' => [ 'id' => 7 ] ] ] ] ) )->toBe( 7 )
        ->and( AdminBroadcasts::orderId( [ 'data' => [ 'orderStatusChanged' => [ 'order' => [ 'id' => 'x' ] ] ] ] ) )->toBeNull()
        ->and( AdminBroadcasts::orderId( 'junk' ) )->toBeNull()
        ->and( AdminBroadcasts::orderId( [ 'data' => [] ] ) )->toBeNull();
} );
