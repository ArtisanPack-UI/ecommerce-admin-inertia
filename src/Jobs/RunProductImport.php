<?php

/**
 * Product import job.
 *
 * @package    ArtisanPack_UI
 * @subpackage EcommerceAdminInertia
 *
 * @since      1.0.0
 */

declare( strict_types=1 );

namespace ArtisanPackUI\EcommerceAdminInertia\Jobs;

use ArtisanPackUI\Ecommerce\Exceptions\ProductWriteException;
use ArtisanPackUI\EcommerceAdminInertia\Support\Authorization;
use ArtisanPackUI\EcommerceAdminInertia\Support\Csv;
use ArtisanPackUI\EcommerceAdminInertia\Support\ProductCsv;
use ArtisanPackUI\EcommerceAdminInertia\Support\ProductImports;
use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Auth\Authenticatable;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Bus\Dispatchable;
use Illuminate\Queue\InteractsWithQueue;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use InvalidArgumentException;
use Throwable;

/**
 * Applies a checked product import, row by row.
 *
 * Each row is its own transaction through `ProductService`, so a bad row
 * fails alone. The resume point is saved after every row: a job that dies
 * part-way is dispatched again and picks up at the next row (a row whose
 * write committed just before the worker died may be applied again; rows
 * match on SKU and slug, so that is an update unless the row has neither).
 * A cache lock keeps one worker per import, so the queue's `retry_after`
 * should exceed {@see self::$timeout}. Each row checks
 * the importing user's `product.create` or `product.update` ability (and
 * `inventory.adjust` for stock columns), so an import cannot do more than
 * its owner could by hand. Rows are applied as that user, so the activity
 * log records them as the actor.
 *
 * @package    ArtisanPack_UI
 * @subpackage EcommerceAdminInertia
 *
 * @since      1.0.0
 */
class RunProductImport implements ShouldQueue
{
    use Dispatchable;
    use InteractsWithQueue;
    use Queueable;

    /**
     * Rows applied between state saves.
     *
     * @since 1.0.0
     *
     * @var int
     */
    public const SAVE_EVERY_ROWS = 25;

    /**
     * Seconds between state saves, whichever comes first.
     *
     * @since 1.0.0
     *
     * @var float
     */
    public const SAVE_EVERY_SECONDS = 2.0;

    /**
     * The most row errors kept in the state; the rest are only counted.
     *
     * @since 1.0.0
     *
     * @var int
     */
    public const MAX_ERRORS = 500;

    /**
     * Seconds the job may run; {@see ProductImports::isAbandoned()} counts
     * from it.
     *
     * @since 1.0.0
     *
     * @var int
     */
    public const TIMEOUT = 3600;

    /**
     * Seconds the job may run.
     *
     * @since 1.0.0
     *
     * @var int
     */
    public int $timeout = self::TIMEOUT;

    /**
     * Attempts (a failed import is resumed by hand).
     *
     * @since 1.0.0
     *
     * @var int
     */
    public int $tries = 1;

    /**
     * @since 1.0.0
     *
     * @param  string  $importId  Import id.
     */
    public function __construct( public string $importId )
    {
    }

    /**
     * Applies the rows from the resume point on, holding a lock so only one
     * worker runs an import at a time.
     *
     * @since 1.0.0
     *
     * @return void
     */
    public function handle(): void
    {
        $lock = Cache::lock( ProductImports::lockKey( $this->importId ), $this->timeout + 60 );

        if ( ! $lock->get() ) {
            // Another worker is already applying this import.
            return;
        }

        try {
            $this->run();
        } finally {
            $lock->release();
        }
    }

    /**
     * Marks the import failed so it can be resumed, unless another worker
     * still holds it (a queue that re-released a long-running job). A held
     * lock on an import that has stopped saving its progress (see
     * {@see ProductImports::isAbandoned()}) belongs to a dead worker, so the
     * import is marked failed anyway.
     *
     * @since 1.0.0
     *
     * @param  Throwable|null  $exception  Cause.
     *
     * @return void
     */
    public function failed( ?Throwable $exception ): void
    {
        $lock = Cache::lock( ProductImports::lockKey( $this->importId ), 10 );

        if ( ! $lock->get() ) {
            $state = ProductImports::find( $this->importId );

            if ( null !== $state && ProductImports::isAbandoned( $state ) ) {
                $this->finish( $state, 'failed', __( 'The import stopped part-way. Resume it to carry on from the next row.' ) );
            }

            return;
        }

        try {
            $state = ProductImports::find( $this->importId );

            if ( null !== $state && 'completed' !== $state['status'] ) {
                $this->finish( $state, 'failed', __( 'The import stopped part-way. Resume it to carry on from the next row.' ) );
            }
        } finally {
            $lock->release();
        }
    }

    /**
     * Applies the rows from the resume point on.
     *
     * @since 1.0.0
     *
     * @return void
     */
    protected function run(): void
    {
        $state = ProductImports::find( $this->importId );

        if ( null === $state || ! in_array( $state['status'], ProductImports::ACTIVE, true ) ) {
            return;
        }

        $user = Auth::getProvider()?->retrieveById( $state['user_id'] );

        if ( ! $user instanceof Authenticatable || ( ! Authorization::allows( $user, 'product.create' ) && ! Authorization::allows( $user, 'product.update' ) ) ) {
            $this->finish( $state, 'failed', __( 'The person who started this import can no longer edit products.' ) );

            return;
        }

        if ( ! ProductImports::hasSource( $state ) ) {
            $this->finish( $state, 'failed', __( 'The uploaded file is gone. Start the import again.' ) );

            return;
        }

        $state['status'] = 'running';
        $state           = ProductImports::save( $state );

        // The engine's activity log reads the causer from `auth()`, which a
        // queue worker has none of: act as the import's owner while applying.
        $guard    = Auth::guard();
        $previous = $guard->hasUser() ? $guard->user() : null;
        $guard->setUser( $user );

        try {
            $this->applyRows( $state, $user );
        } finally {
            if ( null !== $previous ) {
                $guard->setUser( $previous );
            } else {
                Auth::forgetGuards();
            }
        }
    }

    /**
     * Applies the rows from the resume point on, then finishes the import.
     *
     * @since 1.0.0
     *
     * @param  array<string, mixed>  $state  State (status `running`).
     * @param  Authenticatable       $user   Importing user.
     *
     * @return void
     */
    protected function applyRows( array $state, Authenticatable $user ): void
    {
        // The state is saved every few rows, not after each one (a full
        // JSON rewrite, a PUT on S3). A crash replays at most those rows on
        // resume, which is safe: rows match products by SKU or slug, so a
        // replayed create becomes an update.
        $state = ProductImports::withSource( $state, function ( string $path ) use ( $state, $user ): array {
            $pending = 0;
            $savedAt = microtime( true );

            foreach ( Csv::rows( $path, (int) $state['processed'] ) as $row ) {
                $state = $this->applyRow( $state, $row, $user );

                if ( ++$pending >= self::SAVE_EVERY_ROWS || microtime( true ) - $savedAt >= self::SAVE_EVERY_SECONDS ) {
                    $state   = ProductImports::save( $state );
                    $pending = 0;
                    $savedAt = microtime( true );
                }
            }

            return $state;
        } );

        ProductImports::deleteSource( $state );
        $this->finish( $state, 'completed', null );
    }

    /**
     * Applies one row in its own transaction and records the outcome.
     *
     * @since 1.0.0
     *
     * @param  array<string, mixed>       $state  State.
     * @param  array<string, int|string>  $row    Row keyed by header.
     * @param  Authenticatable            $user   Importing user.
     *
     * @return array<string, mixed>
     */
    protected function applyRow( array $state, array $row, Authenticatable $user ): array
    {
        $mapped = ProductImports::mapRow( $row, (array) $state['mapping'] );

        $warnings = [];

        try {
            $action = DB::transaction( static function () use ( $mapped, $user, &$warnings ): string {
                $warnings = [];

                return ProductCsv::apply( $mapped, $user, $warnings );
            } );

            ++$state['counts'][ str_starts_with( $action, 'create' ) ? 'created' : 'updated' ];

            // Rows applied with part of them skipped (stock without
            // `inventory.adjust`), counted per kind.
            foreach ( array_keys( $warnings ) as $kind ) {
                $state['warnings'][ $kind ] = (int) ( $state['warnings'][ $kind ] ?? 0 ) + 1;
            }
        } catch ( InvalidArgumentException|ProductWriteException $exception ) {
            $state = self::recordError( $state, $row, $mapped, $exception->getMessage() );
        } catch ( Throwable $exception ) {
            report( $exception );

            $state = self::recordError( $state, $row, $mapped, __( 'This row could not be saved.' ) );
        }

        ++$state['processed'];

        return $state;
    }

    /**
     * Adds a failed row to the state.
     *
     * @since 1.0.0
     *
     * @param  array<string, mixed>       $state    State.
     * @param  array<string, int|string>  $row      Row keyed by header.
     * @param  array<string, string>      $mapped   Row keyed by column.
     * @param  string                     $message  Why.
     *
     * @return array<string, mixed>
     */
    private static function recordError( array $state, array $row, array $mapped, string $message ): array
    {
        ++$state['counts']['failed'];

        if ( count( (array) ( $state['errors'] ?? [] ) ) >= self::MAX_ERRORS ) {
            $state['errors_truncated'] = (int) ( $state['errors_truncated'] ?? 0 ) + 1;

            return $state;
        }

        $state['errors'][] = [
            'line'    => (int) ( $row['__line'] ?? 0 ),
            'label'   => ProductCsv::label( $mapped ),
            'message' => $message,
        ];

        return $state;
    }

    /**
     * Saves a final status.
     *
     * @since 1.0.0
     *
     * @param  array<string, mixed>  $state    State.
     * @param  string                $status   `completed` or `failed`.
     * @param  string|null           $message  Shown to the user.
     *
     * @return void
     */
    private function finish( array $state, string $status, ?string $message ): void
    {
        $state['status']  = $status;
        $state['message'] = $message;

        ProductImports::save( $state );
    }
}
