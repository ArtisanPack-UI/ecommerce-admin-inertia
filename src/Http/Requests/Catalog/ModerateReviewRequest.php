<?php

/**
 * Request to moderate one review.
 *
 * @package    ArtisanPack_UI
 * @subpackage EcommerceAdminInertia
 *
 * @since      1.0.0
 */

declare( strict_types=1 );

namespace ArtisanPackUI\EcommerceAdminInertia\Http\Requests\Catalog;

use ArtisanPackUI\Ecommerce\Models\ProductReview;
use ArtisanPackUI\EcommerceAdminInertia\Inertia\Presenters\Catalog\ReviewsPresenter;
use Illuminate\Support\Facades\Gate;
use Illuminate\Validation\Rule;

/**
 * Moderates one review (`review.moderate` on it): `action` is `approve`,
 * `spam` or `requeue`.
 *
 * @package    ArtisanPack_UI
 * @subpackage EcommerceAdminInertia
 *
 * @since      1.0.0
 */
class ModerateReviewRequest extends CatalogRequest
{
    /**
     * The review, or null when it is gone.
     *
     * @since 1.0.0
     *
     * @return ProductReview|null
     */
    public function review(): ?ProductReview
    {
        return ProductReview::query()->find( (int) $this->route( 'review' ) );
    }

    /**
     * Whether the user may moderate the review.
     *
     * @since 1.0.0
     *
     * @return bool
     */
    public function authorize(): bool
    {
        $review = $this->review();

        return $this->viewsScreen( 'reviews' ) && $this->allows( 'review.moderate' ) && ( null === $review || Gate::forUser( $this->user() )->allows( 'moderate', $review ) );
    }

    /**
     * The validation rules.
     *
     * @since 1.0.0
     *
     * @return array<string, mixed>
     */
    public function rules(): array
    {
        return [ 'action' => [ 'required', Rule::in( array_keys( ReviewsPresenter::MODERATIONS ) ) ] ];
    }
}
