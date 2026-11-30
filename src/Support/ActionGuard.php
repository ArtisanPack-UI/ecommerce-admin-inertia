<?php

/**
 * Action tokens for one-shot writes.
 *
 * @package    ArtisanPack_UI
 * @subpackage EcommerceAdminInertia
 *
 * @since      1.0.0
 */

declare( strict_types=1 );

namespace ArtisanPackUI\EcommerceAdminInertia\Support;

use Illuminate\Database\Eloquent\Model;
use Throwable;

/**
 * Issues and checks the action tokens that make a write run once.
 *
 * The Inertia counterpart of ecommerce-admin-livewire's `WithActionToken`.
 * A page that offers a one-shot write (a destructive bulk action, a refund,
 * a cancellation, ...) sends a token in its props from {@see self::issue()};
 * the client posts it back with the write, and the controller wraps the write
 * in {@see self::run()}. A token is scoped to the user, a context (the screen,
 * for example `table.tags`), the action and an optional subject, expires after
 * {@see ActionTokens::TTL_SECONDS} and is spent on first use, so a double
 * submit or a replay changes nothing.
 *
 * @package    ArtisanPack_UI
 * @subpackage EcommerceAdminInertia
 *
 * @since      1.0.0
 */
final class ActionGuard
{
    /**
     * Mints a token for an action.
     *
     * @since 1.0.0
     *
     * @param  string  $context  Where the action is offered, such as `table.tags` or `orders.show`.
     * @param  string  $action   The action, such as `bulk.delete` or `refund`.
     * @param  mixed   $subject  The model or key the action is for, if any.
     *
     * @return string
     */
    public static function issue( string $context, string $action, mixed $subject = null ): string
    {
        return ActionTokens::mint( auth()->user(), self::scope( $context, $action, $subject ) );
    }

    /**
     * Runs a write once for a valid, unspent token.
     *
     * An invalid or expired token, or one already spent, queues a warning
     * toast and runs nothing. When the write throws, the token is released
     * (so the user can retry) unless `$releaseOn` is given and the exception
     * is none of its classes; the exception is rethrown.
     *
     * @since 1.0.0
     *
     * @param  string                          $token      The token the client sent.
     * @param  string                          $context    The context it was issued for.
     * @param  string                          $action     The action it was issued for.
     * @param  callable(): mixed               $write      The write.
     * @param  mixed                           $subject    The subject it was issued for.
     * @param  array<int, class-string>|null   $releaseOn  Exceptions that release the token (null: any).
     *
     * @return mixed The write's result, or null when the token was refused.
     */
    public static function run( string $token, string $context, string $action, callable $write, mixed $subject = null, ?array $releaseOn = null ): mixed
    {
        $user  = auth()->user();
        $scope = self::scope( $context, $action, $subject );

        if ( ! ActionTokens::isValid( $user, $scope, $token ) ) {
            Toasts::warning( __( 'This action has expired.' ), __( 'Reload the page and try again.' ) );

            return null;
        }

        if ( ! ActionTokens::consume( $user, $context . '.' . $action, $scope, $token ) ) {
            Toasts::warning( __( 'That action was already submitted.' ), __( 'Nothing was changed the second time.' ) );

            return null;
        }

        try {
            return $write();
        } catch ( Throwable $exception ) {
            if ( self::releases( $exception, $releaseOn ) ) {
                ActionTokens::release( $user, $context . '.' . $action, $token );
            }

            throw $exception;
        }
    }

    /**
     * The scope a token is signed over.
     *
     * @since 1.0.0
     *
     * @param  string  $context  The context.
     * @param  string  $action   The action.
     * @param  mixed   $subject  The subject.
     *
     * @return string
     */
    public static function scope( string $context, string $action, mixed $subject = null ): string
    {
        $subjectKey = match ( true ) {
            $subject instanceof Model => $subject::class . ':' . $subject->getKey(),
            is_scalar( $subject )     => (string) $subject,
            default                   => '',
        };

        return $context . '|' . $action . '|' . $subjectKey;
    }

    /**
     * Whether an exception releases the token.
     *
     * @since 1.0.0
     *
     * @param  Throwable                      $exception  The exception.
     * @param  array<int, class-string>|null  $releaseOn  The classes that release it (null: any).
     *
     * @return bool
     */
    private static function releases( Throwable $exception, ?array $releaseOn ): bool
    {
        if ( null === $releaseOn ) {
            return true;
        }

        foreach ( $releaseOn as $class ) {
            if ( is_string( $class ) && $exception instanceof $class ) {
                return true;
            }
        }

        return false;
    }
}
