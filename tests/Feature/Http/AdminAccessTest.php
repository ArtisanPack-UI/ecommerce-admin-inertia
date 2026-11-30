<?php

declare( strict_types=1 );

use Inertia\Testing\AssertableInertia as Assert;

it( 'sends a guest to log in', function (): void {
    Route::get( 'login', static fn (): string => 'login' )->name( 'login' );

    $this->get( route( 'artisanpack.ecommerce.admin.dashboard' ) )->assertRedirect( '/login' );
} );

it( 'refuses a signed-in user who can reach no admin screen', function (): void {
    $this->actingAs( makeUser() )
        ->get( route( 'artisanpack.ecommerce.admin.dashboard' ) )
        ->assertForbidden();
} );

it( 'lets in a user holding one admin ability', function (): void {
    grantAbilities( [ 'order.viewAny' ] );

    $this->actingAs( makeUser() )
        ->get( route( 'artisanpack.ecommerce.admin.dashboard' ) )
        ->assertOk()
        ->assertInertia( fn ( Assert $page ) => $page->component( 'EcommerceAdmin/Dashboard' ) );
} );

it( 'lets in a user granted the ecommerce.admin gate', function (): void {
    $admin = makeUser();
    grantAdmin( $admin );

    $this->actingAs( $admin )
        ->get( route( 'artisanpack.ecommerce.admin.dashboard' ) )
        ->assertOk()
        ->assertInertia( fn ( Assert $page ) => $page->component( 'EcommerceAdmin/Dashboard' ) );

    $this->actingAs( makeUser() )
        ->get( route( 'artisanpack.ecommerce.admin.dashboard' ) )
        ->assertForbidden();
} );
