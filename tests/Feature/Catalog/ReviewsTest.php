<?php

declare( strict_types=1 );

use ArtisanPackUI\Ecommerce\Models\Order;
use ArtisanPackUI\Ecommerce\Models\Product;
use ArtisanPackUI\Ecommerce\Models\ProductReview;
use ArtisanPackUI\Ecommerce\Models\ProductReviewMedia;
use Illuminate\Support\Facades\Gate;
use Inertia\Testing\AssertableInertia as Assert;

beforeEach( function (): void {
    grantAbilities( [ 'review.viewAny', 'review.view', 'review.moderate', 'review.delete' ] );
    $this->actingAs( makeUser() );
} );

/**
 * The reviews list's props.
 *
 * @param  array<string, mixed>  $query  Query parameters.
 *
 * @return array<string, mixed>
 */
function reviewsPage( array $query = [] ): array
{
    return pageProps( test()->get( route( 'artisanpack.ecommerce.admin.reviews.index', $query ) )->assertOk() );
}

/**
 * The listed reviews' authors.
 *
 * @param  array<string, mixed>  $query  Query parameters.
 *
 * @return array<int, string>
 */
function reviewAuthors( array $query = [] ): array
{
    return array_column( array_column( reviewsPage( $query )['table']['rows'], 'cells' ), 'author' );
}

/**
 * Posts a bulk action on the reviews table.
 *
 * @param  array<string, mixed>  $data  The request body.
 *
 * @return Illuminate\Testing\TestResponse
 */
function reviewsBulk( array $data ): Illuminate\Testing\TestResponse
{
    return test()->post( route( 'artisanpack.ecommerce.admin.reviews.bulk' ), $data );
}

/**
 * A review's drawer.
 *
 * @param  ProductReview  $review  The review.
 *
 * @return array<string, mixed>
 */
function reviewDrawer( ProductReview $review ): array
{
    return test()->getJson( route( 'artisanpack.ecommerce.admin.reviews.show', [ 'review' => $review->id ] ) )->assertOk()->json();
}

/**
 * Records the reasons of rejected reviews.
 *
 * @param  array<int, string>  $reasons  Filled with each reason.
 *
 * @return void
 */
function recordRejectionReasons( array &$reasons ): void
{
    addAction( 'ap.ecommerce.review.rejected', static function ( $rejected, string $reason ) use ( &$reasons ): void {
        $reasons[] = $reason;
    }, 10, 2 );
}

afterEach( function (): void {
    removeAllActions( 'ap.ecommerce.review.rejected' );
} );

it( 'opens on pending reviews with product, rating, author, verified badge, and text', function (): void {
    $mug = Product::factory()->create( [ 'name' => 'Blue Mug' ] );
    ProductReview::factory()->create( [
        'product_id'           => $mug->id,
        'author_name'          => 'Ada',
        'rating'               => 4,
        'title'                => 'Lovely',
        'body'                 => 'Holds a lot of tea.',
        'is_verified_purchase' => true,
    ] );
    ProductReview::factory()->approved()->create( [ 'author_name' => 'Grace' ] );

    $this->get( route( 'artisanpack.ecommerce.admin.reviews.index' ) )
        ->assertOk()
        ->assertInertia( fn ( Assert $page ) => $page->component( 'EcommerceAdmin/Reviews/Index' )->where( 'table.state.filters.status', 'pending' )->etc() );

    $page  = reviewsPage();
    $cells = $page['table']['rows'][0]['cells'];

    expect( reviewAuthors() )->toBe( [ 'Ada' ] )
        ->and( $page['statusFilter'] )->toBe( [ 'default' => 'pending', 'any' => 'any' ] )
        ->and( $cells['product']['name'] )->toBe( 'Blue Mug' )
        ->and( $cells['rating'] )->toBe( [ 'value' => 4, 'max' => 5, 'label' => '4 out of 5' ] )
        ->and( $cells['verified'] )->toBe( [ 'verified' => true ] )
        ->and( $cells['excerpt'] )->toBe( 'Lovely — Holds a lot of tea.' )
        ->and( $cells['status']['label'] )->toBe( 'Pending' );
} );

it( 'lists every status on request', function (): void {
    ProductReview::factory()->create( [ 'author_name' => 'Ada' ] );
    ProductReview::factory()->approved()->create( [ 'author_name' => 'Grace' ] );

    expect( reviewAuthors( [ 'filters' => [ 'status' => 'any' ] ] ) )->toEqualCanonicalizing( [ 'Ada', 'Grace' ] );
} );

it( 'keeps every status through the table state, bulk actions and export', function (): void {
    ProductReview::factory()->create( [ 'author_name' => 'Ada' ] );
    $spam = ProductReview::factory()->create( [ 'author_name' => 'Grace', 'status' => 'spam' ] );

    $state = reviewsPage( [ 'filters' => [ 'status' => 'any' ] ] )['table']['state'];

    expect( $state['filters'] )->toBe( [ 'status' => 'any' ] );

    $csv = $this->get( route( 'artisanpack.ecommerce.admin.reviews.export', [ 'filters' => $state['filters'] ] ) )->assertOk()->getContent();

    expect( $csv )->toContain( 'Ada' )->toContain( 'Grace' );

    reviewsBulk( [ 'action' => 'approve', 'all_matching' => true, 'filters' => $state['filters'] ] )->assertSessionHasNoErrors();

    expect( ProductReview::query()->where( 'status', 'approved' )->count() )->toBe( 2 )
        ->and( $spam->refresh()->status )->toBe( 'approved' );
} );

it( 'refuses a review\'s moderation when its policy refuses that review', function (): void {
    $open   = ProductReview::factory()->create();
    $locked = ProductReview::factory()->create();

    Gate::define( 'ecommerce.review.moderate', static fn ( $user, $review = null ): bool => null === $review || ! $review->is( $locked ) );

    $this->post( route( 'artisanpack.ecommerce.admin.reviews.moderate', [ 'review' => $locked->id ] ), [ 'action' => 'approve' ] )->assertForbidden();
    $this->post( route( 'artisanpack.ecommerce.admin.reviews.reject', [ 'review' => $locked->id ] ) )->assertForbidden();
    $this->post( route( 'artisanpack.ecommerce.admin.reviews.moderate', [ 'review' => $open->id ] ), [ 'action' => 'approve' ] )->assertSessionHasNoErrors();

    expect( $locked->refresh()->status )->toBe( 'pending' )
        ->and( $open->refresh()->status )->toBe( 'approved' );
} );

it( 'refuses moderation and the drawer without review.viewAny', function (): void {
    Gate::define( 'ecommerce.review.viewAny', static fn (): bool => false );
    $review = ProductReview::factory()->create();

    $this->post( route( 'artisanpack.ecommerce.admin.reviews.moderate', [ 'review' => $review->id ] ), [ 'action' => 'approve' ] )->assertForbidden();
    $this->post( route( 'artisanpack.ecommerce.admin.reviews.reject', [ 'review' => $review->id ] ) )->assertForbidden();
    $this->getJson( route( 'artisanpack.ecommerce.admin.reviews.show', [ 'review' => $review->id ] ) )->assertForbidden();

    expect( $review->refresh()->status )->toBe( 'pending' );
} );

it( 'is denied without review.viewAny', function (): void {
    Gate::define( 'ecommerce.review.viewAny', static fn (): bool => false );

    $this->get( route( 'artisanpack.ecommerce.admin.reviews.index' ) )->assertForbidden();
} );

it( 'filters by status, rating, product, and verified purchases', function (): void {
    $mug = Product::factory()->create( [ 'name' => 'Mug' ] );
    ProductReview::factory()->create( [ 'author_name' => 'Five star', 'rating' => 5, 'product_id' => $mug->id ] );
    ProductReview::factory()->create( [ 'author_name' => 'One star', 'rating' => 1 ] );
    ProductReview::factory()->create( [ 'author_name' => 'Buyer', 'rating' => 3, 'is_verified_purchase' => true ] );
    ProductReview::factory()->create( [ 'author_name' => 'Spammer', 'status' => 'spam' ] );

    expect( reviewAuthors( [ 'filters' => [ 'rating' => '1' ] ] ) )->toBe( [ 'One star' ] )
        ->and( reviewAuthors( [ 'filters' => [ 'product' => (string) $mug->id ] ] ) )->toBe( [ 'Five star' ] )
        ->and( reviewAuthors( [ 'filters' => [ 'verified' => '1' ] ] ) )->toBe( [ 'Buyer' ] )
        ->and( reviewAuthors( [ 'filters' => [ 'status' => 'spam' ] ] ) )->toBe( [ 'Spammer' ] );
} );

it( 'approves ten reviews at once', function (): void {
    $reviews = ProductReview::factory()->count( 10 )->create();

    reviewsBulk( [ 'action' => 'approve', 'selected' => $reviews->pluck( 'id' )->all() ] );

    expect( ProductReview::query()->where( 'status', 'approved' )->count() )->toBe( 10 )
        ->and( ProductReview::query()->first()->approved_at )->not->toBeNull()
        ->and( queuedToasts() )->toContain( '10 reviews approved.' );
} );

it( 'rejects a review with a reason, or none', function (): void {
    $review  = ProductReview::factory()->create();
    $other   = ProductReview::factory()->create();
    $reasons = [];
    recordRejectionReasons( $reasons );
    $url = route( 'artisanpack.ecommerce.admin.reviews.reject', [ 'review' => $review->id ] );

    $this->post( $url, [ 'reason' => str_repeat( 'x', 501 ) ] )->assertSessionHasErrors( 'reason' );
    $this->post( $url, [ 'reason' => 'Off-topic' ] )->assertSessionHasNoErrors();
    $this->post( route( 'artisanpack.ecommerce.admin.reviews.reject', [ 'review' => $other->id ] ) )->assertSessionHasNoErrors();

    expect( $review->refresh()->status )->toBe( 'rejected' )
        ->and( $other->refresh()->status )->toBe( 'rejected' )
        ->and( $reasons )->toBe( [ 'Off-topic', '' ] )
        ->and( queuedToasts() )->toContain( '1 review rejected.' );
} );

it( 'bulk rejects with the bulk bar reason, or none', function (): void {
    $reviews = ProductReview::factory()->count( 3 )->create();
    $reasons = [];
    recordRejectionReasons( $reasons );

    reviewsBulk( [ 'action' => 'reject', 'selected' => [ $reviews[0]->id, $reviews[1]->id ], 'reason' => str_repeat( 'x', 501 ) ] )->assertSessionHasErrors( 'reason' );
    reviewsBulk( [ 'action' => 'reject', 'selected' => [ $reviews[0]->id, $reviews[1]->id ], 'reason' => 'Duplicates' ] )->assertSessionHasNoErrors();
    reviewsBulk( [ 'action' => 'reject', 'selected' => [ $reviews[2]->id ] ] )->assertSessionHasNoErrors();

    expect( ProductReview::query()->where( 'status', 'rejected' )->count() )->toBe( 3 )
        ->and( $reasons )->toBe( [ 'Duplicates', 'Duplicates', '' ] );
} );

it( 'rejects every matching pending review, and only those, by default', function (): void {
    ProductReview::factory()->count( 2 )->create();
    $approved = ProductReview::factory()->approved()->create();

    reviewsBulk( [ 'action' => 'reject', 'all_matching' => true ] );

    expect( ProductReview::query()->where( 'status', 'rejected' )->count() )->toBe( 2 )
        ->and( $approved->refresh()->status )->toBe( 'approved' );
} );

it( 'keeps rejection reasons with angle brackets intact', function (): void {
    $review  = ProductReview::factory()->create();
    $reasons = [];
    recordRejectionReasons( $reasons );

    $this->post( route( 'artisanpack.ecommerce.admin.reviews.reject', [ 'review' => $review->id ] ), [ 'reason' => '  Rating <3 but text praises it; "O<Brien" spam  ' ] )
        ->assertSessionHasNoErrors();

    expect( $review->refresh()->status )->toBe( 'rejected' )
        ->and( $reasons )->toBe( [ 'Rating <3 but text praises it; "O<Brien" spam' ] );
} );

it( 'rescues a false positive from spam and marks spam', function (): void {
    $spam   = ProductReview::factory()->create( [ 'status' => 'spam' ] );
    $review = ProductReview::factory()->create();
    $url    = static fn ( ProductReview $review ): string => route( 'artisanpack.ecommerce.admin.reviews.moderate', [ 'review' => $review->id ] );

    $this->post( $url( $spam ), [ 'action' => 'requeue' ] )->assertSessionHasNoErrors();
    $this->post( $url( $review ), [ 'action' => 'spam' ] )->assertSessionHasNoErrors();

    expect( queuedToasts() )->toContain( '1 review marked as spam.' );

    $this->post( $url( $review ), [ 'action' => 'bogus' ] )->assertSessionHasErrors( 'action' );

    expect( $spam->refresh()->status )->toBe( 'pending' )
        ->and( $review->refresh()->status )->toBe( 'spam' );
} );

it( 'moderates one review from its drawer', function (): void {
    $review  = ProductReview::factory()->create( [ 'author_name' => 'Ada' ] );
    $approve = collect( reviewDrawer( $review )['moderation'] )->firstWhere( 'action', 'approve' );

    expect( $approve['ariaLabel'] )->toBe( 'Approve the review by Ada' );

    $this->post( $approve['url'], [ 'action' => 'approve' ] )->assertSessionHasNoErrors();

    expect( $review->refresh()->status )->toBe( 'approved' );
} );

it( 'deletes a review after confirmation', function (): void {
    $review = ProductReview::factory()->create();
    $token  = collect( reviewsPage()['table']['bulkActions'] )->firstWhere( 'key', 'delete' )['token'];

    reviewsBulk( [ 'action' => 'delete', 'selected' => [ $review->id ], 'token' => $token ] );

    expect( ProductReview::query()->find( $review->id ) )->toBeNull()
        ->and( queuedToasts() )->toContain( '1 review deleted.' );
} );

it( 'refuses moderation without review.moderate', function (): void {
    Gate::define( 'ecommerce.review.moderate', static fn (): bool => false );
    $review = ProductReview::factory()->create( [ 'author_name' => 'Ada' ] );
    $drawer = reviewDrawer( $review );

    expect( $drawer['moderation'] )->toBe( [] )
        ->and( $drawer['deletable'] )->toBeTrue()
        ->and( $drawer['deleteLabel'] )->toBe( 'Delete the review by Ada' )
        ->and( array_column( reviewsPage()['table']['bulkActions'], 'key' ) )->toBe( [ 'delete', 'export' ] );

    $this->post( route( 'artisanpack.ecommerce.admin.reviews.moderate', [ 'review' => $review->id ] ), [ 'action' => 'approve' ] )->assertForbidden();
    $this->post( route( 'artisanpack.ecommerce.admin.reviews.reject', [ 'review' => $review->id ] ) )->assertForbidden();
    reviewsBulk( [ 'action' => 'approve', 'selected' => [ $review->id ] ] )->assertForbidden();

    expect( $review->refresh()->status )->toBe( 'pending' );
} );

it( 'sends the full review as text, with its media, in the drawer', function (): void {
    $order  = Order::factory()->create();
    $review = ProductReview::factory()->create( [
        'author_name'          => 'Daniel Okafor',
        'author_email'         => 'daniel@example.com',
        'is_verified_purchase' => true,
        'order_id'             => $order->id,
        'title'                => '<b>Bold</b>',
        'body'                 => '<script>alert("x")</script> Great mug',
    ] );
    ProductReviewMedia::query()->create( [ 'review_id' => $review->id, 'media_id' => 77 ] );

    $drawer = reviewDrawer( $review );

    expect( $drawer )->toMatchArray( [
        'title'       => 'Review by Daniel Okafor',
        'email'       => 'daniel@example.com',
        'verified'    => true,
        'reviewTitle' => '<b>Bold</b>',
        'body'        => '<script>alert("x")</script> Great mug',
    ] )
        ->and( $drawer['order']['number'] )->toBe( (string) $order->order_number )
        ->and( $drawer['media'][0] )->toMatchArray( [ 'id' => 77, 'label' => 'Media library file #77', 'alt' => 'Photo 1 from the review' ] )
        ->and( array_column( $drawer['moderation'], 'action' ) )->toBe( [ 'approve', 'reject', 'spam' ] );
} );

it( 'refuses the drawer without review.view and puts the moderation buttons in the row', function (): void {
    Gate::define( 'ecommerce.review.view', static fn (): bool => false );
    $review = ProductReview::factory()->create( [ 'author_name' => 'Ada' ] );

    $this->getJson( route( 'artisanpack.ecommerce.admin.reviews.show', [ 'review' => $review->id ] ) )->assertForbidden();

    $actions = reviewsPage()['table']['rows'][0]['cells']['actions'];

    expect( $actions['viewUrl'] )->toBeNull()
        ->and( array_column( $actions['moderation'], 'ariaLabel' ) )->toBe( [ 'Approve the review by Ada', 'Reject the review by Ada', 'Mark the review by Ada as spam' ] );
} );

it( 'offers Read and Delete in the row, named for the author', function (): void {
    ProductReview::factory()->create( [ 'author_name' => 'Ada' ] );

    $actions = reviewsPage()['table']['rows'][0]['cells']['actions'];

    expect( $actions['viewUrl'] )->not->toBeNull()
        ->and( $actions['moderation'] )->toBe( [] )
        ->and( $actions['labels'] )->toBe( [ 'view' => 'Read the review by Ada', 'delete' => 'Delete the review by Ada' ] );
} );

it( 'offers Back to pending, not Approve, for an approved review', function (): void {
    $review = ProductReview::factory()->approved()->create( [ 'author_name' => 'Ada' ] );

    $moderation = collect( reviewDrawer( $review )['moderation'] );

    expect( $moderation->pluck( 'action' )->all() )->toBe( [ 'reject', 'spam', 'requeue' ] )
        ->and( $moderation->firstWhere( 'action', 'requeue' )['ariaLabel'] )->toBe( 'Move the review by Ada back to pending' );
} );

it( 'names the stars in the current locale', function (): void {
    ProductReview::factory()->create( [ 'rating' => 2 ] );
    app()->setLocale( 'de' );

    expect( reviewsPage()['table']['rows'][0]['cells']['rating']['label'] )->toBe( '2 von 5' );
} );
