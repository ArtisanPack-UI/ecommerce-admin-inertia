<?php

/**
 * Install command.
 *
 * @package    ArtisanPack_UI
 * @subpackage EcommerceAdminInertia
 *
 * @since      1.0.0
 */

declare( strict_types=1 );

namespace ArtisanPackUI\EcommerceAdminInertia\Console\Commands;

use ArtisanPackUI\EcommerceAdminInertia\Support\CmsFramework;
use ArtisanPackUI\EcommerceAdminInertia\Support\NotificationTemplates;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\Gate;
use Throwable;

/**
 * Sets the admin up for a React or Vue front end.
 *
 * Chooses the stack, publishes the config (with `inertia.stack` and
 * `inertia.entry` set for it) and the root view, and prints the npm
 * packages, the Vite entry and the page-resolver lines to add. It also
 * creates the notification templates the engine's catalog registers.
 *
 * @package    ArtisanPack_UI
 * @subpackage EcommerceAdminInertia
 *
 * @since      1.0.0
 */
class InstallCommand extends Command
{
    /**
     * The stacks the admin ships pages for.
     *
     * @since 1.0.0
     *
     * @var array<int, string>
     */
    public const STACKS = [ 'react', 'vue' ];

    /**
     * Each stack's npm packages, Vite entry and Vite plugin.
     *
     * @since 1.0.0
     *
     * @var array<string, array{packages: array<int, string>, entry: string, plugin: string}>
     */
    public const STACK_SETUP = [
        'react' => [
            'packages' => [ '@artisanpack-ui/ecommerce-admin-react', '@artisanpack-ui/ecommerce-admin-core', '@inertiajs/react', 'react', 'react-dom' ],
            'entry'    => 'resources/js/ecommerce-admin.tsx',
            'plugin'   => '@vitejs/plugin-react',
        ],
        'vue'   => [
            'packages' => [ '@artisanpack-ui/ecommerce-admin-vue', '@artisanpack-ui/ecommerce-admin-core', '@inertiajs/vue3', 'vue' ],
            'entry'    => 'resources/js/ecommerce-admin.ts',
            'plugin'   => '@vitejs/plugin-vue',
        ],
    ];

    /**
     * The Vite entry each stack's admin boots from.
     *
     * @since 1.0.0
     *
     * @var array<string, string>
     */
    public const ENTRY_FILES = [
        'react' => <<<'TSX'
            import '@artisanpack-ui/ecommerce-admin-core/admin.css';
            import { loadTranslations } from '@artisanpack-ui/ecommerce-admin-core';
            import { createInertiaApp } from '@inertiajs/react';
            import { resolveEcommerceAdminPage } from '@artisanpack-ui/ecommerce-admin-react';
            import { createRoot } from 'react-dom/client';

            loadTranslations();

            createInertiaApp({
                resolve: (name) => resolveEcommerceAdminPage(name),
                setup({ el, App, props }) {
                    createRoot(el).render(<App {...props} />);
                },
            });
            TSX,
        'vue'   => <<<'TS'
            import '@artisanpack-ui/ecommerce-admin-core/admin.css';
            import { loadTranslations } from '@artisanpack-ui/ecommerce-admin-core';
            import { createInertiaApp } from '@inertiajs/vue3';
            import { resolveEcommerceAdminPage } from '@artisanpack-ui/ecommerce-admin-vue';
            import { createApp, h } from 'vue';

            loadTranslations();

            createInertiaApp({
                resolve: (name) => resolveEcommerceAdminPage(name),
                setup({ el, App, props, plugin }) {
                    createApp({ render: () => h(App, props) }).use(plugin).mount(el);
                },
            });
            TS,
    ];

    /**
     * The resolver lines for an app that boots the admin from its own entry.
     *
     * @since 1.0.0
     *
     * @var string
     */
    public const SHARED_RESOLVER = <<<'TS'
        import { isEcommerceAdminPage } from '@artisanpack-ui/ecommerce-admin-core';
        import { resolveEcommerceAdminPage } from '@artisanpack-ui/ecommerce-admin-{stack}';

        resolve: (name) => isEcommerceAdminPage(name) ? resolveEcommerceAdminPage(name) : resolveAppPage(name),
        TS;

    /**
     * The installation docs.
     *
     * @since 1.0.0
     *
     * @var string
     */
    public const DOCS_URL = 'https://github.com/ArtisanPack-UI/ecommerce-admin-inertia/blob/main/docs/installation.md';

    /**
     * The console command signature.
     *
     * @since 1.0.0
     *
     * @var string
     */
    protected $signature = 'ecommerce-admin-inertia:install
        {--stack= : The front end the admin pages use: react or vue.}
        {--force : Overwrite a previously published config file and root view.}';

    /**
     * The console command description.
     *
     * @since 1.0.0
     *
     * @var string
     */
    protected $description = 'Publish the Inertia ecommerce admin config and root view, and print the front-end setup for React or Vue.';

    /**
     * Runs the command.
     *
     * @since 1.0.0
     *
     * @return int
     */
    public function handle(): int
    {
        $stack = $this->stack();

        if ( null === $stack ) {
            $this->components->error( __( 'Choose a stack: react or vue.' ) );

            return self::FAILURE;
        }

        $this->components->info( __( 'Installing the ecommerce admin for :stack.', [ 'stack' => 'react' === $stack ? 'React' : 'Vue' ] ) );

        $force = (bool) $this->option( 'force' );

        $this->call( 'vendor:publish', [ '--tag' => 'ecommerce-admin-inertia-config', '--force' => $force ] );
        $this->writeStack( $stack );
        $this->call( 'vendor:publish', [ '--tag' => 'ecommerce-admin-inertia-views', '--force' => $force ] );

        $setup = self::STACK_SETUP[ $stack ];

        $this->newLine();
        $this->components->info( __( 'Install the front-end dependencies:' ) );
        $this->line( '    npm install ' . implode( ' ', $setup['packages'] ) );
        $this->line( '    npm install --save-dev ' . $setup['plugin'] );

        $this->newLine();
        $this->components->info( __( 'Create :file:', [ 'file' => $setup['entry'] ] ) );

        foreach ( explode( "\n", self::ENTRY_FILES[ $stack ] ) as $line ) {
            $this->line( '    ' . $line );
        }

        $this->newLine();
        $this->components->info( __( 'Add it to the input array of the laravel() plugin in vite.config.js:' ) );
        $this->line( "    '" . $setup['entry'] . "'," );

        $this->newLine();
        $this->components->info( __( 'Or, to boot the admin from your own Inertia entry, set inertia.root_view to your root view and resolve the admin pages there:' ) );

        foreach ( explode( "\n", str_replace( '{stack}', $stack, self::SHARED_RESOLVER ) ) as $line ) {
            $this->line( '    ' . $line );
        }

        $this->newLine();
        $this->components->info( __( 'Full front-end setup: :url', [ 'url' => self::DOCS_URL ] ) );

        $this->newLine();
        $this->checkAuthorization();

        try {
            NotificationTemplates::sync();
        } catch ( Throwable $exception ) {
            // Usually the engine tables aren't migrated yet; the
            // notifications screen seeds the templates on first open.
            report( $exception );
            $this->components->warn( __( 'The notification templates could not be created yet. Run your migrations; the notifications screen creates them when it first opens.' ) );
        }

        return self::SUCCESS;
    }

    /**
     * The stack from `--stack`, or asked for when the option is missing.
     *
     * @since 1.0.0
     *
     * @return string|null The stack, or null when it is not one of {@see self::STACKS}.
     */
    protected function stack(): ?string
    {
        $stack = $this->option( 'stack' );

        if ( ! is_string( $stack ) || '' === $stack ) {
            $stack = $this->input->isInteractive()
                ? $this->choice( __( 'Which front end will the admin use?' ), self::STACKS, 0 )
                : self::STACKS[0];
        }

        $stack = strtolower( trim( (string) $stack ) );

        return in_array( $stack, self::STACKS, true ) ? $stack : null;
    }

    /**
     * Sets `inertia.stack` and `inertia.entry` in the published config.
     *
     * Only the package defaults are replaced, so a config the host already
     * changed is left alone (unless `--force` re-published it), with a
     * warning when it names another stack.
     *
     * @since 1.0.0
     *
     * @param  string  $stack  The stack.
     *
     * @return void
     */
    protected function writeStack( string $stack ): void
    {
        $path = config_path( 'artisanpack/ecommerce-admin-inertia.php' );

        if ( ! is_file( $path ) ) {
            return;
        }

        $contents = (string) file_get_contents( $path );
        $updated  = str_replace(
            [ "'stack'     => 'react',", "'entry'     => 'resources/js/ecommerce-admin.tsx'," ],
            [ "'stack'     => '" . $stack . "',", "'entry'     => '" . self::STACK_SETUP[ $stack ]['entry'] . "'," ],
            $contents,
        );

        if ( $updated !== $contents ) {
            file_put_contents( $path, $updated );

            return;
        }

        if ( ! str_contains( $contents, "'stack'     => '" . $stack . "'," ) ) {
            $this->components->warn( __( 'Set inertia.stack to :stack in config/artisanpack/ecommerce-admin-inertia.php, or run again with --force.', [ 'stack' => $stack ] ) );
        }
    }

    /**
     * Warns when nothing grants admin access.
     *
     * With cms-framework installed the engine's abilities are RBAC
     * permissions, so the roles grant access and no gate is needed.
     *
     * @since 1.0.0
     *
     * @return void
     */
    protected function checkAuthorization(): void
    {
        if ( CmsFramework::isInstalled() ) {
            $this->components->info( __( 'Assign the shop-manager role, or individual ecommerce permissions, to your staff.' ) );

            return;
        }

        if ( Gate::has( 'ecommerce.admin' ) ) {
            $this->components->info( __( 'The ecommerce.admin gate is defined.' ) );

            return;
        }

        $this->components->warn( __( 'No ecommerce.admin gate is defined, so every admin screen will return 403. Define it in a service provider, for example:' ) );
        $this->line( "    Gate::define( 'ecommerce.admin', fn ( \$user ) => \$user->is_admin );" );
    }
}
