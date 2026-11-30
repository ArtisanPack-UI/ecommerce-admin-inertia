<?php

/**
 * Admin toasts.
 *
 * @package    ArtisanPack_UI
 * @subpackage EcommerceAdminInertia
 *
 * @since      1.0.0
 */

declare( strict_types=1 );

namespace ArtisanPackUI\EcommerceAdminInertia\Support;

/**
 * Queues toasts for the next admin page the user sees.
 *
 * The Inertia counterpart of ecommerce-admin-livewire's `SendsToasts`: a
 * controller action queues a toast and redirects, and the page that loads
 * next receives it in the `ecommerceAdmin.toasts` shared prop, which the
 * React and Vue layouts hand to the toaster. Toasts are flashed to the
 * session, so each one is shown once.
 *
 * @package    ArtisanPack_UI
 * @subpackage EcommerceAdminInertia
 *
 * @since      1.0.0
 */
final class Toasts
{
    /**
     * The session key the queued toasts are flashed under.
     *
     * @since 1.0.0
     *
     * @var string
     */
    public const SESSION_KEY = 'ecommerce-admin-inertia.toasts';

    /**
     * Queues a success toast.
     *
     * @since 1.0.0
     *
     * @param  string       $title        The toast title.
     * @param  string|null  $description  Optional detail below the title.
     *
     * @return void
     */
    public static function success( string $title, ?string $description = null ): void
    {
        self::push( 'success', $title, $description );
    }

    /**
     * Queues a warning toast.
     *
     * @since 1.0.0
     *
     * @param  string       $title        The toast title.
     * @param  string|null  $description  Optional detail below the title.
     *
     * @return void
     */
    public static function warning( string $title, ?string $description = null ): void
    {
        self::push( 'warning', $title, $description );
    }

    /**
     * Queues an error toast.
     *
     * @since 1.0.0
     *
     * @param  string       $title        The toast title.
     * @param  string|null  $description  Optional detail below the title.
     *
     * @return void
     */
    public static function error( string $title, ?string $description = null ): void
    {
        self::push( 'error', $title, $description );
    }

    /**
     * Queues a toast.
     *
     * @since 1.0.0
     *
     * @param  string       $color        `success`, `warning`, `error` or `info`.
     * @param  string       $title        The toast title.
     * @param  string|null  $description  Optional detail below the title.
     *
     * @return void
     */
    public static function push( string $color, string $title, ?string $description = null ): void
    {
        if ( ! app()->bound( 'session' ) ) {
            return;
        }

        $session = app( 'session' );
        $toasts  = (array) $session->get( self::SESSION_KEY, [] );

        $toasts[] = [
            'title'       => $title,
            'description' => $description,
            'color'       => $color,
        ];

        $session->flash( self::SESSION_KEY, $toasts );
    }

    /**
     * The toasts queued for this request, removed from the session.
     *
     * @since 1.0.0
     *
     * @return array<int, array{title: string, description: string|null, color: string}>
     */
    public static function pull(): array
    {
        if ( ! app()->bound( 'session' ) ) {
            return [];
        }

        return array_values( array_filter(
            (array) app( 'session' )->pull( self::SESSION_KEY, [] ),
            static fn ( mixed $toast ): bool => is_array( $toast ) && isset( $toast['title'], $toast['color'] ),
        ) );
    }
}
