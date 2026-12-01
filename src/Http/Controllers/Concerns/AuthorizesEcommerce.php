<?php

/**
 * Ecommerce authorization for controllers.
 *
 * @package    ArtisanPack_UI
 * @subpackage EcommerceAdminInertia
 *
 * @since      1.0.0
 */

declare( strict_types=1 );

namespace ArtisanPackUI\EcommerceAdminInertia\Http\Controllers\Concerns;

use ArtisanPackUI\EcommerceAdminInertia\Support\Authorization;
use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Support\Facades\Gate;

/**
 * Policy and ability checks that answer 403 with the admin's message, as
 * ecommerce-admin-livewire's `AuthorizesEcommerce` does.
 *
 * @package    ArtisanPack_UI
 * @subpackage EcommerceAdminInertia
 *
 * @since      1.0.0
 */
trait AuthorizesEcommerce
{
    /**
     * Authorizes a policy ability on a subject, or answers 403.
     *
     * @since 1.0.0
     *
     * @param  string         $ability  The policy ability, such as `update`.
     * @param  object|string  $subject  The model or model class.
     *
     * @return void
     */
    protected function authorizeEcommerce( string $ability, object|string $subject ): void
    {
        try {
            Gate::forUser( auth()->user() )->authorize( $ability, $subject );
        } catch ( AuthorizationException ) {
            $this->denyEcommerce();
        }
    }

    /**
     * Authorizes an engine ability (`{resource}.{action}`), or answers 403.
     *
     * @since 1.0.0
     *
     * @param  string  $ability  The ability.
     * @param  mixed   $subject  The subject, if any.
     *
     * @return void
     */
    protected function authorizeEcommerceAbility( string $ability, mixed $subject = null ): void
    {
        if ( ! Authorization::allows( auth()->user(), $ability, $subject ) ) {
            $this->denyEcommerce();
        }
    }

    /**
     * Whether the user may do a policy ability on a subject.
     *
     * @since 1.0.0
     *
     * @param  string         $ability  The policy ability.
     * @param  object|string  $subject  The model or model class.
     *
     * @return bool
     */
    protected function canEcommerce( string $ability, object|string $subject ): bool
    {
        return Gate::forUser( auth()->user() )->allows( $ability, $subject );
    }

    /**
     * Answers 403.
     *
     * @since 1.0.0
     *
     * @return never
     */
    protected function denyEcommerce(): never
    {
        abort( 403, __( 'You are not allowed to do that.' ) );
    }

    /**
     * The current user's id, or null.
     *
     * @since 1.0.0
     *
     * @return int|null
     */
    protected function actorId(): ?int
    {
        $id = auth()->id();

        return is_numeric( $id ) ? (int) $id : null;
    }
}
