<?php

/**
 * License keys presenter.
 *
 * @package    ArtisanPack_UI
 * @subpackage EcommerceAdminInertia
 *
 * @since      1.0.0
 */

declare( strict_types=1 );

namespace ArtisanPackUI\EcommerceAdminInertia\Inertia\Presenters\Catalog;

use ArtisanPackUI\Ecommerce\Models\LicenseActivation;
use ArtisanPackUI\Ecommerce\Models\LicenseKey;
use ArtisanPackUI\Ecommerce\Support\LocalizedDate;
use ArtisanPackUI\EcommerceAdminInertia\Inertia\Presenters\TimePresenter;
use ArtisanPackUI\EcommerceAdminInertia\Support\ActionGuard;
use ArtisanPackUI\EcommerceAdminInertia\Support\AdminRoutes;
use ArtisanPackUI\EcommerceAdminInertia\Support\Authorization;
use Illuminate\Contracts\Auth\Authenticatable;

/**
 * How license keys read on the license keys screen
 * (`EcommerceAdmin/LicenseKeys/Index`): the key in full for users with
 * `licenseKey.view` on it, else masked to eight dots and its last four
 * characters; its status, customer and activation usage; and the
 * activations drawer (`GET license-keys/{key}/activations`).
 *
 * Machine fingerprints and IP addresses are shown only to users who may
 * view the key.
 *
 * @package    ArtisanPack_UI
 * @subpackage EcommerceAdminInertia
 *
 * @since      1.0.0
 */
final class LicenseKeysPresenter
{
    /**
     * The context the revoke and deactivate tokens are scoped to.
     *
     * @since 1.0.0
     *
     * @var string
     */
    public const TOKEN_CONTEXT = 'license-keys';

    /**
     * A key masked to eight dots and its last four characters.
     *
     * @since 1.0.0
     *
     * @param  string  $key  The key.
     *
     * @return string
     */
    public static function mask( string $key ): string
    {
        return str_repeat( '•', 8 ) . mb_substr( str_replace( '-', '', $key ), -4 );
    }

    /**
     * Whether a user may see a key (and its machines) in full.
     *
     * @since 1.0.0
     *
     * @param  Authenticatable|null  $user  The user.
     * @param  LicenseKey|null       $key   The key, or null for the screen.
     *
     * @return bool
     */
    public static function canViewKeys( ?Authenticatable $user, ?LicenseKey $key = null ): bool
    {
        return Authorization::allows( $user, 'licenseKey.view', $key );
    }

    /**
     * The key as the user may see it.
     *
     * @since 1.0.0
     *
     * @param  LicenseKey            $key   The key.
     * @param  Authenticatable|null  $user  The user.
     *
     * @return string
     */
    public static function displayKey( LicenseKey $key, ?Authenticatable $user ): string
    {
        return self::canViewKeys( $user, $key ) ? (string) $key->key : self::mask( (string) $key->key );
    }

    /**
     * A key's status: `active`, `revoked` or `expired`.
     *
     * @since 1.0.0
     *
     * @param  LicenseKey  $key  The key.
     *
     * @return string
     */
    public static function status( LicenseKey $key ): string
    {
        return match ( true ) {
            $key->is_revoked  => 'revoked',
            $key->isExpired() => 'expired',
            default           => 'active',
        };
    }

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
            'active'  => __( 'Active' ),
            'revoked' => __( 'Revoked' ),
            'expired' => __( 'Expired' ),
        ];
    }

    /**
     * A key's status badge (typed as `LicenseKeyStatus` in `-core`).
     *
     * @since 1.0.0
     *
     * @param  LicenseKey  $key  The key.
     *
     * @return array{status: string, label: string, color: string}
     */
    public static function statusBadge( LicenseKey $key ): array
    {
        $status = self::status( $key );

        return [
            'status' => $status,
            'label'  => self::statuses()[ $status ],
            'color'  => match ( $status ) {
                'revoked' => 'error',
                'expired' => 'neutral',
                default   => 'success',
            },
        ];
    }

    /**
     * The customer a key was sold to: their name, else the email.
     *
     * @since 1.0.0
     *
     * @param  LicenseKey  $key  The key.
     *
     * @return string
     */
    public static function customer( LicenseKey $key ): string
    {
        $order    = $key->orderItem?->order;
        $customer = $order?->customer;
        $name     = trim( (string) ( $customer->first_name ?? '' ) . ' ' . (string) ( $customer->last_name ?? '' ) );

        return '' !== $name ? $name : (string) ( $customer->email ?? $order->email ?? '' );
    }

    /**
     * How full a key's activation slots are, in steps of ten percent, or
     * null when it has no limit (or a limit of zero).
     *
     * @since 1.0.0
     *
     * @param  LicenseKey  $key  The key.
     *
     * @return int|null
     */
    public static function activationLevel( LicenseKey $key ): ?int
    {
        $limit = (int) ( $key->activations_limit ?? 0 );

        if ( null === $key->activations_limit || $limit <= 0 ) {
            return null;
        }

        return (int) ( round( min( 1, max( 0, (int) $key->activations_count / $limit ) ) * 10 ) * 10 );
    }

    /**
     * Whether every activation slot is used.
     *
     * @since 1.0.0
     *
     * @param  LicenseKey  $key  The key.
     *
     * @return bool
     */
    public static function activationsFull( LicenseKey $key ): bool
    {
        return null !== $key->activations_limit && (int) $key->activations_count >= (int) $key->activations_limit;
    }

    /**
     * A key's activation usage (typed as `LicenseKeyActivations` in `-core`).
     *
     * @since 1.0.0
     *
     * @param  LicenseKey  $key  The key.
     *
     * @return array<string, mixed>
     */
    public static function usage( LicenseKey $key ): array
    {
        $used  = (int) $key->activations_count;
        $limit = null === $key->activations_limit ? null : (int) $key->activations_limit;

        return [
            'used'  => $used,
            'limit' => $limit,
            'level' => self::activationLevel( $key ),
            'full'  => self::activationsFull( $key ),
            'label' => null === $limit
                ? __( ':count, no limit', [ 'count' => $used ] )
                : __( ':used of :limit', [ 'used' => $used, 'limit' => $limit ] ),
        ];
    }

    /**
     * The revoke confirmation of a key the user may revoke, or null.
     *
     * @since 1.0.0
     *
     * @param  LicenseKey            $key   The key.
     * @param  Authenticatable|null  $user  The user.
     *
     * @return array{title: string, token: string, url: string}|null
     */
    public static function revocation( LicenseKey $key, ?Authenticatable $user ): ?array
    {
        if ( $key->is_revoked || ! Authorization::allows( $user, 'licenseKey.revoke', $key ) ) {
            return null;
        }

        return [
            'title' => __( 'Revoke :key?', [ 'key' => self::displayKey( $key, $user ) ] ),
            'token' => ActionGuard::issue( self::TOKEN_CONTEXT, 'revoke', $key ),
            'url'   => AdminRoutes::url( 'license-keys.revoke', [ 'key' => $key->getKey() ] ),
        ];
    }

    /**
     * The activations drawer (typed as `LicenseKeyActivationsDrawer` in `-core`).
     *
     * @since 1.0.0
     *
     * @param  LicenseKey            $key   The key, with its order item, order, customer and activations.
     * @param  Authenticatable|null  $user  The user.
     *
     * @return array<string, mixed>
     */
    public static function drawer( LicenseKey $key, ?Authenticatable $user ): array
    {
        $order     = $key->orderItem?->order;
        $canView   = self::canViewKeys( $user, $key );
        $canRevoke = Authorization::allows( $user, 'licenseKey.revoke' );
        $usage     = self::usage( $key );
        $details   = array_values( array_filter( [
            (string) ( $key->orderItem?->product_snapshot['name'] ?? '' ),
            self::customer( $key ),
            null === $order ? __( 'Deleted order' ) : '#' . $order->order_number,
        ], static fn ( string $part ): bool => '' !== $part ) );
        $reason    = $key->meta['revoked_reason'] ?? null;

        return [
            'id'            => (int) $key->id,
            'key'           => self::displayKey( $key, $user ),
            'details'       => implode( ' · ', $details ),
            'revoked'       => (bool) $key->is_revoked,
            'revokedReason' => $key->is_revoked && filled( $reason ) ? __( 'Revoked: :reason', [ 'reason' => $reason ] ) : null,
            'usage'         => $usage + [
                'summary' => match ( true ) {
                    null === $usage['limit'] => trans_choice( ':count activation, no limit.|:count activations, no limit.', $usage['used'], [ 'count' => $usage['used'] ] ),
                    null === $usage['level'] => __( 'This key allows no activations.' ),
                    default                  => __( ':used of :limit activations used.', [ 'used' => $usage['used'], 'limit' => $usage['limit'] ] ),
                },
            ],
            'canViewKeys'   => $canView,
            'machines'      => $key->activations->map( static fn ( LicenseActivation $activation ): array => self::machine( $activation, $key, $canView, $canRevoke ) )->values()->all(),
            'revoke'        => self::revocation( $key, $user ),
        ];
    }

    /**
     * A machine in the drawer.
     *
     * @since 1.0.0
     *
     * @param  LicenseActivation  $activation  The activation.
     * @param  LicenseKey         $key         The key.
     * @param  bool               $canView     Whether the user may see fingerprints and IP addresses.
     * @param  bool               $canRevoke   Whether the user may free slots.
     *
     * @return array<string, mixed>
     */
    private static function machine( LicenseActivation $activation, LicenseKey $key, bool $canView, bool $canRevoke ): array
    {
        $label = self::machineLabel( $activation, $canView );

        return [
            'id'          => (int) $activation->id,
            'machine'     => $label,
            'fingerprint' => $canView ? (string) $activation->machine_fingerprint : null,
            'ipAddress'   => $canView ? $activation->ip_address : null,
            'activated'   => null === $activation->activated_at ? null : LocalizedDate::format( $activation->activated_at ),
            'lastSeen'    => TimePresenter::present( $activation->last_seen_at ),
            'deactivate'  => $canRevoke ? [
                'label' => __( 'Deactivate :machine', [ 'machine' => $label ] ),
                'title' => __( 'Deactivate :machine?', [ 'machine' => $label ] ),
                'token' => ActionGuard::issue( self::TOKEN_CONTEXT, 'deactivate', $activation ),
                'url'   => AdminRoutes::url( 'license-keys.activations.destroy', [ 'key' => $key->getKey(), 'activation' => $activation->getKey() ] ),
            ] : null,
        ];
    }

    /**
     * A machine's name: its fingerprint, or for users who may not view keys
     * its last four characters and when it was activated.
     *
     * @since 1.0.0
     *
     * @param  LicenseActivation  $activation  The activation.
     * @param  bool               $canView     Whether the user may see fingerprints.
     *
     * @return string
     */
    private static function machineLabel( LicenseActivation $activation, bool $canView ): string
    {
        $fingerprint = (string) $activation->machine_fingerprint;

        if ( $canView ) {
            return $fingerprint;
        }

        $masked = mb_strlen( $fingerprint ) > 4 ? '…' . mb_substr( $fingerprint, -4 ) : '…';

        return null === $activation->activated_at
            ? $masked
            : __( ':machine, activated :date', [ 'machine' => $masked, 'date' => LocalizedDate::format( $activation->activated_at ) ] );
    }
}
