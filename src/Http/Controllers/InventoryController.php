<?php

/**
 * Inventory list controller.
 *
 * @package    ArtisanPack_UI
 * @subpackage EcommerceAdminInertia
 *
 * @since      1.0.0
 */

declare( strict_types=1 );

namespace ArtisanPackUI\EcommerceAdminInertia\Http\Controllers;

use ArtisanPackUI\Ecommerce\Exceptions\ProductWriteException;
use ArtisanPackUI\Ecommerce\Models\InventoryItem;
use ArtisanPackUI\EcommerceAdminInertia\Http\Controllers\Concerns\AuthorizesEcommerce;
use ArtisanPackUI\EcommerceAdminInertia\Http\Controllers\Concerns\HandlesResourceTable;
use ArtisanPackUI\EcommerceAdminInertia\Http\Requests\Catalog\AdjustStockRequest;
use ArtisanPackUI\EcommerceAdminInertia\Http\Requests\Catalog\ApplyBulkAdjustStockRequest;
use ArtisanPackUI\EcommerceAdminInertia\Http\Requests\Catalog\BulkAdjustStockRequest;
use ArtisanPackUI\EcommerceAdminInertia\Http\Requests\Catalog\UpdateStockBackorderRequest;
use ArtisanPackUI\EcommerceAdminInertia\Http\Requests\Catalog\UpdateStockThresholdRequest;
use ArtisanPackUI\EcommerceAdminInertia\Inertia\Pages;
use ArtisanPackUI\EcommerceAdminInertia\Inventory\BulkStockAdjustment;
use ArtisanPackUI\EcommerceAdminInertia\Support\ActionGuard;
use ArtisanPackUI\EcommerceAdminInertia\Support\AdminRoutes;
use ArtisanPackUI\EcommerceAdminInertia\Support\Authorization;
use ArtisanPackUI\EcommerceAdminInertia\Support\NavBadges;
use ArtisanPackUI\EcommerceAdminInertia\Support\StockLevels;
use ArtisanPackUI\EcommerceAdminInertia\Support\Toasts;
use ArtisanPackUI\EcommerceAdminInertia\Tables\Catalog\InventoryTable;
use ArtisanPackUI\EcommerceAdminInertia\Tables\ResourceTable;
use ArtisanPackUI\EcommerceAdminInertia\Tables\TableState;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Routing\Controller;
use Illuminate\Validation\ValidationException;
use Inertia\Inertia;
use Inertia\Response;

/**
 * The inventory list (`EcommerceAdmin/Inventory/Index`, spec §7.4).
 *
 * Thresholds and backorders change in the row; every count change goes
 * through the Adjust dialog (`GET inventory/{item}/adjust` for its levels
 * and token) so a reason is recorded, one row at a time or in bulk from a
 * CSV. The bulk check (`inventory.bulk-adjust.check`, JSON) changes
 * nothing; the apply posts the same file and choices with the check's
 * token, which is bound to them.
 *
 * @package    ArtisanPack_UI
 * @subpackage EcommerceAdminInertia
 *
 * @since      1.0.0
 */
class InventoryController extends Controller
{
    use AuthorizesEcommerce;
    use HandlesResourceTable;

    /**
     * The inventory list.
     *
     * @since 1.0.0
     *
     * @param  Request  $request  The request.
     *
     * @return Response
     */
    public function index( Request $request ): Response
    {
        $this->authorizeEcommerceAbility( 'inventory.viewAny' );

        return Inertia::render( Pages::INVENTORY_INDEX, [
            'table'     => $this->resourceTable( $request )->props( TableState::fromRequest( $request ) ),
            'canAdjust' => Authorization::allows( $request->user(), 'inventory.adjust' ),
            'bulk'      => [
                'maxRows'     => BulkStockAdjustment::maxRows(),
                'maxUploadKb' => BulkStockAdjustment::MAX_UPLOAD_KB,
                'checkUrl'    => AdminRoutes::url( 'inventory.bulk-adjust.check' ),
                'applyUrl'    => AdminRoutes::url( 'inventory.bulk-adjust.apply' ),
            ],
        ] );
    }

    /**
     * A stock row's Adjust dialog: its levels and token (JSON).
     *
     * @since 1.0.0
     *
     * @param  string  $item  The stock row id.
     *
     * @return JsonResponse
     */
    public function adjustment( string $item ): JsonResponse
    {
        $model = $this->adjustable( $item );

        return new JsonResponse( [
            'id'        => (int) $model->id,
            'title'     => __( 'Adjust stock of :item', [ 'item' => StockLevels::label( $model ) ] ),
            'onHand'    => (int) $model->quantity_on_hand,
            'reserved'  => (int) $model->quantity_reserved,
            'available' => $model->availableQuantity(),
            'levels'    => __( 'On hand: :on_hand. Reserved: :reserved. Available: :available.', [
                'on_hand'   => (int) $model->quantity_on_hand,
                'reserved'  => (int) $model->quantity_reserved,
                'available' => $model->availableQuantity(),
            ] ),
            'token'     => ActionGuard::issue( BulkStockAdjustment::TOKEN_CONTEXT, 'adjust', $model ),
            'url'       => AdminRoutes::url( 'inventory.adjust', [ 'item' => $model->id ] ),
        ] );
    }

    /**
     * Adjusts a stock row, once per token.
     *
     * @since 1.0.0
     *
     * @param  AdjustStockRequest  $request  The request.
     * @param  string              $item     The stock row id.
     *
     * @return RedirectResponse
     */
    public function adjust( AdjustStockRequest $request, string $item ): RedirectResponse
    {
        $model = $this->adjustable( $item );
        $mode  = (string) $request->validated( 'mode' );

        try {
            $result = ActionGuard::run(
                (string) $request->validated( 'token' ),
                BulkStockAdjustment::TOKEN_CONTEXT,
                'adjust',
                static fn (): array => StockLevels::adjust( $model, $mode, (int) $request->validated( 'quantity' ), sanitizeText( (string) $request->validated( 'reason' ) ) ),
                $model,
            );
        } catch ( ProductWriteException $exception ) {
            throw ValidationException::withMessages( [ 'quantity' => (string) ( $exception->errors[0]['message'] ?? $exception->getMessage() ) ] );
        }

        if ( null !== $result ) {
            NavBadges::flush();
            Toasts::success( __( ':item now has :count on hand.', [
                'item'  => StockLevels::label( $model ),
                'count' => (int) $result['item']->quantity_on_hand,
            ] ) );
        }

        return back( 303 );
    }

    /**
     * Changes a stock row's low-stock threshold.
     *
     * @since 1.0.0
     *
     * @param  UpdateStockThresholdRequest  $request  The request.
     *
     * @return RedirectResponse
     */
    public function threshold( UpdateStockThresholdRequest $request ): RedirectResponse
    {
        $model = $request->item();

        if ( null === $model ) {
            return back( 303 );
        }

        $threshold = $request->validated( 'threshold' );

        try {
            StockLevels::updateSettings( $model, [ 'low_stock_threshold' => null === $threshold || '' === $threshold ? null : (int) $threshold ] );
        } catch ( ProductWriteException $exception ) {
            throw ValidationException::withMessages( [ 'threshold' => (string) ( $exception->errors[0]['message'] ?? $exception->getMessage() ) ] );
        }

        NavBadges::flush();

        return back( 303 );
    }

    /**
     * Allows or stops backorders of a stock row.
     *
     * @since 1.0.0
     *
     * @param  UpdateStockBackorderRequest  $request  The request.
     *
     * @return RedirectResponse
     */
    public function backorder( UpdateStockBackorderRequest $request ): RedirectResponse
    {
        $model = $request->item();

        if ( null === $model ) {
            return back( 303 );
        }

        try {
            StockLevels::updateSettings( $model, [ 'allow_backorder' => $request->boolean( 'allow_backorder' ) ] );
        } catch ( ProductWriteException $exception ) {
            Toasts::error( __( 'The setting was not changed.' ), (string) ( $exception->errors[0]['message'] ?? '' ) );
        }

        return back( 303 );
    }

    /**
     * Checks a bulk adjustment without writing anything: each row's change,
     * or why it will be skipped, and the apply token (JSON).
     *
     * @since 1.0.0
     *
     * @param  BulkAdjustStockRequest  $request  The request.
     *
     * @return JsonResponse
     */
    public function checkBulkAdjust( BulkAdjustStockRequest $request ): JsonResponse
    {
        $adjustment = $this->bulkAdjustment( $request );
        $report     = $adjustment->report();

        return new JsonResponse( $report + [
            'summary' => trans_choice( ':count row will change stock.|:count rows will change stock.', $report['valid'], [ 'count' => $report['valid'] ] ),
            'skips'   => $report['skipped'] > 0
                ? trans_choice( ':count row has an error and will be skipped.|:count rows have errors and will be skipped.', $report['skipped'], [ 'count' => $report['skipped'] ] )
                : null,
            'apply'   => $report['valid'] > 0
                ? trans_choice( 'Apply :count change|Apply :count changes', $report['valid'], [ 'count' => $report['valid'] ] )
                : null,
            'token'   => $report['valid'] > 0 ? ActionGuard::issue( BulkStockAdjustment::TOKEN_CONTEXT, 'bulk-adjust', $adjustment->tokenSubject() ) : null,
        ] );
    }

    /**
     * Applies a checked bulk adjustment, once per token.
     *
     * The token only guards against a double submit of what was checked;
     * each row is then written on its own, so one bad row fails alone.
     *
     * @since 1.0.0
     *
     * @param  ApplyBulkAdjustStockRequest  $request  The request.
     *
     * @return RedirectResponse
     */
    public function applyBulkAdjust( ApplyBulkAdjustStockRequest $request ): RedirectResponse
    {
        $adjustment = $this->bulkAdjustment( $request );
        $result     = ActionGuard::run(
            (string) $request->validated( 'token' ),
            BulkStockAdjustment::TOKEN_CONTEXT,
            'bulk-adjust',
            static fn (): array => $adjustment->apply(),
            $adjustment->tokenSubject(),
        );

        if ( null === $result ) {
            return back( 303 );
        }

        NavBadges::flush();
        Toasts::success(
            trans_choice( ':count stock row updated.|:count stock rows updated.', $result['applied'], [ 'count' => $result['applied'] ] ),
            $result['failed'] > 0 ? trans_choice( ':count row was skipped.|:count rows were skipped.', $result['failed'], [ 'count' => $result['failed'] ] ) : null,
        );

        return back( 303 );
    }

    /**
     * The inventory table.
     *
     * @since 1.0.0
     *
     * @param  Request  $request  The request.
     *
     * @return ResourceTable
     */
    protected function resourceTable( Request $request ): ResourceTable
    {
        return new InventoryTable();
    }

    /**
     * A stock row the user may adjust: 403 without `inventory.adjust` on it,
     * 404 when it is gone or read only.
     *
     * @since 1.0.0
     *
     * @param  string  $item  The stock row id.
     *
     * @return InventoryItem
     */
    private function adjustable( string $item ): InventoryItem
    {
        $model = InventoryItem::query()->with( 'stockable' )->find( (int) $item );

        $this->authorizeEcommerceAbility( 'inventory.viewAny' );
        $this->authorizeEcommerceAbility( 'inventory.adjust', $model );

        abort_if( null === $model || StockLevels::isReadOnly( $model ), 404 );

        return $model;
    }

    /**
     * The bulk adjustment a request describes.
     *
     * @since 1.0.0
     *
     * @param  BulkAdjustStockRequest  $request  The request.
     *
     * @return BulkStockAdjustment
     */
    private function bulkAdjustment( BulkAdjustStockRequest $request ): BulkStockAdjustment
    {
        return new BulkStockAdjustment(
            $request->file( 'file' ),
            (string) $request->validated( 'mode' ),
            (string) $request->validated( 'reason' ),
            $request->user(),
        );
    }
}
