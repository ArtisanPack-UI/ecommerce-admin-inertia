<?php

/**
 * Customer notification preferences controller.
 *
 * @package    ArtisanPack_UI
 * @subpackage EcommerceAdminInertia
 *
 * @since      1.0.0
 */

declare( strict_types=1 );

namespace ArtisanPackUI\EcommerceAdminInertia\Http\Controllers;

use ArtisanPackUI\Ecommerce\Models\CustomerNotificationPreference;
use ArtisanPackUI\Ecommerce\Services\NotificationPreferenceService;
use ArtisanPackUI\EcommerceAdminInertia\Http\Requests\Customers\UpdateCustomerPreferencesRequest;
use ArtisanPackUI\EcommerceAdminInertia\Support\Toasts;
use Illuminate\Http\RedirectResponse;
use Illuminate\Routing\Controller;

/**
 * Saves a customer's notification preferences from the customer page's
 * tab. Needs `update` on the customer. Every channel and category is
 * written except the transactional ones, which can't be turned off.
 *
 * @package    ArtisanPack_UI
 * @subpackage EcommerceAdminInertia
 *
 * @since      1.0.0
 */
class CustomerPreferencesController extends Controller
{
    /**
     * Saves every switch except the transactional ones.
     *
     * @since 1.0.0
     *
     * @param  UpdateCustomerPreferencesRequest  $request  The request.
     *
     * @return RedirectResponse
     */
    public function update( UpdateCustomerPreferencesRequest $request ): RedirectResponse
    {
        $service     = app( NotificationPreferenceService::class );
        $preferences = (array) ( $request->validated( 'preferences' ) ?? [] );
        $rows        = [];

        foreach ( $service->channels() as $channel ) {
            foreach ( CustomerNotificationPreference::CATEGORIES as $category ) {
                if ( CustomerNotificationPreference::CATEGORY_TRANSACTIONAL === $category ) {
                    continue;
                }

                $rows[] = [
                    'channel'    => $channel,
                    'category'   => $category,
                    'is_enabled' => filter_var( $preferences[ $channel ][ $category ] ?? false, FILTER_VALIDATE_BOOLEAN ),
                ];
            }
        }

        $service->update( $request->customer(), $rows );

        Toasts::success( __( 'Notification preferences saved.' ) );

        return back( 303 );
    }
}
