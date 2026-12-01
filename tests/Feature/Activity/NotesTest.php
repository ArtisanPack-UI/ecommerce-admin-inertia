<?php

declare( strict_types=1 );

use ArtisanPackUI\Ecommerce\Models\ActivityLogEntry;
use ArtisanPackUI\Ecommerce\Models\Customer;
use ArtisanPackUI\Ecommerce\Models\CustomerNote;
use ArtisanPackUI\Ecommerce\Models\Order;
use ArtisanPackUI\Ecommerce\Models\OrderNote;
use ArtisanPackUI\Ecommerce\Models\OrderTimelineEntry;
use ArtisanPackUI\EcommerceAdminInertia\Inertia\Presenters\NotesPresenter;
use ArtisanPackUI\EcommerceAdminInertia\Support\Toasts;
use Illuminate\Support\Facades\Gate;
use Tests\Fixtures\User;

beforeEach( function (): void {
    config()->set( 'auth.providers.users.model', User::class );
    grantAbilities( [ 'order.viewAny', 'order.view', 'order.update', 'customer.view', 'customer.update' ] );

    $this->user = makeUser( [ 'name' => 'Ada Lovelace' ] );
    $this->actingAs( $this->user );
    $this->order = Order::factory()->create();
} );

/**
 * The title of the last toast queued.
 *
 * @return string|null
 */
function lastToast(): ?string
{
    $toasts = (array) session( Toasts::SESSION_KEY, [] );

    return [] === $toasts ? null : end( $toasts )['title'];
}

it( 'presents an order\'s notes, newest first, with author, time and visibility', function (): void {
    OrderNote::query()->create( [ 'order_id' => $this->order->id, 'author_user_id' => $this->user->id, 'body' => 'Older note', 'is_customer_visible' => false, 'created_at' => now()->subHour() ] );
    OrderNote::query()->create( [ 'order_id' => $this->order->id, 'author_user_id' => null, 'body' => 'Shipped early', 'is_customer_visible' => true ] );

    $props = NotesPresenter::present( $this->order, $this->user );

    expect( $props )->toMatchArray( [
        'subject'   => [ 'type' => 'order', 'id' => $this->order->id ],
        'isOrder'   => true,
        'canAdd'    => true,
        'maxLength' => 5000,
        'storeUrl'  => route( 'artisanpack.ecommerce.admin.notes.store', [ 'subjectType' => 'order', 'subject' => $this->order->id ] ),
    ] )
        ->and( array_column( $props['notes'], 'body' ) )->toBe( [ 'Shipped early', 'Older note' ] )
        ->and( array_column( $props['notes'], 'author' ) )->toBe( [ 'System', 'Ada Lovelace' ] )
        ->and( array_column( $props['notes'], 'visible' ) )->toBe( [ true, false ] )
        ->and( $props['notes'][1]['time'] )->toHaveKeys( [ 'iso', 'relative', 'full' ] )
        ->and( $props['notes'][0]['deleteUrl'] )->toEndWith( '/notes/order/' . $this->order->id . '/' . OrderNote::query()->where( 'body', 'Shipped early' )->value( 'id' ) );
} );

it( 'offers no form or delete buttons without update', function (): void {
    Gate::define( 'ecommerce.order.update', static fn (): bool => false );
    OrderNote::query()->create( [ 'order_id' => $this->order->id, 'body' => 'Mine' ] );

    $props = NotesPresenter::present( $this->order, $this->user );

    expect( $props['canAdd'] )->toBeFalse()
        ->and( $props['storeUrl'] )->toBeNull()
        ->and( $props['notes'][0]['canDelete'] )->toBeFalse()
        ->and( $props['notes'][0]['deleteUrl'] )->toBeNull();
} );

it( 'refuses to add without view or update', function ( string $ability ): void {
    Gate::define( 'ecommerce.order.' . $ability, static fn (): bool => false );

    $this->post( route( 'artisanpack.ecommerce.admin.notes.store', [ 'subjectType' => 'order', 'subject' => $this->order->id ] ), [ 'body' => 'Sneaky' ] )
        ->assertForbidden();

    expect( OrderNote::query()->count() )->toBe( 0 );
} )->with( [ 'view', 'update' ] );

it( 'adds an internal order note by default, records the author, and the timeline shows it', function (): void {
    $this->from( '/ecommerce-admin/orders/' . $this->order->id )
        ->post( route( 'artisanpack.ecommerce.admin.notes.store', [ 'subjectType' => 'order', 'subject' => $this->order->id ] ), [ 'body' => "  Customer called,\nwants delivery after the 15th  " ] )
        ->assertStatus( 303 )
        ->assertRedirect( '/ecommerce-admin/orders/' . $this->order->id );

    $note = OrderNote::query()->sole();

    expect( $note->body )->toBe( "Customer called,\nwants delivery after the 15th" )
        ->and( $note->author_user_id )->toBe( $this->user->id )
        ->and( $note->is_customer_visible )->toBeFalse()
        ->and( lastToast() )->toBe( 'Note added.' )
        ->and( OrderTimelineEntry::query()->where( 'order_id', $this->order->id )->where( 'event_type', 'note.added' )->exists() )->toBeTrue();
} );

it( 'adds a customer-visible order note when asked', function (): void {
    $this->post( route( 'artisanpack.ecommerce.admin.notes.store', [ 'subjectType' => 'order', 'subject' => $this->order->id ] ), [ 'body' => 'Your parcel is on its way', 'is_customer_visible' => true ] );

    expect( OrderNote::query()->sole()->is_customer_visible )->toBeTrue();
} );

it( 'keeps markup in the body as text', function (): void {
    $this->post( route( 'artisanpack.ecommerce.admin.notes.store', [ 'subjectType' => 'order', 'subject' => $this->order->id ] ), [ 'body' => '<script>alert(1)</script>Hello <b>there</b>' ] );

    expect( OrderNote::query()->sole()->body )->toBe( '<script>alert(1)</script>Hello <b>there</b>' )
        ->and( NotesPresenter::present( $this->order, $this->user )['notes'][0]['body'] )->toBe( '<script>alert(1)</script>Hello <b>there</b>' );
} );

it( 'validates the body', function ( string $body ): void {
    $this->postJson( route( 'artisanpack.ecommerce.admin.notes.store', [ 'subjectType' => 'order', 'subject' => $this->order->id ] ), [ 'body' => $body ] )
        ->assertJsonValidationErrors( 'body' );

    expect( OrderNote::query()->count() )->toBe( 0 );
} )->with( [
    'empty'       => [ '' ],
    'only spaces' => [ '   ' ],
    'too long'    => [ str_repeat( 'a', NotesPresenter::MAX_LENGTH + 1 ) ],
] );

it( 'adds customer notes without a visibility flag', function (): void {
    $customer = Customer::factory()->create();

    expect( NotesPresenter::present( $customer, $this->user )['isOrder'] )->toBeFalse();

    $this->post( route( 'artisanpack.ecommerce.admin.notes.store', [ 'subjectType' => 'customer', 'subject' => $customer->id ] ), [ 'body' => 'Past dispute over a refund', 'is_customer_visible' => true ] )
        ->assertStatus( 303 );

    expect( CustomerNote::query()->sole()->body )->toBe( 'Past dispute over a refund' )
        ->and( ActivityLogEntry::query()->where( 'event_type', 'note.added' )->exists() )->toBeTrue();
} );

it( 'lets a user with update delete anyone\'s note, but only on this subject', function (): void {
    $other     = Order::factory()->create();
    $note      = OrderNote::query()->create( [ 'order_id' => $this->order->id, 'author_user_id' => makeUser()->id, 'body' => 'Theirs' ] );
    $elsewhere = OrderNote::query()->create( [ 'order_id' => $other->id, 'body' => 'Other order' ] );

    $this->delete( route( 'artisanpack.ecommerce.admin.notes.destroy', [ 'subjectType' => 'order', 'subject' => $this->order->id, 'note' => $elsewhere->id ] ) )->assertStatus( 303 );

    expect( lastToast() )->toBe( 'That note no longer exists.' );

    $this->delete( route( 'artisanpack.ecommerce.admin.notes.destroy', [ 'subjectType' => 'order', 'subject' => $this->order->id, 'note' => $note->id ] ) )->assertStatus( 303 );

    expect( OrderNote::query()->pluck( 'id' )->all() )->toBe( [ $elsewhere->id ] )
        ->and( lastToast() )->toBe( 'Note deleted.' );
} );

it( 'refuses an author who lost update on the order', function (): void {
    $note = OrderNote::query()->create( [ 'order_id' => $this->order->id, 'author_user_id' => $this->user->id, 'body' => 'Mine' ] );
    Gate::define( 'ecommerce.order.update', static fn (): bool => false );

    $this->delete( route( 'artisanpack.ecommerce.admin.notes.destroy', [ 'subjectType' => 'order', 'subject' => $this->order->id, 'note' => $note->id ] ) )->assertForbidden();

    expect( OrderNote::query()->count() )->toBe( 1 );
} );

it( 'deletes a customer note', function (): void {
    $customer = Customer::factory()->create();
    $note     = CustomerNote::query()->create( [ 'customer_id' => $customer->id, 'body' => 'Old' ] );

    $this->delete( route( 'artisanpack.ecommerce.admin.notes.destroy', [ 'subjectType' => 'customer', 'subject' => $customer->id, 'note' => $note->id ] ) )->assertStatus( 303 );

    expect( CustomerNote::query()->count() )->toBe( 0 );
} );

it( 'refuses unsupported subjects', function (): void {
    expect( fn () => NotesPresenter::present( makeUser(), $this->user ) )->toThrow( 'Notes cannot be attached to a ' . User::class );

    $this->post( '/ecommerce-admin/notes/product/1', [ 'body' => 'x' ] )->assertNotFound();
    $this->post( route( 'artisanpack.ecommerce.admin.notes.store', [ 'subjectType' => 'order', 'subject' => 999999 ] ), [ 'body' => 'x' ] )->assertNotFound();
} );
