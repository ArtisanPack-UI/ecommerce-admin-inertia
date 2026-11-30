<?php

/**
 * Prune imports command.
 *
 * @package    ArtisanPack_UI
 * @subpackage EcommerceAdminInertia
 *
 * @since      1.0.0
 */

declare( strict_types=1 );

namespace ArtisanPackUI\EcommerceAdminInertia\Console\Commands;

use ArtisanPackUI\EcommerceAdminInertia\Support\ProductImports;
use Illuminate\Console\Command;

/**
 * Deletes product imports (and their uploaded files) that finished, failed,
 * or were abandoned more than `ProductImports::KEEP_DAYS` days ago. Schedule
 * it daily:
 *
 * ```php
 * Schedule::command( 'ecommerce-admin-inertia:prune-imports' )->daily();
 * ```
 *
 * @package    ArtisanPack_UI
 * @subpackage EcommerceAdminInertia
 *
 * @since      1.0.0
 */
class PruneImportsCommand extends Command
{
    /**
     * @since 1.0.0
     *
     * @var string
     */
    protected $signature = 'ecommerce-admin-inertia:prune-imports';

    /**
     * @since 1.0.0
     *
     * @var string
     */
    protected $description = 'Delete product imports that finished, failed, or were abandoned a while ago, with their uploaded files.';

    /**
     * Prunes the imports.
     *
     * @since 1.0.0
     *
     * @return int
     */
    public function handle(): int
    {
        $deleted = ProductImports::prune();

        $this->components->info( trans_choice( 'Deleted :count old import.|Deleted :count old imports.', $deleted, [ 'count' => $deleted ] ) );

        return self::SUCCESS;
    }
}
