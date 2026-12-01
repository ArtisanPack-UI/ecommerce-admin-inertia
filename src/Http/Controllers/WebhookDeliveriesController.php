<?php

/**
 * Webhook deliveries controller.
 *
 * @package    ArtisanPack_UI
 * @subpackage EcommerceAdminInertia
 *
 * @since      1.0.0
 */

declare( strict_types=1 );

namespace ArtisanPackUI\EcommerceAdminInertia\Http\Controllers;

use ArtisanPackUI\Ecommerce\Models\WebhookDelivery;
use ArtisanPackUI\Ecommerce\Models\WebhookSubscription;
use ArtisanPackUI\Ecommerce\Services\WebhookSubscriptionService;
use ArtisanPackUI\EcommerceAdminInertia\Http\Controllers\Concerns\AuthorizesEcommerce;
use ArtisanPackUI\EcommerceAdminInertia\Http\Controllers\Concerns\HandlesResourceTable;
use ArtisanPackUI\EcommerceAdminInertia\Inertia\Presenters\WebhooksPresenter;
use ArtisanPackUI\EcommerceAdminInertia\Support\ActionGuard;
use ArtisanPackUI\EcommerceAdminInertia\Support\Toasts;
use ArtisanPackUI\EcommerceAdminInertia\Tables\ResourceTable;
use ArtisanPackUI\EcommerceAdminInertia\Tables\WebhookDeliveriesTable;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Routing\Controller;

/**
 * A subscription's deliveries log on `EcommerceAdmin/Webhooks/Show`: its
 * export, a delivery's drawer (`GET webhooks/{subscription}/deliveries/
 * {delivery}`, JSON) and replay.
 *
 * Replaying queues a new delivery through `WebhookSubscriptionService::replay()`
 * (the original row stays for the audit trail) once per token. The engine
 * refuses to replay for an inactive subscription, so the screen says to
 * re-enable it first. A delivery of another subscription is not found.
 *
 * @package    ArtisanPack_UI
 * @subpackage EcommerceAdminInertia
 *
 * @since      1.0.0
 */
class WebhookDeliveriesController extends Controller
{
    use AuthorizesEcommerce;
    use HandlesResourceTable;

    /**
     * A delivery's drawer (JSON, typed as `WebhookDeliveryDrawer`).
     *
     * @since 1.0.0
     *
     * @param  Request  $request       The request.
     * @param  string   $subscription  The subscription id.
     * @param  string   $delivery      The delivery id.
     *
     * @return JsonResponse
     */
    public function show( Request $request, string $subscription, string $delivery ): JsonResponse
    {
        $this->authorizeEcommerce( 'viewAny', WebhookSubscription::class );

        $model = WebhookSubscription::query()->find( (int) $subscription ) ?? abort( 404 );
        $row   = self::delivery( $model, $delivery ) ?? abort( 404 );

        return new JsonResponse( WebhooksPresenter::delivery( $row, $model, $request->user() ) );
    }

    /**
     * Replays a delivery as a new ledger row, once per token.
     *
     * @since 1.0.0
     *
     * @param  Request  $request       The request, with `token`.
     * @param  string   $subscription  The subscription id.
     * @param  string   $delivery      The delivery id.
     *
     * @return RedirectResponse
     */
    public function replay( Request $request, string $subscription, string $delivery ): RedirectResponse
    {
        $model = WebhookSubscription::query()->find( (int) $subscription );

        $this->authorizeEcommerceAbility( 'webhookSubscription.update', $model );

        abort_if( null === $model, 404 );

        $row = self::delivery( $model, $delivery ) ?? abort( 404 );

        if ( ! $model->is_active ) {
            Toasts::warning( __( 'This subscription is disabled.' ), __( 'Re-enable it before replaying its deliveries.' ) );

            return back( 303 );
        }

        $replayed = ActionGuard::run(
            (string) $request->input( 'token' ),
            WebhooksPresenter::TOKEN_CONTEXT,
            'replay',
            static fn (): ?WebhookDelivery => app( WebhookSubscriptionService::class )->replay( $row ),
            $row,
        );

        if ( $replayed instanceof WebhookDelivery ) {
            Toasts::success( __( 'Delivery queued again.' ), __( 'The new attempt appears at the top of the log.' ) );
        }

        return back( 303 );
    }

    /**
     * The subscription's deliveries table; 404 when it is gone.
     *
     * @since 1.0.0
     *
     * @param  Request  $request  The request.
     *
     * @return ResourceTable
     */
    protected function resourceTable( Request $request ): ResourceTable
    {
        $model = WebhookSubscription::query()->find( (int) $request->route( 'subscription' ) );

        if ( null === $model ) {
            ( new WebhookDeliveriesTable( 0 ) )->authorize();

            abort( 404 );
        }

        return new WebhookDeliveriesTable( (int) $model->id );
    }

    /**
     * One of the subscription's deliveries, or null.
     *
     * @since 1.0.0
     *
     * @param  WebhookSubscription  $subscription  The subscription.
     * @param  string               $delivery      The delivery id.
     *
     * @return WebhookDelivery|null
     */
    private static function delivery( WebhookSubscription $subscription, string $delivery ): ?WebhookDelivery
    {
        return WebhookDelivery::query()->where( 'subscription_id', $subscription->id )->find( (int) $delivery );
    }
}
