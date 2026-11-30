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

use ArtisanPackUI\EcommerceAdminInertia\Support\Authorization;
use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Foundation\Http\FormRequest;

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
