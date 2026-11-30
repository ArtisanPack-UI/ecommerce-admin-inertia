<?php

/**
 * Base request of the catalog list screens.
 *
 * @package    ArtisanPack_UI
 * @subpackage EcommerceAdminInertia
 *
 * @since      1.0.0
 */

declare( strict_types=1 );

namespace ArtisanPackUI\EcommerceAdminInertia\Http\Requests\Catalog;

use ArtisanPackUI\Ecommerce\Models\DigitalFile;
use ArtisanPackUI\Ecommerce\Models\Product;
use ArtisanPackUI\Ecommerce\Models\ProductReview;
use ArtisanPackUI\EcommerceAdminInertia\Support\Authorization;
use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Support\Facades\Gate;

/**
 * A write on a catalog list screen (categories, tags, inventory, digital
 * files, license keys, reviews): refuses with the admin's 403 message.
 *
 * @package    ArtisanPack_UI
 * @subpackage EcommerceAdminInertia
 *
 * @since      1.0.0
 */
abstract class CatalogRequest extends FormRequest
{
    /**
     * Whether the user holds an engine ability (`{resource}.{action}`).
     *
     * @since 1.0.0
     *
     * @param  string  $ability  The ability.
     * @param  mixed   $subject  The record, if any.
     *
     * @return bool
     */
    protected function allows( string $ability, mixed $subject = null ): bool
    {
        return Authorization::allows( $this->user(), $ability, $subject );
    }

    /**
     * Whether the user may open the screen the request belongs to, as
     * ecommerce-admin-livewire checked on every request to it: categories
     * and tags need `viewAny` on products, inventory `inventory.viewAny`,
     * digital files and reviews `viewAny` on their models.
     *
     * @since 1.0.0
     *
     * @param  string  $screen  `categories`, `tags`, `inventory`, `digital-files` or `reviews`.
     *
     * @return bool
     */
    protected function viewsScreen( string $screen ): bool
    {
        $gate = Gate::forUser( $this->user() );

        return match ( $screen ) {
            'categories', 'tags' => $gate->allows( 'viewAny', Product::class ),
            'inventory'          => $this->allows( 'inventory.viewAny' ),
            'digital-files'      => $gate->allows( 'viewAny', DigitalFile::class ),
            'reviews'            => $gate->allows( 'viewAny', ProductReview::class ),
            default              => false,
        };
    }

    /**
     * Refuses the request with the admin's message.
     *
     * @since 1.0.0
     *
     * @throws AuthorizationException
     *
     * @return void
     */
    protected function failedAuthorization(): void
    {
        throw new AuthorizationException( __( 'You are not allowed to do that.' ) );
    }
}
