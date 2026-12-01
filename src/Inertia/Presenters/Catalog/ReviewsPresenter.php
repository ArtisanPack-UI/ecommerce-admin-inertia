<?php

/**
 * Reviews presenter.
 *
 * @package    ArtisanPack_UI
 * @subpackage EcommerceAdminInertia
 *
 * @since      1.0.0
 */

declare( strict_types=1 );

namespace ArtisanPackUI\EcommerceAdminInertia\Inertia\Presenters\Catalog;

use ArtisanPackUI\Ecommerce\Models\ProductReview;
use ArtisanPackUI\Ecommerce\Support\LocalizedDate;
use ArtisanPackUI\EcommerceAdminInertia\Inertia\Presenters\StatusBadgePresenter;
use ArtisanPackUI\EcommerceAdminInertia\Support\AdminRoutes;
use ArtisanPackUI\EcommerceAdminInertia\Support\ProductMedia;
use Illuminate\Support\Str;

/**
 * How reviews read on the reviews screen (`EcommerceAdmin/Reviews/Index`):
 * their text, rating and status, the moderation buttons a review offers,
 * and the review drawer (`GET reviews/{review}`).
 *
 * The title and body are sent as plain text, for the client to escape.
 *
 * @package    ArtisanPack_UI
 * @subpackage EcommerceAdminInertia
 *
 * @since      1.0.0
 */
final class ReviewsPresenter
{
    /**
     * The single-review moderation actions and the engine action each runs.
     *
     * @since 1.0.0
     *
     * @var array<string, string>
     */
    public const MODERATIONS = [
        'approve' => 'approve',
        'spam'    => 'spam',
        'requeue' => 'pending',
    ];

    /**
     * The statuses with their labels.
     *
     * @since 1.0.0
     *
     * @return array<string, string>
     */
    public static function statuses(): array
    {
        return [
            ProductReview::STATUS_PENDING  => __( 'Pending' ),
            ProductReview::STATUS_APPROVED => __( 'Approved' ),
            ProductReview::STATUS_REJECTED => __( 'Rejected' ),
            ProductReview::STATUS_SPAM     => __( 'Spam' ),
        ];
    }

    /**
     * A status's label.
     *
     * @since 1.0.0
     *
     * @param  string  $status  The status.
     *
     * @return string
     */
    public static function statusLabel( string $status ): string
    {
        return self::statuses()[ $status ] ?? $status;
    }

    /**
     * A review's title and body as one line of plain text.
     *
     * @since 1.0.0
     *
     * @param  ProductReview  $review  The review.
     *
     * @return string
     */
    public static function reviewText( ProductReview $review ): string
    {
        $text = trim( (string) ( $review->title ?? '' ) );
        $body = trim( (string) preg_replace( '/\s+/', ' ', strip_tags( (string) ( $review->body ?? '' ) ) ) );

        return '' === $text ? $body : $text . ' — ' . $body;
    }

    /**
     * A review's text cut to 100 characters, for the export.
     *
     * @since 1.0.0
     *
     * @param  ProductReview  $review  The review.
     *
     * @return string
     */
    public static function excerpt( ProductReview $review ): string
    {
        return Str::limit( self::reviewText( $review ), 100 );
    }

    /**
     * A rating, clamped to 0–5, with its accessible name.
     *
     * @since 1.0.0
     *
     * @param  ProductReview  $review  The review.
     *
     * @return array{value: int, max: int, label: string}
     */
    public static function rating( ProductReview $review ): array
    {
        $value = max( 0, min( 5, (int) $review->rating ) );

        return [
            'value' => $value,
            'max'   => 5,
            'label' => __( ':value out of :max', [ 'value' => $value, 'max' => 5 ] ),
        ];
    }

    /**
     * The moderation buttons a review offers (each but its own status).
     *
     * @since 1.0.0
     *
     * @param  ProductReview  $review  The review.
     *
     * @return array<int, array{action: string, label: string, ariaLabel: string, url: string}>
     */
    public static function moderation( ProductReview $review ): array
    {
        $author   = (string) $review->author_name;
        $status   = (string) $review->status;
        $moderate = AdminRoutes::url( 'reviews.moderate', [ 'review' => $review->getKey() ] );
        $actions  = [];

        if ( ProductReview::STATUS_APPROVED !== $status ) {
            $actions[] = [ 'action' => 'approve', 'label' => __( 'Approve' ), 'ariaLabel' => __( 'Approve the review by :author', [ 'author' => $author ] ), 'url' => $moderate ];
        }

        if ( ProductReview::STATUS_REJECTED !== $status ) {
            $actions[] = [ 'action' => 'reject', 'label' => __( 'Reject' ), 'ariaLabel' => __( 'Reject the review by :author', [ 'author' => $author ] ), 'url' => AdminRoutes::url( 'reviews.reject', [ 'review' => $review->getKey() ] ) ];
        }

        if ( ProductReview::STATUS_SPAM !== $status ) {
            $actions[] = [ 'action' => 'spam', 'label' => __( 'Spam' ), 'ariaLabel' => __( 'Mark the review by :author as spam', [ 'author' => $author ] ), 'url' => $moderate ];
        }

        if ( ProductReview::STATUS_PENDING !== $status ) {
            $actions[] = [ 'action' => 'requeue', 'label' => __( 'Back to pending' ), 'ariaLabel' => __( 'Move the review by :author back to pending', [ 'author' => $author ] ), 'url' => $moderate ];
        }

        return $actions;
    }

    /**
     * The review drawer (typed as `ReviewDetail` in `-core`).
     *
     * @since 1.0.0
     *
     * @param  ProductReview  $review       The review, with its product, order and media.
     * @param  bool           $canModerate  Whether the user may moderate.
     * @param  bool           $canDelete    Whether the user may delete.
     *
     * @return array<string, mixed>
     */
    public static function detail( ProductReview $review, bool $canModerate, bool $canDelete ): array
    {
        $order = $review->order;

        return [
            'id'          => (int) $review->id,
            'title'       => __( 'Review by :author', [ 'author' => $review->author_name ] ),
            'status'      => StatusBadgePresenter::present( 'review', (string) $review->status ),
            'verified'    => (bool) $review->is_verified_purchase,
            'product'     => null === $review->product ? null : [
                'name' => (string) $review->product->name,
                'url'  => AdminRoutes::has( 'products.edit' ) ? AdminRoutes::url( 'products.edit', [ 'product' => $review->product_id ] ) : null,
            ],
            'rating'      => self::rating( $review ),
            'author'      => (string) $review->author_name,
            'email'       => filled( $review->author_email ) ? (string) $review->author_email : null,
            'order'       => null === $order ? null : [
                'number' => (string) $order->order_number,
                'url'    => AdminRoutes::has( 'orders.show' ) ? AdminRoutes::url( 'orders.show', [ 'order' => $order->getKey() ] ) : null,
            ],
            'submitted'   => null === $review->created_at ? null : LocalizedDate::format( $review->created_at ),
            'reviewTitle' => filled( $review->title ) ? (string) $review->title : null,
            'body'        => (string) ( $review->body ?? '' ),
            'media'       => $review->media->values()->map( static fn ( $media, int $index ): array => [
                'id'    => (int) $media->media_id,
                'url'   => ProductMedia::safeUrl( ProductMedia::mediaUrl( (int) $media->media_id, 'medium' ) ),
                'alt'   => __( 'Photo :number from the review', [ 'number' => $index + 1 ] ),
                'label' => __( 'Media library file #:id', [ 'id' => (int) $media->media_id ] ),
            ] )->all(),
            'moderation'  => $canModerate ? self::moderation( $review ) : [],
            'deletable'   => $canDelete,
            'deleteLabel' => __( 'Delete the review by :author', [ 'author' => $review->author_name ] ),
        ];
    }
}
