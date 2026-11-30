<?php

/**
 * Product import presenter.
 *
 * @package    ArtisanPack_UI
 * @subpackage EcommerceAdminInertia
 *
 * @since      1.0.0
 */

declare( strict_types=1 );

namespace ArtisanPackUI\EcommerceAdminInertia\Inertia\Presenters\Products;

use ArtisanPackUI\EcommerceAdminInertia\Support\ActionGuard;
use ArtisanPackUI\EcommerceAdminInertia\Support\AdminRoutes;
use ArtisanPackUI\EcommerceAdminInertia\Support\Authorization;
use ArtisanPackUI\EcommerceAdminInertia\Support\Csv;
use ArtisanPackUI\EcommerceAdminInertia\Support\ProductCsv;
use ArtisanPackUI\EcommerceAdminInertia\Support\ProductImports;
use Illuminate\Contracts\Auth\Authenticatable;

/**
 * The product import screen's props (`EcommerceAdmin/Products/Import`),
 * ported from ecommerce-admin-livewire's `Products\Import`.
 *
 * `step` is `upload` until a file is stored, then the import's status:
 * `mapping` → `checked` → `queued` → `running` → `completed` or `failed`.
 * While the import is `queued` or `running` the client polls
 * `urls.progress` (every five seconds, as Livewire's `wire:poll.5s` did) and
 * reloads the page once the status changes.
 *
 * @package    ArtisanPack_UI
 * @subpackage EcommerceAdminInertia
 *
 * @since      1.0.0
 */
final class ProductImportPresenter
{
    /**
     * The action-guard context of the apply action.
     *
     * @since 1.0.0
     *
     * @var string
     */
    public const TOKEN_CONTEXT = 'products.import';

    /**
     * Most non-error rows the check step lists.
     *
     * @since 1.0.0
     *
     * @var int
     */
    public const REPORT_PREVIEW = 100;

    /**
     * Mapping one of these columns lets rows be matched.
     *
     * @since 1.0.0
     *
     * @var array<int, string>
     */
    public const KEY_COLUMNS = [ 'sku', 'slug', 'name', 'variant_sku' ];

    /**
     * Largest upload, in kilobytes.
     *
     * @since 1.0.0
     *
     * @var int
     */
    public const MAX_UPLOAD_KB = 10240;

    /**
     * The sample row's cells are cut to this many characters.
     *
     * @since 1.0.0
     *
     * @var int
     */
    public const SAMPLE_LENGTH = 80;

    /**
     * The page props.
     *
     * @since 1.0.0
     *
     * @param  array<string, mixed>|null  $state  The import, or null for the upload step.
     * @param  Authenticatable|null       $user   The current user.
     *
     * @return array<string, mixed>
     */
    public static function present( ?array $state, ?Authenticatable $user ): array
    {
        $report   = (array) ( $state['report'] ?? [] );
        $rows     = (array) ( $report['rows'] ?? [] );
        $progress = self::progress( $state );

        return [
            'step'          => null === $state ? 'upload' : (string) $state['status'],
            'import'        => null === $state ? null : [
                'id'        => (string) $state['id'],
                'fileName'  => (string) ( $state['file_name'] ?? '' ),
                'status'    => (string) $state['status'],
                'headers'   => array_values( array_map( 'strval', (array) $state['headers'] ) ),
                'total'     => (int) $state['total'],
                'processed' => (int) $state['processed'],
                'counts'    => (array) ( $state['counts'] ?? [] ),
                'message'   => $state['message'] ?? null,
                'errors'    => count( (array) ( $state['errors'] ?? [] ) ) + (int) ( $state['errors_truncated'] ?? 0 ),
                'canResume' => 'failed' === $state['status'] && (int) $state['processed'] < (int) $state['total'] && ProductImports::hasSource( $state ),
            ],
            'mapping'       => null === $state ? [] : self::positional( $state ),
            'columnOptions' => array_map( static fn ( string $key, string $label ): array => [ 'value' => $key, 'label' => $label ], array_keys( ProductCsv::columns() ), ProductCsv::columns() ),
            'keyColumns'    => self::KEY_COLUMNS,
            'sample'        => array_values( array_map( 'strval', (array) ( $state['sample'] ?? [] ) ) ),
            'reportCounts'  => (object) ( $report['counts'] ?? [] ),
            'reportErrors'  => array_values( array_filter( $rows, static fn ( array $row ): bool => 'error' === $row['action'] ) ),
            'reportPreview' => array_slice( array_values( array_filter( $rows, static fn ( array $row ): bool => 'error' !== $row['action'] ) ), 0, self::REPORT_PREVIEW ),
            'applyToken'    => null !== $state && 'checked' === $state['status'] ? ActionGuard::issue( self::TOKEN_CONTEXT, 'apply', (string) $state['id'] ) : null,
            'resumeToken'   => null !== $state && 'failed' === $state['status'] && (int) $state['processed'] < (int) $state['total'] && ProductImports::hasSource( $state ) ? ActionGuard::issue( self::TOKEN_CONTEXT, 'resume', (string) $state['id'] ) : null,
            'progress'      => $progress,
            'announcement'  => self::announcement( $state, $progress ),
            'stockSkipped'  => (int) ( $state['warnings']['stock'] ?? 0 ),
            'stockWarning'  => null !== $state && 'checked' === $state['status'] && self::mapsStock( (array) $state['mapping'] ) && ! Authorization::allows( $user, 'inventory.adjust' ),
            'maxRows'       => self::maxRows(),
            'maxUploadMb'   => (int) ( self::MAX_UPLOAD_KB / 1024 ),
            'accept'        => implode( ',', array_map( static fn ( string $extension ): string => '.' . $extension, Csv::MIMES ) ),
            'urls'          => self::urls( $state ),
        ];
    }

    /**
     * The polled progress of a running import (the `progress` JSON route).
     *
     * @since 1.0.0
     *
     * @param  array<string, mixed>  $state  The import.
     *
     * @return array{status: string, processed: int, total: int, progress: int, announcement: string, active: bool}
     */
    public static function poll( array $state ): array
    {
        $progress = self::progress( $state );

        return [
            'status'       => (string) $state['status'],
            'processed'    => (int) $state['processed'],
            'total'        => (int) $state['total'],
            'progress'     => $progress,
            'announcement' => self::announcement( $state, $progress ),
            'active'       => in_array( $state['status'], ProductImports::ACTIVE, true ),
        ];
    }

    /**
     * The mapping as a list, one column per header in file order.
     *
     * @since 1.0.0
     *
     * @param  array<string, mixed>  $state  The import.
     *
     * @return array<int, string>
     */
    public static function positional( array $state ): array
    {
        return array_map(
            static fn ( mixed $header ): string => (string) ( $state['mapping'][ (string) $header ] ?? '' ),
            array_values( (array) $state['headers'] ),
        );
    }

    /**
     * The file's first row for the matching table, each cell cut short.
     *
     * @since 1.0.0
     *
     * @param  array<int, string>     $headers  The headers.
     * @param  array<string, mixed>   $row      The first row.
     *
     * @return array<int, string>
     */
    public static function sampleRow( array $headers, array $row ): array
    {
        return array_map(
            static function ( string $header ) use ( $row ): string {
                // The state is saved as JSON, which a stray non-UTF-8 byte (a Windows-1252 "é") would fail and wipe.
                $value = mb_scrub( Csv::uncell( (string) ( $row[ $header ] ?? '' ) ), 'UTF-8' );

                return mb_strlen( $value ) > self::SAMPLE_LENGTH ? mb_substr( $value, 0, self::SAMPLE_LENGTH - 1 ) . '…' : $value;
            },
            array_values( $headers ),
        );
    }

    /**
     * Most rows a file may have.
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
     * The percent of rows applied.
     *
     * @since 1.0.0
     *
     * @param  array<string, mixed>|null  $state  The import.
     *
     * @return int
     */
    private static function progress( ?array $state ): int
    {
        return null === $state || 0 === (int) $state['total'] ? 0 : (int) floor( 100 * (int) $state['processed'] / (int) $state['total'] );
    }

    /**
     * What the live region says; progress only at quarter marks.
     *
     * @since 1.0.0
     *
     * @param  array<string, mixed>|null  $state     The import.
     * @param  int                        $progress  The percent done.
     *
     * @return string
     */
    private static function announcement( ?array $state, int $progress ): string
    {
        return match ( $state['status'] ?? null ) {
            'queued'    => __( 'Waiting for the queue to start the import.' ),
            'running'   => __( 'Importing: :percent percent done.', [ 'percent' => intdiv( $progress, 25 ) * 25 ] ),
            'completed' => __( 'The import is complete.' ),
            'failed'    => __( 'The import stopped.' ),
            default     => '',
        };
    }

    /**
     * Whether the mapping writes stock columns.
     *
     * @since 1.0.0
     *
     * @param  array<string, string>  $mapping  Header => column.
     *
     * @return bool
     */
    private static function mapsStock( array $mapping ): bool
    {
        return [] !== array_intersect( array_values( $mapping ), ProductCsv::STOCK_COLUMNS );
    }

    /**
     * The screen's routes.
     *
     * @since 1.0.0
     *
     * @param  array<string, mixed>|null  $state  The import.
     *
     * @return array<string, string|null>
     */
    private static function urls( ?array $state ): array
    {
        $url = static fn ( string $name, array $parameters = [] ): ?string => AdminRoutes::has( $name ) ? AdminRoutes::url( $name, $parameters ) : null;
        $id  = null === $state ? null : [ 'import' => (string) $state['id'] ];

        return [
            'index'    => $url( 'products.index' ),
            'show'     => null === $id ? $url( 'products.import' ) : ( AdminRoutes::has( 'products.import' ) ? AdminRoutes::url( 'products.import', $id ) : null ),
            'upload'   => $url( 'products.import.upload' ),
            'sample'   => $url( 'products.import.sample' ),
            'check'    => null === $id ? null : $url( 'products.import.check', $id ),
            'mapping'  => null === $id ? null : $url( 'products.import.edit-mapping', $id ),
            'apply'    => null === $id ? null : $url( 'products.import.apply', $id ),
            'resume'   => null === $id ? null : $url( 'products.import.resume', $id ),
            'discard'  => null === $id ? null : $url( 'products.import.discard', $id ),
            'errors'   => null === $id ? null : $url( 'products.import.errors', $id ),
            'progress' => null === $id ? null : $url( 'products.import.progress', $id ),
        ];
    }
}
