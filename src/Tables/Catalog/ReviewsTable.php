<?php

/**
 * Reviews table.
 *
 * @package    ArtisanPack_UI
 * @subpackage EcommerceAdminInertia
 *
 * @since      1.0.0
 */

declare( strict_types=1 );

namespace ArtisanPackUI\EcommerceAdminInertia\Tables\Catalog;

use ArtisanPackUI\Ecommerce\Models\Product;
use ArtisanPackUI\Ecommerce\Models\ProductReview;
use ArtisanPackUI\Ecommerce\Services\ReviewService;
use ArtisanPackUI\Ecommerce\Support\LocalizedDate;
use ArtisanPackUI\EcommerceAdminInertia\Inertia\Presenters\Catalog\ReviewsPresenter;
use ArtisanPackUI\EcommerceAdminInertia\Inertia\Presenters\StatusBadgePresenter;
use ArtisanPackUI\EcommerceAdminInertia\Queries\ResourceQuery;
use ArtisanPackUI\EcommerceAdminInertia\Queries\ReviewsQuery;
use ArtisanPackUI\EcommerceAdminInertia\Support\AdminRoutes;
use ArtisanPackUI\EcommerceAdminInertia\Support\Authorization;
use ArtisanPackUI\EcommerceAdminInertia\Support\NavBadges;
use ArtisanPackUI\EcommerceAdminInertia\Tables\ResourceTable;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Gate;

/**
 * The reviews moderation list (spec §7.7): product, rating, author,
 * verified purchase, the review's text, status and date, with Approve,
 * Reject (with the request's optional `reason`), Mark as spam, Back to
 * pending, Delete and Export as bulk actions.
 *
 * The list opens on pending reviews: a request without `filters[status]`
 * gets `pending`, and `filters[status]=any` lists every status.
 *
 * @package    ArtisanPack_UI
 * @subpackage EcommerceAdminInertia
 *
 * @since      1.0.0
 */
class ReviewsTable extends ResourceTable
{
    /**
     * The status filter value that lists every status.
     *
     * @since 1.0.0
     *
     * @var string
     */
    public const ANY_STATUS = 'any';

    /**
     * The request field the Reject action's reason is read from.
     *
     * @since 1.0.0
     *
     * @var string
     */
    public const REASON = 'reason';

    /**
     * The screen key.
     *
     * @since 1.0.0
     *
     * @return string
     */
    public function screen(): string
    {
        return 'reviews';
    }

    /**
     * Moderates the selected reviews the user may moderate.
     *
     * @since 1.0.0
     *
     * @param  Builder  $selection  The selected reviews.
     * @param  string   $action     `approve`, `reject`, `spam` or `requeue`.
     *
     * @return string|null
     */
    public function moderateSelection( Builder $selection, string $action ): ?string
    {
        $service = app( ReviewService::class );
        $reason  = 'reject' === $action ? trim( (string) request()->input( self::REASON, '' ) ) : null;
        $engine  = 'reject' === $action ? 'reject' : ReviewsPresenter::MODERATIONS[ $action ];
        $ids     = ( clone $selection )->reorder()->pluck( $selection->qualifyColumn( 'id' ) )->all();
        $gate    = Gate::forUser( $this->user() );
        $actorId = auth()->id();
        $changed = 0;
        $denied  = 0;

        DB::transaction( static function () use ( $ids, $service, $engine, $reason, $gate, $actorId, &$changed, &$denied ): void {
            foreach ( array_chunk( $ids, 200 ) as $chunk ) {
                foreach ( ProductReview::query()->whereKey( $chunk )->get() as $review ) {
                    if ( ! $gate->allows( 'moderate', $review ) ) {
                        ++$denied;

                        continue;
                    }

                    $service->moderate( $review, $engine, $reason, is_numeric( $actorId ) ? (int) $actorId : null );
                    ++$changed;
                }
            }
        } );

        NavBadges::flush();

        return self::withDeniedNote( self::message( $action, $changed ), $denied );
    }

    /**
     * Deletes the selected reviews the user may delete.
     *
     * @since 1.0.0
     *
     * @param  Builder  $selection  The selected reviews.
     *
     * @return string|null
     */
    public function deleteSelection( Builder $selection ): ?string
    {
        $service = app( ReviewService::class );
        $ids     = ( clone $selection )->reorder()->pluck( $selection->qualifyColumn( 'id' ) )->all();
        $gate    = Gate::forUser( $this->user() );
        $deleted = 0;
        $denied  = 0;

        DB::transaction( static function () use ( $ids, $service, $gate, &$deleted, &$denied ): void {
            foreach ( array_chunk( $ids, 200 ) as $chunk ) {
                foreach ( ProductReview::query()->whereKey( $chunk )->get() as $review ) {
                    if ( ! $gate->allows( 'delete', $review ) ) {
                        ++$denied;

                        continue;
                    }

                    $service->delete( $review );
                    ++$deleted;
                }
            }
        } );

        NavBadges::flush();

        return self::withDeniedNote( trans_choice( ':count review deleted.|:count reviews deleted.', $deleted, [ 'count' => $deleted ] ), $denied );
    }

    /**
     * The toast after moderating reviews.
     *
     * @since 1.0.0
     *
     * @param  string  $action  `approve`, `reject`, `spam` or `requeue`.
     * @param  int     $count   How many changed.
     *
     * @return string
     */
    public static function message( string $action, int $count ): string
    {
        return match ( $action ) {
            'approve' => trans_choice( ':count review approved.|:count reviews approved.', $count, [ 'count' => $count ] ),
            'reject'  => trans_choice( ':count review rejected.|:count reviews rejected.', $count, [ 'count' => $count ] ),
            'spam'    => trans_choice( ':count review marked as spam.|:count reviews marked as spam.', $count, [ 'count' => $count ] ),
            default   => trans_choice( ':count review moved back to pending.|:count reviews moved back to pending.', $count, [ 'count' => $count ] ),
        };
    }

    /**
     * The query.
     *
     * @since 1.0.0
     *
     * @return ResourceQuery
     */
    protected function query(): ResourceQuery
    {
        return new ReviewsQuery();
    }

    /**
     * The ability that opens the table.
     *
     * @since 1.0.0
     *
     * @return string
     */
    protected function ability(): string
    {
        return 'review.viewAny';
    }

    /**
     * The caption.
     *
     * @since 1.0.0
     *
     * @return string
     */
    protected function caption(): string
    {
        return __( 'Reviews' );
    }

    /**
     * The route-name base.
     *
     * @since 1.0.0
     *
     * @return string|null
     */
    protected function routeBase(): ?string
    {
        return 'reviews';
    }

    /**
     * A row's name: the review's author.
     *
     * @since 1.0.0
     *
     * @param  Model  $row  The review.
     *
     * @return string
     */
    protected function rowLabel( Model $row ): string
    {
        return __( 'Review by :author', [ 'author' => $row->getAttribute( 'author_name' ) ] );
    }

    /**
     * The columns.
     *
     * @since 1.0.0
     *
     * @return array<int, array<string, mixed>>
     */
    protected function columns(): array
    {
        $user        = $this->user();
        $canView     = Authorization::allows( $user, 'review.view' );
        $canModerate = Authorization::allows( $user, 'review.moderate' );
        $canDelete   = Authorization::allows( $user, 'review.delete' );

        return [
            [
                'key'       => 'product',
                'label'     => __( 'Product' ),
                'component' => 'reviewProduct',
                'value'     => static fn ( ProductReview $review ): ?array => null === $review->product ? null : [
                    'name' => (string) $review->product->name,
                    'url'  => AdminRoutes::has( 'products.edit' ) ? AdminRoutes::url( 'products.edit', [ 'product' => $review->product_id ] ) : null,
                ],
                'export'    => static fn ( ProductReview $review ): string => (string) ( $review->product?->name ?? '' ),
            ],
            [
                'key'       => 'rating',
                'label'     => __( 'Rating' ),
                'sortable'  => true,
                'component' => 'reviewRating',
                'value'     => static fn ( ProductReview $review ): array => ReviewsPresenter::rating( $review ),
                'export'    => static fn ( ProductReview $review ): int => (int) $review->rating,
            ],
            [
                'key'   => 'author',
                'label' => __( 'Author' ),
                'value' => static fn ( ProductReview $review ): string => (string) $review->author_name,
            ],
            [
                'key'       => 'verified',
                'label'     => __( 'Verified purchase' ),
                'component' => 'reviewVerified',
                'value'     => static fn ( ProductReview $review ): array => [ 'verified' => (bool) $review->is_verified_purchase ],
                'export'    => static fn ( ProductReview $review ): int => $review->is_verified_purchase ? 1 : 0,
            ],
            [
                'key'    => 'excerpt',
                'label'  => __( 'Review' ),
                'value'  => static fn ( ProductReview $review ): string => ReviewsPresenter::reviewText( $review ),
                'export' => static fn ( ProductReview $review ): string => ReviewsPresenter::excerpt( $review ),
            ],
            [
                'key'       => 'status',
                'label'     => __( 'Status' ),
                'component' => 'statusBadge',
                'value'     => static fn ( ProductReview $review ): ?array => StatusBadgePresenter::present( 'review', (string) $review->status ),
                'export'    => static fn ( ProductReview $review ): string => ReviewsPresenter::statusLabel( (string) $review->status ),
            ],
            [
                'key'      => 'submitted',
                'label'    => __( 'Submitted' ),
                'sortable' => true,
                'value'    => static fn ( ProductReview $review ): string => null === $review->created_at ? '' : LocalizedDate::format( $review->created_at ),
                'export'   => static fn ( ProductReview $review ): string => $review->created_at?->format( DATE_ATOM ) ?? '',
            ],
            [
                'key'         => 'actions',
                'label'       => __( 'Actions' ),
                'labelHidden' => true,
                'component'   => 'reviewActions',
                'exportable'  => false,
                'value'       => static fn ( ProductReview $review ): array => [
                    'viewUrl'    => $canView ? AdminRoutes::url( 'reviews.show', [ 'review' => $review->getKey() ] ) : null,
                    // Without the drawer, the row carries the moderation buttons.
                    'moderation' => ! $canView && $canModerate ? ReviewsPresenter::moderation( $review ) : [],
                    'deletable'  => $canDelete,
                    'labels'     => [
                        'view'   => __( 'Read the review by :author', [ 'author' => $review->author_name ] ),
                        'delete' => __( 'Delete the review by :author', [ 'author' => $review->author_name ] ),
                    ],
                ],
            ],
        ];
    }

    /**
     * The filters: status, rating, product and verified purchases.
     *
     * @since 1.0.0
     *
     * @return array<int, array<string, mixed>>
     */
    protected function filters(): array
    {
        // `any` is a real option, so the table's state echoes it and later
        // requests (paging, sorting, bulk actions, export) keep every status
        // instead of falling back to pending.
        $statuses = [ [ 'id' => self::ANY_STATUS, 'name' => __( 'Any' ) ] ];

        foreach ( ReviewsPresenter::statuses() as $id => $name ) {
            $statuses[] = [ 'id' => $id, 'name' => $name ];
        }

        return [
            [ 'key' => 'status', 'label' => __( 'Status' ), 'type' => 'select', 'options' => $statuses ],
            [
                'key'     => 'rating',
                'label'   => __( 'Rating' ),
                'type'    => 'select',
                'options' => array_map(
                    static fn ( int $stars ): array => [ 'id' => (string) $stars, 'name' => trans_choice( ':count star|:count stars', $stars, [ 'count' => $stars ] ) ],
                    [ 5, 4, 3, 2, 1 ],
                ),
            ],
            [ 'key' => 'product', 'label' => __( 'Product' ), 'type' => 'select', 'options' => self::productOptions() ],
            [ 'key' => 'verified', 'label' => __( 'Verified purchases only' ), 'type' => 'boolean' ],
        ];
    }

    /**
     * The bulk actions.
     *
     * @since 1.0.0
     *
     * @return array<int, array<string, mixed>>
     */
    protected function bulkActions(): array
    {
        return [
            [
                'key'     => 'approve',
                'label'   => __( 'Approve' ),
                'icon'    => 'check',
                'ability' => 'review.moderate',
                'handler' => fn ( Builder $selection ): ?string => $this->moderateSelection( $selection, 'approve' ),
            ],
            [
                'key'     => 'reject',
                'label'   => __( 'Reject' ),
                'icon'    => 'circle-x',
                'ability' => 'review.moderate',
                'handler' => fn ( Builder $selection ): ?string => $this->moderateSelection( $selection, 'reject' ),
            ],
            [
                'key'     => 'spam',
                'label'   => __( 'Mark as spam' ),
                'icon'    => 'triangle-alert',
                'ability' => 'review.moderate',
                'handler' => fn ( Builder $selection ): ?string => $this->moderateSelection( $selection, 'spam' ),
            ],
            [
                'key'     => 'requeue',
                'label'   => __( 'Back to pending' ),
                'icon'    => 'undo-2',
                'ability' => 'review.moderate',
                'handler' => fn ( Builder $selection ): ?string => $this->moderateSelection( $selection, 'requeue' ),
            ],
            [
                'key'     => 'delete',
                'label'   => __( 'Delete' ),
                'icon'    => 'trash',
                'ability' => 'review.delete',
                'confirm' => __( 'Delete the selected reviews? This cannot be undone.' ),
                'handler' => fn ( Builder $selection ): ?string => $this->deleteSelection( $selection ),
            ],
            $this->exportBulkAction(),
        ];
    }

    /**
     * The reviewed products, for the product filter.
     *
     * @since 1.0.0
     *
     * @return array<int, array{id: string, name: string}>
     */
    private static function productOptions(): array
    {
        return Product::query()
            ->whereIn( 'id', ProductReview::query()->select( 'product_id' ) )
            ->orderBy( 'name' )
            ->get( [ 'id', 'name' ] )
            ->map( static fn ( Product $product ): array => [ 'id' => (string) $product->id, 'name' => (string) $product->name ] )
            ->all();
    }
}
