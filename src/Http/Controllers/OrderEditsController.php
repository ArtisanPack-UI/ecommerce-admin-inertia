<?php

/**
 * Order edit panel controller.
 *
 * @package    ArtisanPack_UI
 * @subpackage EcommerceAdminInertia
 *
 * @since      1.0.0
 */

declare( strict_types=1 );

namespace ArtisanPackUI\EcommerceAdminInertia\Http\Controllers;

use ArtisanPackUI\Ecommerce\Exceptions\OrderNotEditableException;
use ArtisanPackUI\Ecommerce\Models\Order;
use ArtisanPackUI\Ecommerce\Models\OrderEdit;
use ArtisanPackUI\Ecommerce\Models\Product;
use ArtisanPackUI\Ecommerce\Models\ProductVariant;
use ArtisanPackUI\Ecommerce\Services\OrderEditService;
use ArtisanPackUI\Ecommerce\Support\MoneyFormatter;
use ArtisanPackUI\Ecommerce\ValueObjects\OrderEditResult;
use ArtisanPackUI\EcommerceAdminInertia\Http\Controllers\Concerns\AuthorizesEcommerce;
use ArtisanPackUI\EcommerceAdminInertia\Http\Requests\Orders\OrderEditRequest;
use ArtisanPackUI\EcommerceAdminInertia\Inertia\Presenters\Orders\StatusPanelPresenter;
use ArtisanPackUI\EcommerceAdminInertia\Orders\OrderEdits;
use ArtisanPackUI\EcommerceAdminInertia\Support\ActionGuard;
use ArtisanPackUI\EcommerceAdminInertia\Support\NavBadges;
use ArtisanPackUI\EcommerceAdminInertia\Support\OrderItems;
use ArtisanPackUI\EcommerceAdminInertia\Support\Toasts;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\RedirectResponse;
use Illuminate\Routing\Controller;
use Illuminate\Support\Facades\Validator;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;
use InvalidArgumentException;
use RuntimeException;

/**
 * The edit panel's routes (ecommerce-admin-livewire's `Orders\EditPanel`).
 *
 * - `product` (GET, JSON): a product's variants, and with `add=1` the priced
 *   line to add, validated as Livewire's `addItem()`.
 * - `preview` (POST, JSON, not rate limited): the draft's changes and new
 *   totals, with a `hash` that ties an apply to this preview.
 * - `store` (POST): applies the previewed draft with a reason, once per token.
 * - `rollback` (POST): rolls back the latest edit, once per token.
 *
 * Every route needs `update` on the order (and `order.edit-fulfilled` once
 * fulfillment has started), and refuses an order that can no longer be edited.
 *
 * @package    ArtisanPack_UI
 * @subpackage EcommerceAdminInertia
 *
 * @since      1.0.0
 */
class OrderEditsController extends Controller
{
    use AuthorizesEcommerce;

    /**
     * A product's variants, and the line adding it would make.
     *
     * @since 1.0.0
     *
     * @param  OrderEditRequest  $request  The request: `product_id`, `variant_id`, `quantity`, `add`.
     *
     * @throws ValidationException For an invalid product, variant or quantity.
     *
     * @return JsonResponse `{ variants, line }`.
     */
    public function product( OrderEditRequest $request ): JsonResponse
    {
        $order = $this->editableOrder( $request );
        $add   = $request->boolean( 'add' );

        if ( $add && OrderEdits::fulfillmentStarted( $order ) ) {
            throw ValidationException::withMessages( [ 'product_id' => __( 'Items cannot change once fulfillment has started.' ) ] );
        }

        $data = Validator::make(
            $request->only( [ 'product_id', 'variant_id', 'quantity' ] ),
            [
                'product_id' => [ 'required', 'integer', Rule::exists( Product::class, 'id' )->where( 'status', 'active' ) ],
                'variant_id' => [ 'nullable', 'integer', Rule::exists( ProductVariant::class, 'id' )->where( 'product_id', (int) $request->input( 'product_id' ) ) ],
                'quantity'   => $add ? [ 'required', 'integer', 'min:1', 'max:9999' ] : [ 'nullable' ],
            ],
            [],
            [ 'product_id' => __( 'product' ), 'variant_id' => __( 'variant' ), 'quantity' => __( 'quantity' ) ],
        )->validate();

        $product = Product::query()->findOrFail( (int) $data['product_id'] );

        $this->authorizeEcommerce( 'view', $product );

        $variants = OrderEdits::productVariantOptions( (int) $product->id );

        if ( ! $add ) {
            return new JsonResponse( [ 'variants' => $variants, 'line' => null ] );
        }

        $variant = isset( $data['variant_id'] ) ? ProductVariant::query()->find( (int) $data['variant_id'] ) : null;

        if ( null === $variant && $product->variants()->exists() ) {
            throw ValidationException::withMessages( [ 'variant_id' => __( 'Choose which variant to add.' ) ] );
        }

        $line = OrderEdits::newLine( $order, $product, $variant, (int) $data['quantity'] );

        if ( null === $line ) {
            throw ValidationException::withMessages( [ 'product_id' => __( ':product has no price in :currency.', [ 'product' => $product->name, 'currency' => $order->currency ] ) ] );
        }

        return new JsonResponse( [
            'variants' => $variants,
            'line'     => [
                'product_id' => (int) $product->id,
                'variant_id' => $line['variant_id'],
                'quantity'   => (int) $data['quantity'],
                ...OrderEdits::presentNewLine( $order, $line ),
            ],
        ] );
    }

    /**
     * Previews a draft: its changes, the new total and any payment action.
     *
     * @since 1.0.0
     *
     * @param  OrderEditRequest  $request  The request: the draft.
     *
     * @throws ValidationException When the draft is invalid or the engine refuses it.
     *
     * @return JsonResponse `{ preview: { lines, before, after, totalLabel, paymentNote, refundNote, hash }, newLines }`.
     */
    public function preview( OrderEditRequest $request ): JsonResponse
    {
        $order = $this->editableOrder( $request );
        $draft = $request->draft();
        $edit  = OrderEdits::validatedEdit( $order, $draft );

        try {
            $result = app( OrderEditService::class )->preview( $order, $edit );
        } catch ( OrderNotEditableException | InvalidArgumentException $exception ) {
            throw ValidationException::withMessages( [ 'edit' => $exception->getMessage() ] );
        }

        $currency = (string) $order->currency;
        $money    = static fn ( int $amount ): string => MoneyFormatter::format( $amount, $currency );
        $before   = (int) ( $result['diff']['totals']['before']['total_amount'] ?? 0 );
        $after    = (int) ( $result['diff']['totals']['after']['total_amount'] ?? 0 );
        $payment  = null === $result['paymentActionRequired'] ? null : (int) $result['paymentActionRequired']['delta_amount'];
        $refund   = null === $result['refundDelta'] ? null : (int) $result['refundDelta']['delta_amount'];

        return new JsonResponse( [
            'preview'  => [
                'lines'       => OrderEdits::describeDiff( $result['diff'], OrderItems::names( $order->load( 'items' ) ), $currency ),
                'before'      => $money( $before ),
                'after'       => $money( $after ),
                'totalLabel'  => __( 'Total: :before → :after', [ 'before' => $money( $before ), 'after' => $money( $after ) ] ),
                'paymentNote' => null === $payment ? null : __( 'Payment action required: the total rises by :amount, which the customer has not paid.', [ 'amount' => $money( $payment ) ] ),
                'refundNote'  => null === $payment && null !== $refund ? __( 'The total falls by :amount. Refund it from Refunds once the edit is saved.', [ 'amount' => $money( $refund ) ] ) : null,
                'hash'        => OrderEdits::editHash( $order, $edit ),
            ],
            'newLines' => array_map(
                static fn ( mixed $chosen ): array => OrderEdits::presentNewLine( $order, OrderEdits::resolveNewItem( $order, is_array( $chosen ) ? $chosen : [] ) ),
                array_values( (array) ( $draft['new_items'] ?? [] ) ),
            ),
        ] );
    }

    /**
     * Applies a previewed draft, once per action token.
     *
     * @since 1.0.0
     *
     * @param  OrderEditRequest  $request  The request: the draft, `reason`, `preview_hash` and `token`.
     *
     * @throws ValidationException When the draft is invalid, wasn't previewed as sent, or the engine refuses it.
     *
     * @return RedirectResponse
     */
    public function store( OrderEditRequest $request ): RedirectResponse
    {
        $order = $this->editableOrder( $request );

        $data = Validator::make(
            $request->only( [ 'reason', 'token' ] ),
            [ 'reason' => [ 'required', 'string', 'max:255' ], 'token' => [ 'required', 'string' ] ],
            [],
            [ 'reason' => __( 'reason' ) ],
        )->validate();

        $edit = OrderEdits::validatedEdit( $order, $request->draft() );
        $hash = $request->input( 'preview_hash' );

        if ( ! is_string( $hash ) || ! hash_equals( OrderEdits::editHash( $order, $edit ), $hash ) ) {
            throw ValidationException::withMessages( [ 'edit' => __( 'The changes were edited after the preview. Preview them again.' ) ] );
        }

        $reason = trim( (string) $data['reason'] );

        try {
            $result = ActionGuard::run(
                (string) $data['token'],
                StatusPanelPresenter::TOKEN_CONTEXT,
                'edit',
                fn (): OrderEditResult => app( OrderEditService::class )->apply( $order, $edit, $this->actorId(), $reason ),
                $order,
            );
        } catch ( OrderNotEditableException | InvalidArgumentException $exception ) {
            throw ValidationException::withMessages( [ 'edit' => $exception->getMessage() ] );
        }

        if ( ! $result instanceof OrderEditResult ) {
            return back( 303 );
        }

        NavBadges::flush();

        if ( null !== $result->paymentActionRequired ) {
            Toasts::warning(
                __( 'Order updated. Payment action required.' ),
                __( 'The total rose by :amount; collect it from the customer.', [ 'amount' => MoneyFormatter::format( (int) $result->paymentActionRequired['delta_amount'], (string) $result->paymentActionRequired['currency'] ) ] ),
            );

            return back( 303 );
        }

        Toasts::success(
            __( 'Order updated.' ),
            null === $result->refundDelta ? null : __( 'The total fell by :amount; refund it from Refunds if it was paid.', [ 'amount' => MoneyFormatter::format( (int) $result->refundDelta['delta_amount'], (string) $result->refundDelta['currency'] ) ] ),
        );

        return back( 303 );
    }

    /**
     * Rolls back the order's latest edit, once per action token.
     *
     * @since 1.0.0
     *
     * @param  OrderEditRequest  $request  The request: `token`.
     * @param  string            $order    The order id.
     * @param  string            $edit     The edit id.
     *
     * @return RedirectResponse
     */
    public function rollback( OrderEditRequest $request, string $order, string $edit ): RedirectResponse
    {
        $model  = $this->editableOrder( $request );
        $latest = OrderEdit::query()->where( 'order_id', $model->id )->orderByDesc( 'id' )->first();

        if ( null === $latest || (int) $latest->id !== (int) $edit ) {
            Toasts::error( __( 'Only the latest edit can be rolled back.' ) );

            return back( 303 );
        }

        try {
            $result = ActionGuard::run(
                (string) $request->input( 'token' ),
                StatusPanelPresenter::TOKEN_CONTEXT,
                'rollback',
                fn (): OrderEditResult => app( OrderEditService::class )->rollback( $latest, $this->actorId() ),
                $latest,
            );
        } catch ( OrderNotEditableException | InvalidArgumentException | RuntimeException $exception ) {
            Toasts::error( __( 'The edit could not be rolled back.' ), $exception->getMessage() );

            return back( 303 );
        }

        if ( ! $result instanceof OrderEditResult ) {
            return back( 303 );
        }

        NavBadges::flush();
        Toasts::success( __( 'Edit #:id rolled back.', [ 'id' => (int) $edit ] ) );

        return back( 303 );
    }

    /**
     * The order, refusing one that can no longer be edited.
     *
     * @since 1.0.0
     *
     * @param  OrderEditRequest  $request  The request.
     *
     * @throws ValidationException When the order is blocked from editing.
     *
     * @return Order
     */
    private function editableOrder( OrderEditRequest $request ): Order
    {
        $order   = $request->order();
        $blocked = OrderEdits::blockedReason( $order );

        if ( null !== $blocked ) {
            throw ValidationException::withMessages( [ 'edit' => $blocked ] );
        }

        return $order;
    }
}
