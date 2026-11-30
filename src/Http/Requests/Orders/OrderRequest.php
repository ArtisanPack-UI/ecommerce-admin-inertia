<?php

/**
 * Base request for an order write.
 *
 * @package    ArtisanPack_UI
 * @subpackage EcommerceAdminInertia
 *
 * @since      1.0.0
 */

declare( strict_types=1 );

namespace ArtisanPackUI\EcommerceAdminInertia\Http\Requests\Orders;

use ArtisanPackUI\Ecommerce\Models\Order;
use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Support\Facades\Gate;

/**
 * A write on one order (`{order}` in the route).
 *
 * Authorizes before validating, as the Livewire panels did: the user must
 * be able to view the order and hold the request's {@see self::ability()}.
 * Anyone else gets a 403, whatever they sent.
 *
 * @package    ArtisanPack_UI
 * @subpackage EcommerceAdminInertia
 *
 * @since      1.0.0
 */
abstract class OrderRequest extends FormRequest
{
    /**
     * The order, once loaded.
     *
     * @since 1.0.0
     *
     * @var Order|null
     */
    private ?Order $loadedOrder = null;

    /**
     * The order the request writes to.
     *
     * @since 1.0.0
     *
     * @return Order
     */
    public function order(): Order
    {
        return $this->loadedOrder ??= Order::query()->findOrFail( (int) $this->route( 'order' ) );
    }

    /**
     * Whether the user may view the order and do the request's ability.
     *
     * @since 1.0.0
     *
     * @return bool
     */
    public function authorize(): bool
    {
        $gate    = Gate::forUser( $this->user() );
        $ability = $this->ability();

        return $gate->allows( 'view', $this->order() ) && ( null === $ability || $gate->allows( $ability, $this->order() ) );
    }

    /**
     * The validation rules. Subclasses add theirs.
     *
     * @since 1.0.0
     *
     * @return array<string, mixed>
     */
    public function rules(): array
    {
        return [];
    }

    /**
     * The order policy ability the request needs, besides `view`.
     *
     * @since 1.0.0
     *
     * @return string|null
     */
    abstract protected function ability(): ?string;

    /**
     * Answers 403 with the admin's message.
     *
     * @since 1.0.0
     *
     * @throws AuthorizationException Always.
     *
     * @return void
     */
    protected function failedAuthorization(): void
    {
        throw new AuthorizationException( __( 'You are not allowed to do that.' ) );
    }
}
