<?php

declare( strict_types=1 );

use ArtisanPackUI\Ecommerce\Models\NotificationTemplate;
use ArtisanPackUI\Ecommerce\Notifications\NotificationCatalog;
use ArtisanPackUI\Ecommerce\Services\NotificationTemplateService;
use ArtisanPackUI\EcommerceAdminInertia\Inertia\Presenters\Notifications\NotificationTemplatesPresenter;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Gate;
use Inertia\Testing\AssertableInertia as Assert;

beforeEach( function (): void {
    grantAbilities( [ 'notificationTemplate.viewAny', 'notificationTemplate.view', 'notificationTemplate.update' ] );
    $this->actingAs( makeUser() );
} );

/**
 * The notification templates list's props.
 *
 * @param  array<string, mixed>  $query  Query parameters.
 *
 * @return array<string, mixed>
 */
function notificationsPage( array $query = [] ): array
{
    return pageProps( test()->get( route( 'artisanpack.ecommerce.admin.notifications.index', $query ) )->assertOk() );
}

/**
 * A listed group, by template key.
 *
 * @param  array<string, mixed>  $page  The page props.
 * @param  string                $key   The template key.
 *
 * @return array<string, mixed>|null
 */
function notificationGroup( array $page, string $key ): ?array
{
    foreach ( $page['groups'] as $group ) {
        if ( $key === $group['key'] ) {
            return $group;
        }
    }

    return null;
}

it( 'seeds the catalog and lists templates grouped by key', function (): void {
    expect( NotificationTemplate::query()->count() )->toBe( 0 );

    $this->get( route( 'artisanpack.ecommerce.admin.notifications.index' ) )
        ->assertOk()
        ->assertInertia( fn ( Assert $page ) => $page->component( 'EcommerceAdmin/Notifications/Index' )->etc() );

    $group = notificationGroup( notificationsPage(), NotificationCatalog::ORDER_CONFIRMATION );

    expect( NotificationTemplate::query()->where( 'key', NotificationCatalog::ORDER_CONFIRMATION )->exists() )->toBeTrue()
        ->and( $group['label'] )->toBe( 'Order confirmation' )
        ->and( $group['caption'] )->toBe( 'Order confirmation templates' )
        ->and( $group['templates'][0]['channelLabel'] )->toBe( 'Email' )
        ->and( $group['templates'][0]['channelIcon'] )->toBe( 'mail' );
} );

it( 'links each row to its editor and shows its state', function (): void {
    $template = NotificationTemplate::factory()->create( [ 'key' => 'test.welcome', 'locale' => 'de', 'is_active' => false ] );

    $row = notificationGroup( notificationsPage(), 'test.welcome' )['templates'][0];

    expect( $row )->toMatchArray( [
        'id'       => $template->id,
        'locale'   => 'de',
        'isActive' => false,
        'url'      => route( 'artisanpack.ecommerce.admin.notifications.edit', [ 'template' => $template->id ] ),
    ] );
} );

it( 'filters by channel and locale', function (): void {
    NotificationTemplate::factory()->create( [ 'key' => 'test.german', 'locale' => 'de' ] );

    $german = notificationsPage( [ 'locale' => 'de' ] );

    expect( notificationGroup( $german, 'test.german' ) )->not->toBeNull()
        ->and( notificationGroup( $german, NotificationCatalog::ORDER_CONFIRMATION ) )->toBeNull()
        ->and( $german['filtersActive'] )->toBeTrue()
        ->and( $german['filters'] )->toBe( [ 'channel' => '', 'locale' => 'de' ] );

    $all = notificationsPage();

    expect( notificationGroup( $all, NotificationCatalog::ORDER_CONFIRMATION ) )->not->toBeNull()
        ->and( $all['filtersActive'] )->toBeFalse()
        ->and( notificationsPage( [ 'channel' => 'sms' ] )['groups'] )->toBe( [] );
} );

it( 'offers the channels and locales in use as filter options', function (): void {
    NotificationTemplate::factory()->create( [ 'key' => 'test.welcome', 'channel' => 'sms', 'locale' => 'de', 'subject' => null ] );

    $page = notificationsPage();

    expect( array_column( $page['channelOptions'], 'label', 'value' ) )->toMatchArray( [ 'mail' => 'Email', 'sms' => 'SMS' ] )
        ->and( array_column( $page['localeOptions'], 'value' ) )->toContain( 'de' );
} );

it( 'is denied without notificationTemplate.viewAny', function (): void {
    Gate::define( 'ecommerce.notificationTemplate.viewAny', static fn (): bool => false );
    grantAbilities( [ 'order.viewAny' ] );

    $this->get( route( 'artisanpack.ecommerce.admin.notifications.index' ) )->assertForbidden();
} );

it( 'seeds the catalog once per deploy, not on every page view', function (): void {
    $service = Mockery::spy( app( NotificationTemplateService::class ) );
    app()->instance( NotificationTemplateService::class, $service );

    $this->get( route( 'artisanpack.ecommerce.admin.notifications.index' ) )->assertOk();
    $this->get( route( 'artisanpack.ecommerce.admin.notifications.index' ) )->assertOk();

    $service->shouldHaveReceived( 'sync' )->once();
} );

it( 'seeds the catalog from the install command', function (): void {
    expect( NotificationTemplate::query()->count() )->toBe( 0 );

    $this->artisan( 'ecommerce-admin-inertia:install', [ '--stack' => 'react' ] )->assertSuccessful();

    expect( NotificationTemplate::query()->count() )->toBeGreaterThan( 0 );

    Illuminate\Support\Facades\File::delete( config_path( 'artisanpack/ecommerce-admin-inertia.php' ) );
} );

it( 'keeps a catalog row at Never until its copy differs from the shipped default', function (): void {
    Carbon::setTestNow( '2026-11-01 10:00:00' );
    app( NotificationTemplateService::class )->sync();
    $template   = NotificationTemplate::query()->where( 'key', NotificationCatalog::ORDER_CONFIRMATION )->firstOrFail();
    $definition = $template->definition();

    Carbon::setTestNow( '2026-11-12 10:00:00' );
    $template->forceFill( [ 'variables' => [], 'is_active' => false ] )->save();

    expect( NotificationTemplatesPresenter::wasEdited( $template->fresh() ) )->toBeFalse();

    $template->update( [ 'body' => $definition->defaultBody( $template->locale ) . "\n<p>Thanks!</p>" ] );

    expect( NotificationTemplatesPresenter::wasEdited( $template->fresh() ) )->toBeTrue();

    $template->update( [ 'body' => str_replace( "\n", "\r\n", $definition->defaultBody( $template->locale ) ) ] );
    Carbon::setTestNow();

    expect( NotificationTemplatesPresenter::wasEdited( $template->fresh() ) )->toBeFalse();
} );

it( 'reads Unknown for edited catalog copy with no saved time', function (): void {
    app( NotificationTemplateService::class )->sync();
    $template = NotificationTemplate::query()->where( 'key', NotificationCatalog::ORDER_CONFIRMATION )->firstOrFail();

    NotificationTemplate::query()->whereKey( $template->id )->toBase()->update( [ 'body' => '<p>Custom</p>', 'updated_at' => null ] );

    $row = collect( notificationGroup( notificationsPage(), NotificationCatalog::ORDER_CONFIRMATION )['templates'] )->firstWhere( 'id', $template->id );

    expect( $row['lastEdited'] )->toBe( [ 'state' => 'unknown', 'iso' => null, 'label' => 'Unknown' ] );
} );

it( 'shows Never for a row not saved since it was created, and the date once edited', function (): void {
    Carbon::setTestNow( '2026-11-01 10:00:00' );
    NotificationTemplate::factory()->create( [ 'key' => 'test.untouched' ] );
    $edited = NotificationTemplate::factory()->create( [ 'key' => 'test.edited' ] );

    Carbon::setTestNow( '2026-11-12 10:00:00' );
    $edited->update( [ 'subject' => 'Changed' ] );
    Carbon::setTestNow();

    $page = notificationsPage();

    expect( notificationGroup( $page, 'test.untouched' )['templates'][0]['lastEdited']['state'] )->toBe( 'never' )
        ->and( notificationGroup( $page, 'test.edited' )['templates'][0]['lastEdited'] )->toMatchArray( [
            'state' => 'edited',
            'iso'   => $edited->fresh()->updated_at->toIso8601String(),
        ] );
} );

it( 'gives each edit link a name that includes the channel and language', function (): void {
    NotificationTemplate::factory()->create( [ 'key' => 'test.welcome', 'channel' => 'mail', 'locale' => 'en' ] );
    NotificationTemplate::factory()->create( [ 'key' => 'test.welcome', 'channel' => 'sms', 'locale' => 'en' ] );

    $labels = array_column( notificationGroup( notificationsPage(), 'test.welcome' )['templates'], 'editLabel' );

    expect( $labels )->toBe( [ 'Edit Test.welcome (Email, English (en))', 'Edit Test.welcome (SMS, English (en))' ] );
} );

it( 'reports no templates when none exist', function (): void {
    notificationsPage();
    NotificationTemplate::query()->delete();

    expect( notificationsPage() )->toMatchArray( [ 'total' => 0, 'groups' => [] ] );
} );
