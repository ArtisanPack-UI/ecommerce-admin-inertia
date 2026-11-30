<?php

/**
 * Bulk stock adjustment from a CSV.
 *
 * @package    ArtisanPack_UI
 * @subpackage EcommerceAdminInertia
 *
 * @since      1.0.0
 */

declare( strict_types=1 );

namespace ArtisanPackUI\EcommerceAdminInertia\Inventory;

use ArtisanPackUI\Ecommerce\Exceptions\ProductWriteException;
use ArtisanPackUI\Ecommerce\Models\Product;
use ArtisanPackUI\Ecommerce\Services\ProductService;
use ArtisanPackUI\EcommerceAdminInertia\Support\Authorization;
use ArtisanPackUI\EcommerceAdminInertia\Support\Csv;
use ArtisanPackUI\EcommerceAdminInertia\Support\StockLevels;
use Illuminate\Contracts\Auth\Authenticatable;
use Illuminate\Http\UploadedFile;
use Illuminate\Validation\ValidationException;
use Throwable;

/**
 * The inventory screen's "Bulk adjust from CSV": checks a file of `sku` and
 * `quantity` columns (optional `mode` and `reason` columns override the
 * form's per row) without writing anything, then applies its valid rows.
 *
 * The check is read only: it never creates stock rows. A SKU listed again
 * starts from the count earlier rows leave, as the apply writes the rows in
 * order. Each row is written in its own transaction, so one bad row fails
 * alone.
 *
 * @package    ArtisanPack_UI
 * @subpackage EcommerceAdminInertia
 *
 * @since      1.0.0
 */
final class BulkStockAdjustment
{
    /**
     * The largest file accepted, in kilobytes.
     *
     * @since 1.0.0
     *
     * @var int
     */
    public const MAX_UPLOAD_KB = 2048;

    /**
     * The largest change (or count) a row may make.
     *
     * @since 1.0.0
     *
     * @var int
     */
    public const MAX_ADJUST = 1000000;

    /**
     * The context the apply token is scoped to.
     *
     * @since 1.0.0
     *
     * @var string
     */
    public const TOKEN_CONTEXT = 'inventory';

    /**
     * Sets up a plan for a file.
     *
     * @since 1.0.0
     *
     * @param  UploadedFile          $file    The CSV.
     * @param  string                $mode    The default mode (`delta` or `set`).
     * @param  string                $reason  The default reason.
     * @param  Authenticatable|null  $user    The user adjusting.
     */
    public function __construct(
        private readonly UploadedFile $file,
        private readonly string $mode,
        private readonly string $reason,
        private readonly ?Authenticatable $user,
    ) {
    }

    /**
     * The most rows a file may hold (`imports.max_rows`).
     *
     * @since 1.0.0
     *
     * @return int
     */
    public static function maxRows(): int
    {
        return max( 1, (int) config( 'artisanpack.ecommerce-admin-inertia.imports.max_rows', 5000 ) );
    }

    /**
     * The subject the apply token is bound to: the file and the form's
     * choices, so a token only applies what was checked.
     *
     * @since 1.0.0
     *
     * @return string
     */
    public function tokenSubject(): string
    {
        return hash( 'sha256', (string) $this->file->get() . '|' . $this->mode . '|' . $this->reason );
    }

    /**
     * The check's report (typed as `InventoryBulkReport` in `-core`).
     *
     * @since 1.0.0
     *
     * @throws ValidationException When the file can't be read as a stock list.
     *
     * @return array<string, mixed>
     */
    public function report(): array
    {
        $rows  = array_map(
            static fn ( array $row ): array => [
                'line'   => $row['line'],
                'sku'    => $row['sku'],
                'label'  => $row['label'],
                'onHand' => $row['on_hand'],
                'change' => $row['change'],
                'result' => $row['result'],
                'error'  => $row['error'],
            ],
            $this->plan(),
        );
        $valid = count( array_filter( $rows, static fn ( array $row ): bool => null === $row['error'] ) );

        return [
            'rows'    => $rows,
            'valid'   => $valid,
            'skipped' => count( $rows ) - $valid,
        ];
    }

    /**
     * Applies the valid rows.
     *
     * @since 1.0.0
     *
     * @throws ValidationException When the file can't be read as a stock list.
     *
     * @return array{applied: int, failed: int}
     */
    public function apply(): array
    {
        $applied = 0;
        $failed  = 0;
        $service = app( ProductService::class );

        foreach ( $this->plan() as $row ) {
            if ( null !== $row['error'] || null === $row['stockable'] ) {
                ++$failed;

                continue;
            }

            try {
                StockLevels::adjust( $service->inventoryItemFor( $row['stockable'] ), $row['mode'], $row['quantity'], $row['reason'] );
                ++$applied;
            } catch ( Throwable $exception ) {
                if ( ! $exception instanceof ProductWriteException ) {
                    report( $exception );
                }

                ++$failed;
            }
        }

        return [ 'applied' => $applied, 'failed' => $failed ];
    }

    /**
     * Each row with its projected change, or the reason it is skipped.
     *
     * @since 1.0.0
     *
     * @throws ValidationException When the file can't be read as a stock list.
     *
     * @return array<int, array<string, mixed>>
     */
    private function plan(): array
    {
        $max = self::maxRows();
        $csv = Csv::withLocalUpload( $this->file, static fn ( string $path ): array => Csv::read( $path, $max + 1 ) );

        if ( ! in_array( 'sku', $csv['headers'], true ) || ! in_array( 'quantity', $csv['headers'], true ) ) {
            throw ValidationException::withMessages( [ 'file' => __( 'The file needs "sku" and "quantity" columns.' ) ] );
        }

        if ( $csv['total'] > $max ) {
            throw ValidationException::withMessages( [ 'file' => trans_choice( 'The file has more than :count row.|The file has more than :count rows.', $max, [ 'count' => $max ] ) ] );
        }

        if ( 0 === $csv['total'] ) {
            throw ValidationException::withMessages( [ 'file' => __( 'The file has no rows.' ) ] );
        }

        $plan      = [];
        $projected = [];
        $lookup    = StockLevels::preload( array_map( static fn ( array $row ): string => (string) $row['sku'], $csv['rows'] ) );

        foreach ( $csv['rows'] as $row ) {
            $sku       = (string) $row['sku'];
            $mode      = '' === (string) ( $row['mode'] ?? '' ) ? $this->mode : strtolower( (string) $row['mode'] );
            $reason    = sanitizeText( '' === (string) ( $row['reason'] ?? '' ) ? $this->reason : (string) $row['reason'] );
            $stockable = StockLevels::preloadedStockable( $lookup, $sku );
            $item      = null === $stockable ? null : StockLevels::preloadedItem( $lookup, $stockable );
            $quantity  = (string) $row['quantity'];
            $refused   = ! Authorization::allows( $this->user, 'inventory.adjust', $item );
            $error     = match ( true ) {
                '' === trim( $sku )                                                                          => __( 'The SKU is missing.' ),
                null === $stockable                                                                          => __( 'No product or variant has this SKU.' ),
                StockLevels::stockableIsReadOnly( $stockable )                                               => __( 'This product\'s type is not installed, so its stock cannot be changed here.' ),
                $stockable instanceof Product && ! StockLevels::typeTracksStock( (string) $stockable->type ) => __( 'This product type has no stock of its own.' ),
                $refused                                                                                     => __( 'You may not adjust this item\'s stock.' ),
                ! in_array( $mode, StockLevels::MODES, true )                                                => __( 'The mode must be "delta" or "set".' ),
                1 !== preg_match( '/^-?\d{1,7}$/', $quantity )                                               => __( 'The quantity must be a whole number.' ),
                abs( (int) $quantity ) > self::MAX_ADJUST                                                    => __( 'The quantity must be from :min to :max.', [ 'min' => -self::MAX_ADJUST, 'max' => self::MAX_ADJUST ] ),
                'set' === $mode && (int) $quantity < 0                                                       => __( 'The count cannot be negative.' ),
                default                                                                                      => null,
            };

            $key    = null === $stockable ? null : $stockable->getMorphClass() . ':' . $stockable->getKey();
            $onHand = null === $key ? null : ( $projected[ $key ] ?? (int) ( $item->quantity_on_hand ?? 0 ) );
            $change = null === $error && null !== $onHand ? ( 'set' === $mode ? (int) $quantity - $onHand : (int) $quantity ) : null;

            if ( null !== $key && null !== $change ) {
                $projected[ $key ] = $onHand + $change;
            }

            $plan[] = [
                'line'      => (int) $row['__line'],
                'sku'       => $sku,
                'label'     => null === $stockable ? '' : StockLevels::stockableLabel( $stockable ),
                // A row the user may not adjust doesn't reveal its stock.
                'on_hand'   => $refused ? null : $onHand,
                'change'    => $change,
                'result'    => null === $change ? null : $onHand + $change,
                'error'     => $error,
                'stockable' => $stockable,
                'mode'      => $mode,
                'quantity'  => (int) $quantity,
                'reason'    => $reason,
            ];
        }

        return $plan;
    }
}
