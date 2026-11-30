<?php

/**
 * Tax rate CSV import.
 *
 * @package    ArtisanPack_UI
 * @subpackage EcommerceAdminInertia
 *
 * @since      1.0.0
 */

declare( strict_types=1 );

namespace ArtisanPackUI\EcommerceAdminInertia\Support;

use ArtisanPackUI\Ecommerce\Models\TaxClass;
use ArtisanPackUI\Ecommerce\Models\TaxRate;
use Illuminate\Contracts\Auth\Authenticatable;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;

/**
 * Plans and applies a tax rates CSV import (the import of
 * ecommerce-admin-livewire's `Tax\Index`).
 *
 * The dry run ({@see self::report()}) and the apply ({@see self::apply()})
 * both read the uploaded file and build the same plan: each row checked
 * ({@see TaxRateCsv::check()}), matched to the rate it would update, and
 * refused when it repeats an earlier row or would update a rate the user may
 * not change. The apply writes the valid rows in one transaction and skips
 * the rest. The client sends the file with both requests; the apply's action
 * token is bound to the file's hash, so only a checked file is applied.
 *
 * @package    ArtisanPack_UI
 * @subpackage EcommerceAdminInertia
 *
 * @since      1.0.0
 */
final class TaxRateImport
{
    /**
     * Largest CSV upload, in kilobytes.
     *
     * @since 1.0.0
     *
     * @var int
     */
    public const MAX_UPLOAD_KB = 2048;

    /**
     * Rows the dry-run report lists before summarising the rest.
     *
     * @since 1.0.0
     *
     * @var int
     */
    public const REPORT_ROWS = 100;

    /**
     * The form field the file is posted under.
     *
     * @since 1.0.0
     *
     * @var string
     */
    public const FIELD = 'rates_csv';

    /**
     * Most rows an import may have (`imports.max_rows`).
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
     * The subject an import's action token is bound to: the file's hash.
     *
     * @since 1.0.0
     *
     * @param  UploadedFile  $file  The upload.
     *
     * @return string
     */
    public static function subject( UploadedFile $file ): string
    {
        return 'csv:' . hash( 'sha256', (string) $file->get() );
    }

    /**
     * The rows of the uploaded CSV, each checked and matched to the rate it
     * would update.
     *
     * @since 1.0.0
     *
     * @param  UploadedFile          $file  The upload.
     * @param  Authenticatable|null  $user  The importing user.
     *
     * @throws ValidationException When the file lacks columns or rows, or has too many.
     *
     * @return array<int, array{line: int, action: string, summary: string, errors: array<int, string>, attributes: array<string, mixed>|null, rate: TaxRate|null}>
     */
    public static function plan( UploadedFile $file, ?Authenticatable $user ): array
    {
        $max = self::maxRows();
        $csv = Csv::withLocalUpload( $file, static fn ( string $path ): array => Csv::read( $path, $max + 1 ) );

        $missing = array_diff( TaxRateCsv::REQUIRED_COLUMNS, $csv['headers'] );

        if ( [] !== $missing ) {
            self::fail( __( 'The file needs these columns: :columns.', [ 'columns' => implode( ', ', $missing ) ] ) );
        }

        if ( 0 === $csv['total'] ) {
            self::fail( __( 'The file has no rows.' ) );
        }

        if ( $csv['total'] > $max ) {
            self::fail( trans_choice( 'The file has more than :count row.|The file has more than :count rows.', $max, [ 'count' => $max ] ) );
        }

        $gate      = Gate::forUser( $user );
        $classKeys = TaxClass::query()->pluck( 'key' )->map( static fn ( mixed $key ): string => (string) $key )->all();
        $existing  = TaxRateCsv::existing( array_map( static fn ( array $row ): string => strtoupper( trim( (string) ( $row['country_code'] ?? '' ) ) ), $csv['rows'] ) );
        $plan      = [];
        $seen      = [];

        foreach ( $csv['rows'] as $row ) {
            $checked = TaxRateCsv::check( $row, $classKeys );
            $errors  = $checked['errors'];
            $key     = null === $checked['attributes'] ? null : TaxRateCsv::matchKey( $checked['attributes'] );
            $rate    = null === $key ? null : ( $existing[ $key ] ?? null );

            if ( null !== $key ) {
                if ( isset( $seen[ $key ] ) ) {
                    $errors[] = __( 'Line :line already sets this rate.', [ 'line' => $seen[ $key ] ] );
                }

                $seen[ $key ] ??= (int) $row['__line'];

                if ( null !== $rate && ! $gate->allows( 'update', $rate ) ) {
                    $errors[] = __( 'This rate already exists and you are not allowed to change existing rates.' );
                }
            }

            $plan[] = [
                'line'       => (int) $row['__line'],
                'action'     => [] !== $errors ? 'invalid' : ( null === $rate ? 'create' : 'update' ),
                'summary'    => self::rowSummary( $row ),
                'errors'     => $errors,
                'attributes' => [] === $errors ? $checked['attributes'] : null,
                'rate'       => [] === $errors ? $rate : null,
            ];
        }

        return $plan;
    }

    /**
     * The dry-run report of a plan: the counts, the first
     * {@see self::REPORT_ROWS} rows with errors and the texts the import
     * dialog shows.
     *
     * @since 1.0.0
     *
     * @param  array<int, array<string, mixed>>  $plan  The plan.
     *
     * @return array<string, mixed>
     */
    public static function report( array $plan ): array
    {
        $count   = static fn ( string $action ): int => count( array_filter( $plan, static fn ( array $row ): bool => $action === $row['action'] ) );
        $create  = $count( 'create' );
        $update  = $count( 'update' );
        $invalid = $count( 'invalid' );
        $rows    = array_map(
            static fn ( array $row ): array => [ 'line' => $row['line'], 'summary' => $row['summary'], 'errors' => $row['errors'] ],
            array_slice( array_values( array_filter( $plan, static fn ( array $row ): bool => 'invalid' === $row['action'] ) ), 0, self::REPORT_ROWS ),
        );
        $more    = $invalid - count( $rows );
        $total   = $create + $update;

        return [
            'total'       => count( $plan ),
            'create'      => $create,
            'update'      => $update,
            'invalid'     => $invalid,
            'importCount' => $total,
            'rows'        => $rows,
            'title'       => __( ':create to add, :update to update.', [ 'create' => $create, 'update' => $update ] ),
            'description' => $invalid > 0 ? trans_choice( ':count row has errors and will be skipped.|:count rows have errors and will be skipped.', $invalid, [ 'count' => $invalid ] ) : null,
            'moreRows'    => $more > 0 ? trans_choice( 'And :count more row with errors.|And :count more rows with errors.', $more, [ 'count' => $more ] ) : null,
            'applyLabel'  => $total > 0 ? trans_choice( 'Import :count rate|Import :count rates', $total, [ 'count' => $total ] ) : null,
        ];
    }

    /**
     * Writes a plan's valid rows in one transaction.
     *
     * @since 1.0.0
     *
     * @param  array<int, array<string, mixed>>  $plan  The plan.
     *
     * @return array{0: int, 1: int} Created and updated.
     */
    public static function apply( array $plan ): array
    {
        return DB::transaction( static function () use ( $plan ): array {
            $created = 0;
            $updated = 0;

            foreach ( $plan as $row ) {
                if ( 'create' === $row['action'] ) {
                    TaxRate::query()->create( $row['attributes'] );
                    ++$created;
                } elseif ( 'update' === $row['action'] && $row['rate'] instanceof TaxRate ) {
                    $row['rate']->fill( $row['attributes'] )->save();
                    ++$updated;
                }
            }

            return [ $created, $updated ];
        } );
    }

    /**
     * Stops the request with an import error on the upload field.
     *
     * @since 1.0.0
     *
     * @param  string  $message  Error.
     *
     * @throws ValidationException Always.
     *
     * @return never
     */
    private static function fail( string $message ): never
    {
        throw ValidationException::withMessages( [ self::FIELD => $message ] );
    }

    /**
     * A short description of a CSV row for the dry-run report.
     *
     * @since 1.0.0
     *
     * @param  array<string, int|string>  $row  CSV row.
     *
     * @return string
     */
    private static function rowSummary( array $row ): string
    {
        $parts = array_filter( [
            (string) ( $row['country_code'] ?? '' ),
            (string) ( $row['region_code'] ?? '' ),
            (string) ( $row['label'] ?? '' ),
            '' === (string) ( $row['rate_percent'] ?? '' ) ? '' : $row['rate_percent'] . '%',
        ], static fn ( string $part ): bool => '' !== trim( $part ) );

        return Str::limit( implode( ' · ', $parts ), 120 );
    }
}
