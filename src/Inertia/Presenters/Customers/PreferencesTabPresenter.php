<?php

/**
 * Customer notification preferences tab presenter.
 *
 * @package    ArtisanPack_UI
 * @subpackage EcommerceAdminInertia
 *
 * @since      1.0.0
 */

declare( strict_types=1 );

namespace ArtisanPackUI\EcommerceAdminInertia\Inertia\Presenters\Customers;

use ArtisanPackUI\Ecommerce\Models\Customer;
use ArtisanPackUI\Ecommerce\Models\CustomerNotificationPreference;
use ArtisanPackUI\Ecommerce\Services\NotificationPreferenceService;
use ArtisanPackUI\EcommerceAdminInertia\Support\AdminRoutes;
use Illuminate\Contracts\Auth\Authenticatable;
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\Str;

/**
 * The customer page's Notification preferences tab (ecommerce-admin-livewire's
 * `Customers\PreferencesTab`): one switch per channel and category, read
 * through the engine's `NotificationPreferenceService`.
 *
 * Staff with `customer.update` can override them (`PUT url` with
 * `preferences[channel][category]`), for example after a customer asks by
 * phone to stop review requests. Transactional messages can't be turned off,
 * so they are `locked` and never written.
 *
 * @package    ArtisanPack_UI
 * @subpackage EcommerceAdminInertia
 *
 * @since      1.0.0
 */
final class PreferencesTabPresenter
{
    /**
     * The tab's props, or null for a user who may not view the customer.
     *
     * @since 1.0.0
     *
     * @param  Customer              $customer  The customer.
     * @param  Authenticatable|null  $user      The current user.
     *
     * @return array<string, mixed>|null
     */
    public static function present( Customer $customer, ?Authenticatable $user ): ?array
    {
        $gate = Gate::forUser( $user );

        if ( ! $gate->allows( 'view', $customer ) ) {
            return null;
        }

        $canUpdate = $gate->allows( 'update', $customer );
        $channels  = app( NotificationPreferenceService::class )->channels();

        return [
            'canUpdate'  => $canUpdate,
            'channels'   => array_map( static fn ( string $channel ): array => [ 'key' => $channel, 'label' => self::channelLabel( $channel ) ], $channels ),
            'categories' => array_map(
                static fn ( string $category ): array => [
                    'key'    => $category,
                    'label'  => self::categoryLabel( $category ),
                    'locked' => CustomerNotificationPreference::CATEGORY_TRANSACTIONAL === $category,
                ],
                CustomerNotificationPreference::CATEGORIES,
            ),
            'values'     => (object) self::stored( $customer ),
            'url'        => $canUpdate && AdminRoutes::has( 'customers.preferences.update' ) ? AdminRoutes::url( 'customers.preferences.update', [ 'customer' => $customer->getKey() ] ) : null,
        ];
    }

    /**
     * A category's label.
     *
     * @since 1.0.0
     *
     * @param  string  $category  Category key.
     *
     * @return string
     */
    public static function categoryLabel( string $category ): string
    {
        return match ( $category ) {
            'transactional'    => __( 'Order and account messages' ),
            'shipping-updates' => __( 'Shipping updates' ),
            'review-requests'  => __( 'Review requests' ),
            'marketing'        => __( 'Marketing' ),
            'abandoned-cart'   => __( 'Abandoned cart reminders' ),
            'back-in-stock'    => __( 'Back-in-stock alerts' ),
            default            => Str::headline( $category ),
        };
    }

    /**
     * A channel's label.
     *
     * @since 1.0.0
     *
     * @param  string  $channel  Channel key.
     *
     * @return string
     */
    public static function channelLabel( string $channel ): string
    {
        return match ( $channel ) {
            'mail'     => __( 'Email' ),
            'sms'      => __( 'SMS' ),
            'database' => __( 'In-app' ),
            default    => Str::headline( $channel ),
        };
    }

    /**
     * The stored preferences: channel => category => enabled.
     *
     * @since 1.0.0
     *
     * @param  Customer  $customer  The customer.
     *
     * @return array<string, array<string, bool>>
     */
    public static function stored( Customer $customer ): array
    {
        $state = [];

        foreach ( app( NotificationPreferenceService::class )->all( $customer ) as $row ) {
            $state[ (string) $row['channel'] ][ (string) $row['category'] ] = (bool) $row['is_enabled'];
        }

        return $state;
    }
}
