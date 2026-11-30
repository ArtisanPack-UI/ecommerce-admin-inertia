<?php

declare( strict_types=1 );

use ArtisanPackUI\Ecommerce\Mail\NotificationTemplateMail;
use ArtisanPackUI\Ecommerce\Models\NotificationTemplate;
use ArtisanPackUI\Ecommerce\Notifications\NotificationCatalog;
use ArtisanPackUI\Ecommerce\Services\NotificationTemplateService;
use ArtisanPackUI\EcommerceAdminInertia\Notifications\TemplateEditor;
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\Facades\Mail;
use Illuminate\Support\Facades\RateLimiter;
use Inertia\Testing\AssertableInertia as Assert;

beforeEach( function (): void {
    grantAbilities( [ 'notificationTemplate.viewAny', 'notificationTemplate.view', 'notificationTemplate.update' ] );
    $this->user = makeUser( [ 'email' => 'admin@example.test' ] );
    $this->actingAs( $this->user );
} );

afterEach( function (): void {
    RateLimiter::clear( TemplateEditor::PREVIEW_LIMITER . $this->user->id );
    RateLimiter::clear( TemplateEditor::TEST_LIMITER . $this->user->id );
} );

/**
 * A synced catalog row.
 *
 * @param  string  $key  The template key.
 *
 * @return NotificationTemplate
 */
function catalogTemplate( string $key = NotificationCatalog::ORDER_CONFIRMATION ): NotificationTemplate
{
    app( NotificationTemplateService::class )->sync();

    return NotificationTemplate::query()->where( 'key', $key )->firstOrFail();
}

/**
 * A template editor route.
 *
 * @param  string                $name        The route name after `notifications.`.
 * @param  NotificationTemplate  $template    The template.
 *
 * @return string
 */
function notificationRoute( string $name, NotificationTemplate $template ): string
{
    return route( 'artisanpack.ecommerce.admin.notifications.' . $name, [ 'template' => $template->id ] );
}

/**
 * The editor's props.
 *
 * @param  NotificationTemplate  $template  The template.
 *
 * @return array<string, mixed>
 */
function notificationEditor( NotificationTemplate $template ): array
{
    return pageProps( test()->get( notificationRoute( 'edit', $template ) )->assertOk() );
}

/**
 * The preview of unsaved sources (JSON).
 *
 * @param  NotificationTemplate   $template  The template.
 * @param  array<string, string>  $sources   The sources, over the stored copy.
 *
 * @return array<string, mixed>
 */
function notificationPreview( NotificationTemplate $template, array $sources ): array
{
    return test()->postJson( notificationRoute( 'preview', $template ), $sources + notificationSources( $template ) )->assertOk()->json();
}

/**
 * A template's stored sources, as the editor posts them.
 *
 * @param  NotificationTemplate  $template  The template.
 *
 * @return array<string, string>
 */
function notificationSources( NotificationTemplate $template ): array
{
    return ArtisanPackUI\EcommerceAdminInertia\Inertia\Presenters\Notifications\NotificationTemplatesPresenter::form( $template->fresh() );
}

it( 'renders the editor with a preview', function (): void {
    $template = NotificationTemplate::factory()->create();

    $this->get( notificationRoute( 'edit', $template ) )
        ->assertOk()
        ->assertInertia( fn ( Assert $page ) => $page->component( 'EcommerceAdmin/Notifications/Edit' )->etc() );

    $page = notificationEditor( $template );

    expect( $page['form']['subject'] )->toBe( 'Order {{ Order.number }}' )
        ->and( $page['preview']['subject'] )->toBe( 'Order A1B2C3D4' )
        ->and( $page['preview']['errors'] )->toBe( [] )
        ->and( $page['isHtml'] )->toBeTrue()
        ->and( $page['canUpdate'] )->toBeTrue()
        ->and( array_column( $page['variables'], 'path' ) )->toContain( 'Order.customer.name' )
        ->and( $page['urls']['preview'] )->toBe( notificationRoute( 'preview', $template ) );
} );

it( 'is denied without notificationTemplate.view', function (): void {
    $template = NotificationTemplate::factory()->create();
    Gate::define( 'ecommerce.notificationTemplate.view', static fn (): bool => false );

    $this->get( notificationRoute( 'edit', $template ) )->assertForbidden();
} );

it( 'is denied, not told a template is missing, without notificationTemplate.viewAny', function (): void {
    grantAbilities( [ 'order.viewAny' ] );
    Gate::define( 'ecommerce.notificationTemplate.viewAny', static fn (): bool => false );

    $this->get( route( 'artisanpack.ecommerce.admin.notifications.edit', [ 'template' => 9999 ] ) )->assertForbidden();
    $this->put( route( 'artisanpack.ecommerce.admin.notifications.update', [ 'template' => 9999 ] ), [] )->assertForbidden();
} );

it( 'returns not found for a missing template', function (): void {
    $this->get( route( 'artisanpack.ecommerce.admin.notifications.edit', [ 'template' => 9999 ] ) )->assertNotFound();
} );

it( 'returns not found when the template is deleted mid-session', function (): void {
    $template = NotificationTemplate::factory()->create();
    $sources  = notificationSources( $template );

    $template->delete();

    $this->put( notificationRoute( 'update', $template ), $sources )->assertNotFound();
} );

it( 'previews unsaved sources and saves', function (): void {
    $template = NotificationTemplate::factory()->create();

    expect( notificationPreview( $template, [ 'subject' => 'Thanks, {{ Order.customer.name }}' ] )['subject'] )->toBe( 'Thanks, Ada' );

    $sources = [
        'subject'      => 'Thanks, {{ Order.customer.name }}',
        'preview_json' => '{"Order": {"number": "X1", "customer": {"name": "Grace"}}}',
    ];

    expect( notificationPreview( $template, $sources )['subject'] )->toBe( 'Thanks, Grace' );

    $this->from( notificationRoute( 'edit', $template ) )
        ->put( notificationRoute( 'update', $template ), $sources + notificationSources( $template ) )
        ->assertRedirect( notificationRoute( 'edit', $template ) )
        ->assertSessionHasNoErrors();

    $template->refresh();

    expect( $template->subject )->toBe( 'Thanks, {{ Order.customer.name }}' )
        ->and( $template->preview_data['Order']['customer']['name'] )->toBe( 'Grace' )
        ->and( queuedToasts() )->toContain( 'Template saved.' );
} );

it( 'shows an undeclared variable with its line and blocks the save', function (): void {
    $template = NotificationTemplate::factory()->create();
    $body     = "<p>Hi</p>\n<p>{{ Order.custmer.name }}</p>";
    $preview  = notificationPreview( $template, [ 'body' => $body ] );

    expect( $preview['errors'] )->toHaveCount( 1 )
        ->and( $preview['errors'][0] )->toMatchArray( [ 'field' => 'body', 'line' => 2 ] )
        ->and( $preview['errors'][0]['message'] )->toContain( 'Line 2' )
        ->and( $preview['diagnostics']['body'][0] )->toMatchArray( [ 'line' => 2, 'severity' => 'error' ] )
        ->and( $preview['subject'] )->toBeNull();

    $this->put( notificationRoute( 'update', $template ), [ 'body' => $body ] + notificationSources( $template ) )
        ->assertSessionHasErrors( [ 'body' ] );

    expect( $template->refresh()->body )->toBe( '<p>Hello {{ Order.customer.name }}</p>' )
        ->and( queuedToasts() )->toContain( 'The template was not saved.' );
} );

it( 'lists every template error of a failed save, not only the first in each field', function (): void {
    $template = NotificationTemplate::factory()->create();

    $this->from( notificationRoute( 'edit', $template ) )
        ->put( notificationRoute( 'update', $template ), [ 'body' => "<p>{{ Order.aaa }}</p>\n<p>{{ Order.bbb }}</p>" ] + notificationSources( $template ) );

    $saveErrors = notificationEditor( $template )['saveErrors'];

    expect( $saveErrors )->toHaveCount( 2 )
        ->and( array_column( $saveErrors, 'line' ) )->toBe( [ 1, 2 ] );

    expect( notificationEditor( $template )['saveErrors'] )->toBe( [] );
} );

it( 'reports a sandbox error inline', function (): void {
    $template = NotificationTemplate::factory()->create();

    expect( notificationPreview( $template, [ 'body' => '{{ include("secret.twig") }}' ] )['errors'][0]['field'] )->toBe( 'body' );

    $this->put( notificationRoute( 'update', $template ), [ 'body' => '{{ include("secret.twig") }}' ] + notificationSources( $template ) )
        ->assertSessionHasErrors( [ 'body' ] );

    expect( $template->refresh()->body )->toBe( '<p>Hello {{ Order.customer.name }}</p>' );
} );

it( 'rejects preview data that is not a JSON object', function ( string $json ): void {
    $template = NotificationTemplate::factory()->create();

    expect( notificationPreview( $template, [ 'preview_json' => $json ] )['errors'][0] )
        ->toMatchArray( [ 'field' => 'preview_json', 'message' => 'The preview data must be a JSON object.' ] );

    $this->put( notificationRoute( 'update', $template ), [ 'preview_json' => $json ] + notificationSources( $template ) )
        ->assertSessionHasErrors( [ 'preview_json' ] );
} )->with( [ 'broken' => '{"Order": ', 'list' => '[1, 2]', 'empty list' => '[]', 'scalar' => '"text"' ] );

it( 'accepts any JSON object as preview data, even one with numeric keys', function (): void {
    expect( TemplateEditor::previewData( '{"0": "x"}' ) )->toBe( [ 0 => 'x' ] )
        ->and( TemplateEditor::previewData( '{}' ) )->toBe( [] )
        ->and( TemplateEditor::previewData( '  ' ) )->toBe( [] );
} );

it( 'saves empty preview data as an empty object', function (): void {
    $template = NotificationTemplate::factory()->create();

    $this->put( notificationRoute( 'update', $template ), [ 'preview_json' => '' ] + notificationSources( $template ) )
        ->assertSessionHasNoErrors();

    expect( $template->refresh()->preview_data )->toBe( [] );
} );

it( 'requires a body', function (): void {
    $template = NotificationTemplate::factory()->create();

    $this->put( notificationRoute( 'update', $template ), [ 'body' => '' ] + notificationSources( $template ) )
        ->assertSessionHasErrors( [ 'body' => 'The body field is required.' ] );
} );

it( 'caps the sources and preview data before rendering', function ( string $field, string $value ): void {
    $template = NotificationTemplate::factory()->create();
    $errors   = notificationPreview( $template, [ $field => $value ] )['errors'];

    expect( $errors )->toHaveCount( 1 )
        ->and( $errors[0]['field'] )->toBe( $field );

    $this->put( notificationRoute( 'update', $template ), [ $field => $value ] + notificationSources( $template ) )
        ->assertSessionHasErrors( [ $field ] );

    expect( $template->refresh()->body )->not->toBe( $value );
} )->with( [
    'long subject'     => [ 'subject', str_repeat( 'a', TemplateEditor::MAX_SUBJECT + 1 ) ],
    'long body'        => [ 'body', str_repeat( 'a', TemplateEditor::MAX_BODY + 1 ) ],
    'large preview'    => [ 'preview_json', '{"Pad": "' . str_repeat( 'a', TemplateEditor::MAX_PREVIEW_BYTES ) . '"}' ],
    'long nested list' => [ 'preview_json', '{"Order": {"items": [' . implode( ',', array_fill( 0, TemplateEditor::MAX_PREVIEW_ITEMS + 1, '0' ) ) . ']}}' ],
] );

it( 'caps the body source at the engine API limit of 100000 characters', function (): void {
    expect( TemplateEditor::MAX_BODY )->toBe( 100000 );
} );

it( 'resets to the default copy', function (): void {
    $template = catalogTemplate();
    app( NotificationTemplateService::class )->update( $template, [ 'subject' => 'Custom', 'body' => '<p>Custom</p>' ] );
    $default = $template->definition();

    expect( notificationEditor( $template )['hasDefault'] )->toBeTrue();

    $this->post( notificationRoute( 'reset', $template ) )->assertRedirect();

    expect( $template->refresh() )
        ->subject->toBe( $default->defaultSubject() )
        ->body->toBe( $default->defaultBody() )
        ->and( queuedToasts() )->toContain( 'Template reset to the default copy.' );
} );

it( 'resets a translation to the default copy in its own locale', function (): void {
    $english = catalogTemplate();
    $german  = $english->replicate();
    $german->fill( [ 'locale' => 'de', 'subject' => 'Eigener Betreff', 'body' => '<p>Eigener Text</p>' ] )->save();

    $default = $german->definition();

    $this->post( notificationRoute( 'reset', $german ) )->assertRedirect();

    expect( $german->refresh() )
        ->subject->toBe( $default->defaultSubject( 'de' ) )
        ->body->toBe( $default->defaultBody( 'de' ) )
        ->and( $default->defaultSubject( 'de' ) )->not->toBe( $default->defaultSubject( 'en' ) );
} );

it( 'has no reset for a template without a default', function (): void {
    $template = NotificationTemplate::factory()->create();

    expect( notificationEditor( $template )['hasDefault'] )->toBeFalse();

    $this->post( notificationRoute( 'reset', $template ) )->assertRedirect();

    expect( queuedToasts() )->toContain( 'This template has no default copy.' )
        ->and( $template->refresh()->body )->toBe( '<p>Hello {{ Order.customer.name }}</p>' );
} );

it( 'adds a translation copied from the current one and opens it', function (): void {
    $template = NotificationTemplate::factory()->create( [ 'key' => 'test.welcome' ] );

    expect( array_column( notificationEditor( $template )['newLocales'], 'value' ) )->toContain( 'de' )->not->toContain( 'en' );

    $response = $this->post( notificationRoute( 'translations.store', $template ), [ 'locale' => 'de' ] );

    $copy = NotificationTemplate::query()->where( 'key', 'test.welcome' )->where( 'locale', 'de' )->firstOrFail();

    $response->assertRedirect( notificationRoute( 'edit', $copy ) );

    expect( $copy->body )->toBe( $template->body );
} );

it( 'refuses a translation that already exists', function (): void {
    $template = NotificationTemplate::factory()->create( [ 'key' => 'test.welcome' ] );

    $this->post( notificationRoute( 'translations.store', $template ), [ 'locale' => 'en' ] )
        ->assertSessionHasErrors( [ 'locale' => 'Choose a language this template is not translated into yet.' ] );
} );

it( 'lets hosts add translation locales with the locales filter', function (): void {
    $template = NotificationTemplate::factory()->create( [ 'key' => 'test.welcome' ] );

    addFilter( TemplateEditor::LOCALES_FILTER, static fn ( array $locales ): array => [ ...$locales, 'pt_BR', 'not a locale' ] );

    $locales = array_column( notificationEditor( $template )['newLocales'], 'value' );

    removeAllFilters( TemplateEditor::LOCALES_FILTER );

    expect( $locales )->toContain( 'pt_BR' )->not->toContain( 'not a locale' );
} );

it( 'links each translation of the template', function (): void {
    $template = NotificationTemplate::factory()->create( [ 'key' => 'test.welcome' ] );
    $german   = NotificationTemplate::factory()->create( [ 'key' => 'test.welcome', 'locale' => 'de' ] );

    $translations = notificationEditor( $template )['translations'];

    expect( array_column( $translations, 'url', 'locale' ) )->toBe( [
        'de' => notificationRoute( 'edit', $german ),
        'en' => notificationRoute( 'edit', $template ),
    ] )
        ->and( array_column( $translations, 'current', 'locale' ) )->toBe( [ 'de' => false, 'en' => true ] );
} );

it( 'turns the template off and on', function (): void {
    $template = NotificationTemplate::factory()->create();

    $this->patch( notificationRoute( 'active', $template ), [ 'is_active' => false ] )->assertRedirect();
    expect( $template->refresh()->is_active )->toBeFalse()
        ->and( queuedToasts() )->toContain( 'Template turned off. It will not be sent.' );

    $this->patch( notificationRoute( 'active', $template ), [ 'is_active' => true ] )->assertRedirect();
    expect( $template->refresh()->is_active )->toBeTrue();
} );

it( 'sends the unsaved preview as a test to the signed-in admin', function (): void {
    Mail::fake();
    $template = NotificationTemplate::factory()->create();

    $this->post( notificationRoute( 'test', $template ), [ 'subject' => 'Draft {{ Order.number }}' ] + notificationSources( $template ) )->assertRedirect();

    Mail::assertSent( NotificationTemplateMail::class, static fn ( NotificationTemplateMail $mail ): bool => $mail->hasTo( 'admin@example.test' )
        && '[Test] Draft A1B2C3D4' === $mail->subjectLine
        && str_contains( $mail->htmlBody, 'Hello Ada' ) );

    expect( $template->refresh()->subject )->toBe( 'Order {{ Order.number }}' )
        ->and( queuedToasts() )->toContain( 'Test sent to admin@example.test.' );
} );

it( 'refuses to send a test while the template has errors', function (): void {
    Mail::fake();
    $template = NotificationTemplate::factory()->create();

    $this->post( notificationRoute( 'test', $template ), [ 'body' => '{{ Nope.value }}' ] + notificationSources( $template ) );

    Mail::assertNothingSent();
    expect( queuedToasts() )->toContain( 'The test was not sent.' );
} );

it( 'sends no test for an SMS template', function (): void {
    Mail::fake();
    $template = NotificationTemplate::factory()->create( [ 'channel' => 'sms', 'subject' => null, 'body' => 'Order {{ Order.number }} is confirmed.' ] );

    $this->post( notificationRoute( 'test', $template ), notificationSources( $template ) );

    Mail::assertNothingSent();
    expect( queuedToasts() )->toContain( 'Only email templates can be sent as a test.' );
} );

it( 'limits how many tests can be sent', function (): void {
    Mail::fake();
    $template = NotificationTemplate::factory()->create();

    for ( $i = 0; $i < TemplateEditor::TEST_SENDS_PER_MINUTE + 1; $i++ ) {
        $this->post( notificationRoute( 'test', $template ), notificationSources( $template ) );
    }

    Mail::assertSentCount( TemplateEditor::TEST_SENDS_PER_MINUTE );
    expect( queuedToasts() )->toContain( 'Too many test emails.' );
} );

it( 'reports a failed test send instead of erroring', function (): void {
    $template = NotificationTemplate::factory()->create();
    Mail::shouldReceive( 'to' )->andThrow( new RuntimeException( 'SMTP down' ) );

    $this->post( notificationRoute( 'test', $template ), notificationSources( $template ) )->assertRedirect();

    expect( queuedToasts() )->toContain( 'The test email could not be sent.' );
} );

it( 'refuses every write and the preview without notificationTemplate.update', function (): void {
    $template = NotificationTemplate::factory()->create();
    Gate::define( 'ecommerce.notificationTemplate.update', static fn (): bool => false );
    $sources = notificationSources( $template );

    $page = notificationEditor( $template );

    expect( $page['canUpdate'] )->toBeFalse()
        ->and( $page['newLocales'] )->toBe( [] )
        ->and( $page['preview']['subject'] )->toBe( 'Order A1B2C3D4' );

    $this->postJson( notificationRoute( 'preview', $template ), $sources )->assertForbidden();
    $this->put( notificationRoute( 'update', $template ), $sources )->assertForbidden();
    $this->patch( notificationRoute( 'active', $template ), [ 'is_active' => false ] )->assertForbidden();
    $this->post( notificationRoute( 'reset', $template ) )->assertForbidden();
    $this->post( notificationRoute( 'translations.store', $template ), [ 'locale' => 'de' ] )->assertForbidden();
    $this->post( notificationRoute( 'test', $template ), $sources )->assertForbidden();

    expect( $template->refresh()->is_active )->toBeTrue();
} );

it( 'gives SMS no subject, with how its text splits into messages', function (): void {
    $template = NotificationTemplate::factory()->create( [ 'channel' => 'sms', 'subject' => null, 'body' => 'Order {{ Order.number }} is confirmed.' ] );

    $page = notificationEditor( $template );

    expect( $page )->toMatchArray( [ 'hasSubject' => false, 'isSms' => true, 'isHtml' => false ] )
        ->and( $page['preview']['body'] )->toBe( 'Order A1B2C3D4 is confirmed.' )
        ->and( $page['preview']['sms'] )->toBe( [ 'characters' => 28, 'limit' => 160, 'messages' => 1 ] )
        ->and( notificationPreview( $template, [ 'body' => str_repeat( 'a', 200 ) ] )['sms'] )->toBe( [ 'characters' => 200, 'limit' => 306, 'messages' => 2 ] );
} );

it( 'pauses the preview after too many renders a minute', function (): void {
    $template = NotificationTemplate::factory()->create();

    for ( $i = 0; $i < TemplateEditor::PREVIEWS_PER_MINUTE; $i++ ) {
        RateLimiter::hit( TemplateEditor::PREVIEW_LIMITER . $this->user->id, 60 );
    }

    $preview = notificationPreview( $template, [ 'body' => '<p>Changed</p>' ] );

    expect( $preview['body'] )->toBe( '' )
        ->and( $preview['errors'][0]['message'] )->toContain( 'The preview is paused after too many updates.' );
} );

it( 'refuses to preview a template whose output is too large', function (): void {
    $template = NotificationTemplate::factory()->create();

    $this->partialMock( NotificationTemplateService::class )
        ->shouldReceive( 'preview' )
        ->andReturn( [ 'subject' => 'Order', 'body' => str_repeat( 'x', TemplateEditor::MAX_PREVIEW_OUTPUT + 1 ) ] );

    $preview = notificationPreview( $template, [ 'body' => '<p>{{ Order.number }}</p>' ] );

    expect( $preview['body'] )->toBe( '' )
        ->and( $preview['errors'][0] )->toMatchArray( [ 'field' => 'body' ] )
        ->and( $preview['errors'][0]['message'] )->toContain( 'too long to preview or send' );
} );

it( 'builds insert snippets for list variables', function (): void {
    expect( TemplateEditor::variableSnippets( [ 'Order.number', 'Order.items.*.name', 'Order.tags.*' ] ) )->toBe( [
        [ 'path' => 'Order.number', 'snippet' => '{{ Order.number }}' ],
        [ 'path' => 'Order.items.*.name', 'snippet' => '{% for item in Order.items %}{{ item.name }}{% endfor %}' ],
        [ 'path' => 'Order.tags.*', 'snippet' => '{% for item in Order.tags %}{{ item }}{% endfor %}' ],
    ] );
} );

it( 'nests one loop per list in insert snippets', function (): void {
    expect( TemplateEditor::variableSnippets( [ 'Order.items.*.option_lines.*.label', 'Order.items.*.codes.*' ] ) )->toBe( [
        [ 'path' => 'Order.items.*.option_lines.*.label', 'snippet' => '{% for item in Order.items %}{% for item2 in item.option_lines %}{{ item2.label }}{% endfor %}{% endfor %}' ],
        [ 'path' => 'Order.items.*.codes.*', 'snippet' => '{% for item in Order.items %}{% for item2 in item.codes %}{{ item2 }}{% endfor %}{% endfor %}' ],
    ] );
} );

it( 'splits SMS text into GSM and UCS-2 messages', function ( string $text, array $expected ): void {
    expect( TemplateEditor::smsSegments( $text ) )->toBe( $expected );
} )->with( [
    'empty'           => [ '', [ 'characters' => 0, 'limit' => 160, 'messages' => 1 ] ],
    'one message'     => [ str_repeat( 'a', 160 ), [ 'characters' => 160, 'limit' => 160, 'messages' => 1 ] ],
    'two messages'    => [ str_repeat( 'a', 161 ), [ 'characters' => 161, 'limit' => 306, 'messages' => 2 ] ],
    'extension chars' => [ '€[]', [ 'characters' => 6, 'limit' => 160, 'messages' => 1 ] ],
    'unicode'         => [ 'Hello 👋', [ 'characters' => 8, 'limit' => 70, 'messages' => 1 ] ],
    'long unicode'    => [ str_repeat( 'é', 150 ) . 'ж', [ 'characters' => 151, 'limit' => 201, 'messages' => 3 ] ],
    'escape boundary' => [ str_repeat( '^', 153 ), [ 'characters' => 306, 'limit' => 459, 'messages' => 3 ] ],
    'emoji boundary'  => [ str_repeat( 'a', 66 ) . str_repeat( '👋', 34 ), [ 'characters' => 134, 'limit' => 201, 'messages' => 3 ] ],
] );

it( 'reads the line from a template error message', function ( string $message, ?int $line ): void {
    expect( TemplateEditor::errorLine( $message ) )->toBe( $line );
} )->with( [
    'twig error'          => [ 'Line 9: Unexpected token.', 9 ],
    'undeclared variable' => [ 'Line 2: "Order.x" is not an available variable for this template.', 2 ],
    'no line'             => [ 'The range operator (..) is not allowed in notification templates.', null ],
] );

it( 'builds diagnostics only for errors with a line in the field', function (): void {
    $errors = [
        [ 'field' => 'body', 'message' => 'Line 3: Oops.', 'line' => 3 ],
        [ 'field' => 'body', 'message' => 'No line.', 'line' => null ],
        [ 'field' => 'subject', 'message' => 'Line 1: Subject.', 'line' => 1 ],
    ];

    expect( TemplateEditor::diagnosticsFor( $errors, 'body' ) )->toBe( [
        [ 'line' => 3, 'message' => 'Line 3: Oops.', 'severity' => 'error' ],
    ] );
} );
