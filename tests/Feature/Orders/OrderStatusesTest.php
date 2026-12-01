<?php

declare( strict_types=1 );

use ArtisanPackUI\Ecommerce\Models\KanbanColumn;
use ArtisanPackUI\Ecommerce\Models\Order;
use ArtisanPackUI\Ecommerce\Models\OrderSubstatus;
use ArtisanPackUI\EcommerceAdminInertia\Support\ColorContrast;
use ArtisanPackUI\EcommerceAdminInertia\Support\IconChoices;
use Inertia\Testing\AssertableInertia as Assert;

beforeEach( function (): void {
    grantAbilities( [ 'orderSubstatus.viewAny', 'orderSubstatus.create', 'orderSubstatus.update', 'orderSubstatus.delete' ] );
    $this->actingAs( makeUser() );
} );

afterEach( function (): void {
    ColorContrast::fake( null );
    IconChoices::fake( null );
} );

/**
 * Creates a "Printing" sub-status under processing.
 *
 * @param  array<string, mixed>  $attributes  Overrides.
 *
 * @return OrderSubstatus
 */
function printingSubstatus( array $attributes = [] ): OrderSubstatus
{
    return OrderSubstatus::query()->create( $attributes + [
        'system_status' => 'processing',
        'key'           => 'printing',
        'label'         => 'Printing',
        'color'         => '#1E3A8A',
        'position'      => 5,
    ] );
}

/**
 * The manager page's props.
 *
 * @return array<string, mixed>
 */
function orderStatusesPage(): array
{
    return pageProps( test()->get( route( 'artisanpack.ecommerce.admin.order-statuses.index' ) )->assertOk() );
}

it( 'renders the sub-statuses grouped under the six system statuses', function (): void {
    printingSubstatus( [ 'is_terminal' => true ] );

    $this->get( route( 'artisanpack.ecommerce.admin.order-statuses.index' ) )
        ->assertOk()
        ->assertInertia( fn ( Assert $page ) => $page->component( 'EcommerceAdmin/OrderStatuses/Index' )->etc() );

    $groups = collect( orderStatusesPage()['groups'] )->keyBy( 'status' );

    expect( $groups->keys()->all() )->toBe( [ 'pending', 'processing', 'complete', 'cancelled', 'refunded', 'failed' ] )
        ->and( $groups['processing']['countLabel'] )->toBe( $groups['processing']['count'] . ' sub-statuses' )
        ->and( collect( $groups['processing']['substatuses'] )->firstWhere( 'key', 'printing' ) )->toMatchArray( [ 'label' => 'Printing', 'terminal' => true, 'chipColor' => '#1E3A8A' ] );
} );

it( 'is denied without orderSubstatus.viewAny', function (): void {
    Gate::define( 'ecommerce.orderSubstatus.viewAny', static fn (): bool => false );

    $this->get( route( 'artisanpack.ecommerce.admin.order-statuses.index' ) )->assertForbidden();
} );

it( 'creates "Printing" under processing', function (): void {
    $this->post( route( 'artisanpack.ecommerce.admin.order-statuses.store' ), [ 'system_status' => 'processing', 'label' => 'Printing', 'color' => '#1e3a8a', 'icon' => 'o-printer' ] )
        ->assertSessionHasNoErrors();

    $substatus = OrderSubstatus::query()->where( 'system_status', 'processing' )->where( 'label', 'Printing' )->sole();

    expect( $substatus )
        ->key->toBe( 'printing' )
        ->color->toBe( '#1E3A8A' )
        ->icon->toBe( 'o-printer' )
        ->and( queuedToasts() )->toContain( 'Sub-status \"Printing\" saved.' );
} );

it( 'refuses an unknown system status', function (): void {
    $this->post( route( 'artisanpack.ecommerce.admin.order-statuses.store' ), [ 'system_status' => 'shipped', 'label' => 'X' ] )->assertSessionHasErrors( 'system_status' );
} );

it( 'validates the form', function ( array $data, string $error ): void {
    $this->post( route( 'artisanpack.ecommerce.admin.order-statuses.store' ), $data + [ 'system_status' => 'processing', 'label' => 'Ok' ] )->assertSessionHasErrors( $error );
} )->with( [
    'no label'  => [ [ 'label' => '' ], 'label' ],
    'bad key'   => [ [ 'key' => 'Not A Key' ], 'key' ],
    'bad color' => [ [ 'color' => 'blue' ], 'color' ],
] );

it( 'maps the engine refusal of a duplicate key onto the key field', function (): void {
    $this->post( route( 'artisanpack.ecommerce.admin.order-statuses.store' ), [ 'system_status' => 'processing', 'label' => 'Again', 'key' => 'in-progress' ] )
        ->assertSessionHasErrors( 'key' );
} );

it( 'recolours a sub-status and keeps its key', function (): void {
    $substatus = printingSubstatus( [ 'key' => 'awaiting-label', 'label' => 'Awaiting label' ] );

    $this->put( route( 'artisanpack.ecommerce.admin.order-statuses.update', [ 'substatus' => $substatus->id ] ), [ 'key' => 'changed', 'label' => 'Awaiting label', 'color' => '#FDE68A', 'is_terminal' => true ] )
        ->assertSessionHasNoErrors();

    expect( $substatus->refresh() )
        ->key->toBe( 'awaiting-label' )
        ->color->toBe( '#FDE68A' )
        ->is_terminal->toBeTrue();
} );

it( 'does not recreate a sub-status deleted while it was being edited', function (): void {
    $substatus = printingSubstatus();
    $id        = $substatus->id;
    $substatus->delete();

    $this->put( route( 'artisanpack.ecommerce.admin.order-statuses.update', [ 'substatus' => $id ] ), [ 'label' => 'Printing' ] );

    expect( OrderSubstatus::query()->where( 'label', 'Printing' )->exists() )->toBeFalse()
        ->and( queuedToasts() )->toContain( 'This sub-status was deleted.' );
} );

it( 'reorders within a system status', function (): void {
    $printing = printingSubstatus();
    $default  = OrderSubstatus::query()->where( 'key', 'in-progress' )->sole();

    $this->post( route( 'artisanpack.ecommerce.admin.order-statuses.move', [ 'substatus' => $printing->id ] ), [ 'direction' => -1 ] );

    expect( $printing->refresh()->position )->toBeLessThan( $default->refresh()->position );

    $this->post( route( 'artisanpack.ecommerce.admin.order-statuses.move', [ 'substatus' => $printing->id ] ), [ 'direction' => -1 ] );

    expect( $printing->refresh()->position )->toBeLessThan( $default->refresh()->position );
} );

it( 'deletes an unused sub-status after confirmation, once per token', function (): void {
    $printing = printingSubstatus();

    $deletion = $this->getJson( route( 'artisanpack.ecommerce.admin.order-statuses.deletion', [ 'substatus' => $printing->id ] ) )
        ->assertOk()
        ->assertJsonPath( 'blocked', false )
        ->assertJsonPath( 'message.description', 'Nothing uses this sub-status. Deleting it cannot be undone.' )
        ->json();

    $this->delete( $deletion['url'], [ 'token' => $deletion['token'] ] );

    expect( OrderSubstatus::query()->whereKey( $printing->id )->exists() )->toBeFalse()
        ->and( queuedToasts() )->toContain( 'deleted.' );
} );

it( 'blocks deleting a sub-status that orders or columns use, with the counts', function (): void {
    $printing = printingSubstatus();
    Order::factory()->count( 14 )->create( [ 'system_status' => 'processing', 'substatus_id' => $printing->id ] );
    KanbanColumn::factory()->create( [ 'substatus_id' => $printing->id ] );

    $deletion = $this->getJson( route( 'artisanpack.ecommerce.admin.order-statuses.deletion', [ 'substatus' => $printing->id ] ) )
        ->assertJsonPath( 'blocked', true )
        ->assertJsonPath( 'message.title', 'It is still in use by 14 orders, 0 cards, and 1 column.' )
        ->assertJsonPath( 'token', null )
        ->json();

    $this->delete( $deletion['url'], [ 'token' => 'forged' ] );

    expect( OrderSubstatus::query()->whereKey( $printing->id )->exists() )->toBeTrue();
} );

it( 'blocks deleting the last sub-status of a system status', function (): void {
    $only = OrderSubstatus::query()->where( 'system_status', 'pending' )->sole();

    $this->getJson( route( 'artisanpack.ecommerce.admin.order-statuses.deletion', [ 'substatus' => $only->id ] ) )
        ->assertJsonPath( 'isLast', true )
        ->assertJsonPath( 'message.description', 'Add another sub-status to Pending first.' );
} );

it( 'says whether the contrast check and icon picker are available', function (): void {
    expect( orderStatusesPage() )->toMatchArray( [ 'contrastCheck' => false, 'iconPicker' => false, 'iconOptions' => [] ] );

    ColorContrast::fake( true );
    IconChoices::fake( true );

    expect( orderStatusesPage() )->toMatchArray( [ 'contrastCheck' => true, 'iconPicker' => true ] );
} );

it( 'hides the controls the user cannot use, and refuses their writes', function ( string $ability, string $method, string $route ): void {
    $printing = printingSubstatus();
    Gate::define( 'ecommerce.' . $ability, static fn (): bool => false );

    $this->{$method}( route( 'artisanpack.ecommerce.admin.order-statuses.' . $route, [ 'substatus' => $printing->id ] ), [ 'label' => 'X', 'direction' => 1 ] )->assertForbidden();
} )->with( [
    'update' => [ 'orderSubstatus.update', 'put', 'update' ],
    'move'   => [ 'orderSubstatus.update', 'post', 'move' ],
    'ask'    => [ 'orderSubstatus.delete', 'getJson', 'deletion' ],
    'delete' => [ 'orderSubstatus.delete', 'delete', 'destroy' ],
] );

it( 'leaves out the urls of writes the user cannot make', function (): void {
    printingSubstatus();
    Gate::define( 'ecommerce.orderSubstatus.update', static fn (): bool => false );
    Gate::define( 'ecommerce.orderSubstatus.delete', static fn (): bool => false );

    $row = collect( collect( orderStatusesPage()['groups'] )->firstWhere( 'status', 'processing' )['substatuses'] )->firstWhere( 'key', 'printing' );

    expect( $row['urls'] )->toBe( [ 'update' => null, 'move' => null, 'delete' => null ] );
} );

it( 'sends a non-hex colour from the API as a transparent chip', function (): void {
    printingSubstatus( [ 'color' => 'red' ] );

    $row = collect( collect( orderStatusesPage()['groups'] )->firstWhere( 'status', 'processing' )['substatuses'] )->firstWhere( 'key', 'printing' );

    expect( $row['chipColor'] )->toBe( 'transparent' )
        ->and( $row['badge']['hex'] )->toBeNull();
} );
