<?php

/**
 * The fixed demo store.
 *
 * @package    ArtisanPack_UI
 * @subpackage EcommerceAdminInertia
 *
 * @since      1.0.0
 */

declare( strict_types=1 );

namespace ArtisanPackUI\EcommerceAdminInertia\Testing;

use Illuminate\Support\Facades\Artisan;
use RuntimeException;

/**
 * Seeds the same small demo store every time.
 *
 * Runs the engine's `ecommerce:seed-demo` with a fixed size and random seed,
 * the store ecommerce-admin-livewire's browser suite uses. The feature tests
 * here, the stories in ecommerce-admin-react and ecommerce-admin-vue, and the
 * `@artisanpack-ui/testing` parity gates all seed it, so a screen shows the
 * same rows in every stack and screenshots compare.
 *
 * @package    ArtisanPack_UI
 * @subpackage EcommerceAdminInertia
 *
 * @since      1.0.0
 */
final class DemoStore
{
    /**
     * The `ecommerce:seed-demo` options.
     *
     * @since 1.0.0
     *
     * @var array<string, bool|int>
     */
    public const OPTIONS = [
        '--products' => 12,
        '--orders'   => 15,
        '--seed'     => 46,
        '--force'    => true,
    ];

    /**
     * Seeds the demo store into an empty store.
     *
     * @since 1.0.0
     *
     * @param  bool  $fresh  Empty the engine's tables first.
     *
     * @throws RuntimeException When the seeder fails.
     *
     * @return void
     */
    public static function seed( bool $fresh = false ): void
    {
        $options = self::OPTIONS + ( $fresh ? [ '--fresh' => true ] : [] );

        if ( 0 !== Artisan::call( 'ecommerce:seed-demo', $options ) ) {
            throw new RuntimeException( 'ecommerce:seed-demo failed: ' . trim( Artisan::output() ) );
        }
    }
}
