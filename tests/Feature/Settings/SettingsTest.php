<?php

declare( strict_types=1 );

use ArtisanPackUI\Ecommerce\Models\Order;
use ArtisanPackUI\Ecommerce\Registries\SettingsRegistry;
use ArtisanPackUI\Ecommerce\Settings\SettingsRepository;
use ArtisanPackUI\EcommerceAdminInertia\EcommerceAdminInertiaServiceProvider;
use ArtisanPackUI\EcommerceAdminInertia\Inertia\Presenters\SettingsPresenter;
use ArtisanPackUI\EcommerceAdminInertia\Registries\SettingsTabRegistry;
use ArtisanPackUI\EcommerceAdminInertia\Support\RowKeys;
use ArtisanPackUI\EcommerceAdminInertia\Support\SettingsForm;
use Illuminate\Support\Facades\Gate;
use Inertia\Testing\AssertableInertia as Assert;

beforeEach( function (): void {
    grantAbilities( [ 'settings.view', 'settings.update' ] );
    $this->actingAs( makeUser() );
} );

/**
 * The engine's settings repository.
 *
 * @return SettingsRepository
 */
function settingsRepository(): SettingsRepository
{
    return app( SettingsRepository::class );
}

/**
 * A settings route's URL.
 *
 * @param  string  $name   Route name after `settings.`.
 * @param  string  $group  The tab key.
 *
 * @return string
 */
function settingsRoute( string $name, string $group ): string
{
    return route( 'artisanpack.ecommerce.admin.settings.' . $name, [ 'group' => $group ] );
}

/**
 * A settings tab's props.
 *
 * @param  string  $group  The tab key.
 *
 * @return array<string, mixed>
 */
function settingsPage( string $group ): array
{
    return pageProps( test()->get( settingsRoute( 'show', $group ) )->assertOk() );
}

/**
 * A field from a settings tab's props.
 *
 * @param  array<string, mixed>  $props  The page props.
 * @param  string                $key    The setting key.
 *
 * @return array<string, mixed>|null
 */
function settingsField( array $props, string $key ): ?array
{
    foreach ( $props['fields'] as $field ) {
        if ( $key === $field['key'] ) {
            return $field;
        }
    }

    return null;
}

/**
 * Saves a group's form, starting from what the page sends.
 *
 * @param  string                $group    The tab key.
 * @param  array<string, mixed>  $changes  Field name => value.
 * @param  array<string, mixed>  $extra    More request data.
 *
 * @return Illuminate\Testing\TestResponse
 */
function saveSettings( string $group, array $changes, array $extra = [] ): Illuminate\Testing\TestResponse
{
    $form = settingsPage( $group )['form'];

    return test()->from( settingsRoute( 'show', $group ) )->put( settingsRoute( 'update', $group ), [ 'form' => $changes + $form ] + $extra );
}

it( 'renders a group as a form with a tab for every group', function (): void {
    config()->set( 'artisanpack.ecommerce.checkout.reservation_ttl_minutes', 15 );
    settingsRepository()->refresh();

    $this->get( settingsRoute( 'show', 'checkout' ) )
        ->assertOk()
        ->assertInertia( fn ( Assert $page ) => $page->component( 'EcommerceAdmin/Settings/Show' )
            ->where( 'tab.key', 'checkout' )
            ->where( 'tab.kind', 'form' )
            ->where( 'form.checkout__reservation_ttl_minutes', '15' )
            ->where( 'canUpdate', true )
            ->etc() );

    $props = settingsPage( 'checkout' );

    expect( array_column( $props['tabs'], 'label' ) )->toBe( [ 'General', 'Checkout', 'Tax', 'Shipping', 'Payments', 'Notifications', 'Reviews', 'Digital downloads', 'License keys', 'Kanban', 'Satellites' ] )
        ->and( array_keys( array_filter( array_column( $props['tabs'], 'current', 'key' ) ) ) )->toBe( [ 'checkout' ] )
        ->and( $props['tabs'][0]['url'] )->toBe( settingsRoute( 'show', 'general' ) )
        ->and( settingsField( $props, 'checkout.reservation_ttl_minutes' ) )->toMatchArray( [ 'field' => 'checkout__reservation_ttl_minutes', 'type' => 'integer', 'label' => 'Stock reservation (minutes)', 'stored' => false, 'reset' => null ] )
        ->and( $props['urls']['update'] )->toBe( settingsRoute( 'update', 'checkout' ) );
} );

it( 'is denied without settings.view', function (): void {
    Gate::define( 'ecommerce.settings.view', static fn (): bool => false );

    $this->get( settingsRoute( 'show', 'general' ) )->assertForbidden();
    $this->put( settingsRoute( 'update', 'general' ), [ 'form' => [] ] )->assertForbidden();
} );

it( 'returns 404 for an unknown group', function (): void {
    $this->get( settingsRoute( 'show', 'nope' ) )->assertNotFound();
    $this->put( settingsRoute( 'update', 'nope' ), [ 'form' => [] ] )->assertNotFound();
} );

it( 'is read-only without settings.update', function (): void {
    Gate::define( 'ecommerce.settings.update', static fn (): bool => false );

    $props = settingsPage( 'checkout' );

    expect( $props['canUpdate'] )->toBeFalse()
        ->and( $props['urls'] )->toBe( [ 'update' => null, 'reset' => null ] );

    $this->put( settingsRoute( 'update', 'checkout' ), [ 'form' => [ 'checkout__reservation_ttl_minutes' => '30' ] ] )->assertForbidden();
    $this->post( settingsRoute( 'reset', 'checkout' ), [ 'key' => 'checkout.reservation_ttl_minutes' ] )->assertForbidden();

    expect( settingsRepository()->isStored( 'checkout.reservation_ttl_minutes' ) )->toBeFalse();
} );

it( 'saves changed values through the engine repository', function (): void {
    saveSettings( 'general', [ 'notifications__store_name' => 'Acme Outfitters', 'notifications__support_email' => 'help@acme.test' ] )
        ->assertRedirect( settingsRoute( 'show', 'general' ) )
        ->assertSessionHasNoErrors();

    expect( queuedToasts() )->toContain( '2 settings saved.' )
        ->and( settingsRepository()->get( 'notifications.store_name' ) )->toBe( 'Acme Outfitters' )
        ->and( config( 'artisanpack.ecommerce.notifications.support_email' ) )->toBe( 'help@acme.test' )
        ->and( settingsField( settingsPage( 'general' ), 'notifications.store_name' )['stored'] )->toBeTrue();
} );

it( 'says when there is nothing to save', function (): void {
    saveSettings( 'checkout', [] )->assertSessionHasNoErrors();

    expect( queuedToasts() )->toContain( 'No changes to save.' );
} );

it( 'puts validation failures on their fields', function (): void {
    saveSettings( 'checkout', [ 'checkout__reservation_ttl_minutes' => '0' ] )
        ->assertSessionHasErrors( [ 'form.checkout__reservation_ttl_minutes' ] );

    saveSettings( 'general', [ 'notifications__support_email' => 'not-an-email' ] )
        ->assertSessionHasErrors( [ 'form.notifications__support_email' ] );

    expect( settingsRepository()->stored() )->toBe( [] );
} );

it( 'needs a form to save', function (): void {
    $this->put( settingsRoute( 'update', 'general' ), [] )->assertSessionHasErrors( 'form' );
} );

it( 'asks to confirm a base currency change and keeps historical orders', function (): void {
    config()->set( 'artisanpack.ecommerce.base_currency', 'USD' );
    settingsRepository()->refresh();
    $order = Order::factory()->create( [ 'base_currency' => 'USD', 'fx_rate_to_base_e8' => 100_000_000 ] );

    expect( settingsPage( 'general' )['baseCurrencyChange'] )->toBeNull();

    saveSettings( 'general', [ 'base_currency' => 'eur' ] )
        ->assertRedirect( settingsRoute( 'show', 'general' ) )
        ->assertSessionHas( SettingsPresenter::PENDING_BASE_CURRENCY_SESSION, 'EUR' );

    expect( settingsRepository()->get( 'base_currency' ) )->toBe( 'USD' )
        ->and( settingsPage( 'general' ) )->toMatchArray( [ 'baseCurrency' => 'USD', 'baseCurrencyChange' => [ 'from' => 'USD', 'to' => 'EUR' ] ] )
        ->and( settingsPage( 'general' )['baseCurrencyChange'] )->toBeNull();

    saveSettings( 'general', [ 'base_currency' => 'eur' ], [ 'confirm_base_currency' => true ] )
        ->assertSessionHasNoErrors()
        ->assertSessionMissing( SettingsPresenter::PENDING_BASE_CURRENCY_SESSION );

    expect( settingsRepository()->get( 'base_currency' ) )->toBe( 'EUR' )
        ->and( $order->refresh()->base_currency )->toBe( 'USD' );
} );

it( 'resets a changed value to its default', function (): void {
    config()->set( 'artisanpack.ecommerce.reviews.allow_guests', true );
    settingsRepository()->refresh();
    settingsRepository()->update( 'reviews', [ 'reviews.allow_guests' => false ] );

    $props = settingsPage( 'reviews' );

    expect( $props['form']['reviews__allow_guests'] )->toBeFalse()
        ->and( settingsField( $props, 'reviews.allow_guests' )['reset'] )->toBe( [
            'label'       => 'Reset to default: Allow guest reviews',
            'title'       => 'Reset Allow guest reviews to its default?',
            'description' => 'It goes back to On, the value in your config. This saves immediately.',
        ] );

    $this->from( settingsRoute( 'show', 'reviews' ) )
        ->post( settingsRoute( 'reset', 'reviews' ), [ 'key' => 'reviews.allow_guests' ] )
        ->assertRedirect( settingsRoute( 'show', 'reviews' ) );

    expect( queuedToasts() )->toContain( '\"Allow guest reviews\" is back to its default.' );

    $props = settingsPage( 'reviews' );

    expect( settingsRepository()->isStored( 'reviews.allow_guests' ) )->toBeFalse()
        ->and( $props['form']['reviews__allow_guests'] )->toBeTrue()
        ->and( settingsField( $props, 'reviews.allow_guests' ) )->toMatchArray( [ 'stored' => false, 'reset' => null ] );
} );

it( 'will not reset a setting that is not stored, outside the group, or the base currency', function ( string $group, string $key ): void {
    settingsRepository()->update( 'general', [ 'base_currency' => 'EUR' ], true );

    $before = settingsRepository()->stored();

    $this->post( settingsRoute( 'reset', $group ), [ 'key' => $key ] )->assertRedirect();

    expect( settingsRepository()->stored() )->toBe( $before )
        ->and( queuedToasts() )->not->toContain( 'back to its default' );
} )->with( [
    'not stored'    => [ 'reviews', 'reviews.allow_guests' ],
    'other group'   => [ 'general', 'reviews.allow_guests' ],
    'base currency' => [ 'general', 'base_currency' ],
    'satellites'    => [ 'satellites', 'reviews.allow_guests' ],
] );

it( 'never offers to reset the base currency', function (): void {
    settingsRepository()->update( 'general', [ 'base_currency' => 'EUR' ], true );

    expect( settingsField( settingsPage( 'general' ), 'base_currency' ) )->toMatchArray( [ 'stored' => true, 'reset' => null ] );
} );

it( 'shows setting values as staff read them', function (): void {
    $registry = app( SettingsRegistry::class );

    expect( SettingsForm::displayValue( $registry->definition( 'reviews.allow_guests' ), false ) )->toBe( 'Off' )
        ->and( SettingsForm::displayValue( $registry->definition( 'notifications.admin_emails' ), [ 'a@b.test', 'c@d.test' ] ) )->toBe( 'a@b.test, c@d.test' )
        ->and( SettingsForm::displayValue( $registry->definition( 'localization.tax_labels' ), [ 'en_US' => 'Sales Tax' ] ) )->toBe( 'en_US: Sales Tax' )
        ->and( SettingsForm::displayValue( $registry->definition( 'notifications.store_name' ), '' ) )->toBeNull();
} );

it( 'shows whether each payment credential is configured without showing it', function (): void {
    config()->set( 'artisanpack.ecommerce.gateways.stripe.secret_key', 'sk_test_hidden' );
    config()->set( 'artisanpack.ecommerce.gateways.stripe.webhook_secret', null );

    $response = $this->get( settingsRoute( 'show', 'payments' ) )->assertOk()->assertDontSee( 'sk_test_hidden' );
    $props    = pageProps( $response );
    $secrets  = array_column( $props['secrets'], null, 'configKey' );

    expect( array_column( $props['fields'], 'label' ) )->toContain( 'Enable Stripe' )
        ->and( $secrets['artisanpack.ecommerce.gateways.stripe.secret_key'] )->toMatchArray( [ 'configured' => true, 'envName' => 'ECOMMERCE_STRIPE_SECRET_KEY' ] )
        ->and( $secrets['artisanpack.ecommerce.gateways.stripe.webhook_secret']['configured'] )->toBeFalse()
        ->and( $props['gateways'] )->toBe( [ 'registered' => [], 'message' => 'No payment gateway is registered. Enable Stripe above, or install a gateway satellite.' ] );
} );

it( 'keeps commas inside a list entry, one entry per line', function (): void {
    app( SettingsRegistry::class )->define( [ 'key' => 'checkout.company_names', 'group' => 'checkout', 'type' => 'list', 'rules' => [ 'nullable' ], 'item_rules' => [ 'string' ] ] );

    saveSettings( 'checkout', [ 'checkout__company_names' => "ACME, Inc.\nGlobex" ] )->assertSessionHasNoErrors();

    expect( settingsRepository()->get( 'checkout.company_names' ) )->toBe( [ 'ACME, Inc.', 'Globex' ] );
} );

it( 'leaves settings whose keys share a form field off the form', function (): void {
    $registry = app( SettingsRegistry::class );
    $registry->define( [ 'key' => 'checkout.dup.label', 'group' => 'checkout', 'type' => 'string', 'rules' => [ 'nullable', 'string' ] ] );
    $registry->define( [ 'key' => 'checkout.dup__label', 'group' => 'checkout', 'type' => 'string', 'rules' => [ 'nullable', 'string' ] ] );

    $props = settingsPage( 'checkout' );

    expect( settingsField( $props, 'checkout.dup.label' ) )->toBeNull()
        ->and( settingsField( $props, 'checkout.dup__label' ) )->toBeNull()
        ->and( $props['form'] )->not->toHaveKey( 'checkout__dup__label' );

    saveSettings( 'checkout', [ 'checkout__dup__label' => 'Overwritten' ] )->assertSessionHasNoErrors();

    expect( settingsRepository()->get( 'checkout.dup.label' ) )->toBeNull()
        ->and( settingsRepository()->get( 'checkout.dup__label' ) )->toBeNull();
} );

it( 'edits list and key/value settings', function (): void {
    saveSettings( 'notifications', [ 'notifications__admin_emails' => "ops@acme.test\n\nowner@acme.test" ] )->assertSessionHasNoErrors();

    expect( settingsRepository()->get( 'notifications.admin_emails' ) )->toBe( [ 'ops@acme.test', 'owner@acme.test' ] )
        ->and( settingsPage( 'notifications' )['form']['notifications__admin_emails'] )->toBe( "ops@acme.test\nowner@acme.test" );

    saveSettings( 'notifications', [ 'notifications__admin_emails' => "ops@acme.test\nnope" ] )
        ->assertSessionHasErrors( [ 'form.notifications__admin_emails' ] );

    saveSettings( 'tax', [ 'localization__tax_labels' => [
        [ RowKeys::KEY => 'r1', 'key' => 'en_US', 'value' => 'Sales Tax' ],
        [ RowKeys::KEY => 'r2', 'key' => '', 'value' => 'skipped' ],
    ] ] )->assertSessionHasNoErrors();

    $rows = settingsPage( 'tax' )['form']['localization__tax_labels'];

    expect( settingsRepository()->get( 'localization.tax_labels' ) )->toBe( [ 'en_US' => 'Sales Tax' ] )
        ->and( $rows )->toHaveCount( 1 )
        ->and( $rows[0] )->toMatchArray( [ 'key' => 'en_US', 'value' => 'Sales Tax' ] )
        ->and( $rows[0][ RowKeys::KEY ] )->toBeString()->not->toBeEmpty();

    saveSettings( 'tax', [ 'localization__tax_labels' => [] ] )->assertSessionHasNoErrors();

    expect( settingsRepository()->get( 'localization.tax_labels' ) )->toBe( [] );
} );

it( 'sends select options and the time zones the form needs', function (): void {
    $general = settingsPage( 'general' );
    $capture = settingsField( settingsPage( 'payments' ), 'gateways.stripe.capture_method' );

    expect( $capture['options'] )->toBe( [ [ 'value' => 'automatic', 'label' => 'Capture immediately' ], [ 'value' => 'manual', 'label' => 'Authorize, capture later' ] ] )
        ->and( settingsField( $general, 'timezone' )['type'] )->toBe( 'timezone' )
        ->and( $general['timezones'] )->toContain( [ 'value' => 'Europe/Paris', 'label' => 'Europe/Paris' ] )
        ->and( settingsField( settingsPage( 'kanban' ), 'kanban.default_card_widgets' ) )->toMatchArray( [ 'type' => 'multiselect', 'group' => true ] )
        ->and( settingsPage( 'reviews' )['timezones'] )->toBe( [] );
} );

it( 'keeps an engine settings group keyed satellites as a form tab', function (): void {
    app( SettingsRegistry::class )->addGroup( 'satellites', 'Satellite settings', 500 );

    $tab = collect( SettingsPresenter::tabs( auth()->user() ) )->firstWhere( 'key', 'satellites' );

    expect( $tab )->toMatchArray( [ 'label' => 'Satellite settings', 'kind' => 'form' ] );
} );

it( 'lists the registered satellites read-only', function (): void {
    $props = settingsPage( 'satellites' );

    expect( $props['tab'] )->toMatchArray( [ 'key' => 'satellites', 'kind' => 'satellites' ] )
        ->and( $props['form'] )->toBeNull()
        ->and( $props['fields'] )->toBe( [] )
        ->and( $props['urls'] )->toBe( [ 'update' => null, 'reset' => null ] )
        ->and( collect( $props['satellites'] )->firstWhere( 'package', EcommerceAdminInertiaServiceProvider::PACKAGE_NAME ) )
        ->toMatchArray( [ 'version' => EcommerceAdminInertiaServiceProvider::VERSION, 'active' => true, 'verified' => false ] );

    $this->put( settingsRoute( 'update', 'satellites' ), [ 'form' => [ 'x' => 'y' ] ] )->assertRedirect();
} );

it( 'adds a satellite tab from the settings-tab registry', function (): void {
    app( SettingsTabRegistry::class )->register( 'loyalty', static fn (): string => 'Loyalty', 'loyalty-settings', 65, static fn (): array => [ 'pointsPerDollar' => 10 ] );

    $props = settingsPage( 'loyalty' );

    expect( array_column( $props['tabs'], 'key' ) )->toContain( 'loyalty' )
        ->and( array_slice( array_column( $props['tabs'], 'label' ), 5, 3 ) )->toBe( [ 'Notifications', 'Loyalty', 'Reviews' ] )
        ->and( $props['tab'] )->toMatchArray( [ 'key' => 'loyalty', 'kind' => 'component' ] )
        ->and( $props['tabContent'] )->toBe( [ 'key' => 'loyalty', 'component' => 'loyalty-settings', 'props' => [ 'pointsPerDollar' => 10 ] ] )
        ->and( $props['form'] )->toBeNull();
} );

it( 'lets a custom tab replace an engine group or the satellites tab', function (): void {
    app( SettingsTabRegistry::class )->register( 'reviews', 'Reviews (custom)', 'reviews-settings', 70 );
    app( SettingsTabRegistry::class )->register( 'satellites', 'Extensions', 'extensions', 1000 );

    $props = settingsPage( 'reviews' );
    $tabs  = array_column( $props['tabs'], 'kind', 'label' );

    expect( $tabs )->toHaveKey( 'Reviews (custom)' )
        ->and( $tabs )->not->toHaveKey( 'Reviews' )
        ->and( $tabs )->not->toHaveKey( 'Satellites' )
        ->and( $props['tabContent'] )->toBe( [ 'key' => 'reviews', 'component' => 'reviews-settings', 'props' => [ 'tab' => 'reviews' ] ] );

    $this->put( settingsRoute( 'update', 'reviews' ), [ 'form' => [ 'reviews__allow_guests' => false ] ] )->assertRedirect();

    expect( settingsRepository()->isStored( 'reviews.allow_guests' ) )->toBeFalse();
} );

it( 'hides a custom tab whose ability the user lacks', function (): void {
    app( SettingsTabRegistry::class )->register( 'loyalty', 'Loyalty', 'loyalty', 65, null, 'report.view' );

    expect( array_column( settingsPage( 'general' )['tabs'], 'key' ) )->not->toContain( 'loyalty' );

    $this->get( settingsRoute( 'show', 'loyalty' ) )->assertNotFound();
} );

it( 'shows a custom tab empty when its props provider fails', function (): void {
    app( SettingsTabRegistry::class )->register( 'broken', 'Broken', 'broken', 65, static function (): array {
        throw new RuntimeException( 'boom' );
    } );

    expect( settingsPage( 'broken' )['tabContent'] )->toBe( [ 'key' => 'broken', 'component' => 'broken', 'props' => null ] );
} );

it( 'links the settings nav item to the general tab', function (): void {
    expect( route( 'artisanpack.ecommerce.admin.settings.show', [ 'group' => 'general' ] ) )->toEndWith( '/settings/general' );
} );
