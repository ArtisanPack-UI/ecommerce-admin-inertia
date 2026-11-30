<?php

declare( strict_types=1 );

use ArtisanPackUI\Ecommerce\Contracts\KanbanAutomationTrigger;
use ArtisanPackUI\Ecommerce\Models\KanbanAutomation;
use ArtisanPackUI\Ecommerce\Models\KanbanBoard;
use ArtisanPackUI\Ecommerce\Models\KanbanColumn;
use ArtisanPackUI\Ecommerce\Models\Order;
use ArtisanPackUI\Ecommerce\Registries\KanbanAutomationRegistry;
use ArtisanPackUI\Ecommerce\Webhooks\WebhookUrlGuard;
use Illuminate\Queue\CallQueuedClosure;
use Illuminate\Support\Facades\Gate;

require_once __DIR__ . '/helpers.php';

beforeEach( function (): void {
    // Hosts resolve to a public address unless they are IP literals.
    WebhookUrlGuard::resolveUsing( static fn ( string $host ): array => [ '93.184.216.34' ] );
    grantAbilities( [ 'kanbanBoard.viewAny', 'kanbanBoard.view', 'kanbanBoard.update', 'product.viewAny' ] );
    $this->actingAs( makeUser() );

    $this->board   = KanbanBoard::factory()->create();
    $this->packing = KanbanColumn::factory()->create( [
        'board_id'       => $this->board->id,
        'substatus_id'   => substatusId( 'in-progress' ),
        'label_override' => 'Packing',
        'position'       => 0,
    ] );
    $this->shipped = KanbanColumn::factory()->create( [
        'board_id'       => $this->board->id,
        'substatus_id'   => substatusId( 'completed' ),
        'label_override' => 'Shipped',
        'position'       => 1,
    ] );
} );

afterEach( function (): void {
    WebhookUrlGuard::resolveUsing( null );
} );

/**
 * An automation route's URL on the test board.
 *
 * @param  string                $name        Route name after `kanban-boards.automations.`.
 * @param  array<string, mixed>  $parameters  Route parameters besides the board.
 *
 * @return string
 */
function automationRoute( string $name, array $parameters = [] ): string
{
    return kanbanRoute( 'automations.' . $name, [ 'board' => test()->board->id ] + $parameters );
}

/**
 * The test board's automations section.
 *
 * @param  array<string, mixed>  $query  Query parameters.
 *
 * @return array<string, mixed>
 */
function automationsSection( array $query = [] ): array
{
    return kanbanBoardPage( test()->board, $query )['automations'];
}

/**
 * A valid automation form.
 *
 * @param  array<string, mixed>  $overrides  Overrides.
 *
 * @return array<string, mixed>
 */
function automationForm( array $overrides = [] ): array
{
    return $overrides + [
        'from_column_id' => '',
        'to_column_id'   => test()->shipped->id,
        'trigger_key'    => 'webhook',
        'config'         => [ 'url' => 'https://example.test/hook', 'secret' => '' ],
        'is_active'      => true,
        'rules'          => [ 'conditions' => [] ],
    ];
}

/**
 * A webhook automation on the test board, from Packing to Shipped.
 *
 * @param  array<string, mixed>  $config  The trigger settings.
 *
 * @return KanbanAutomation
 */
function webhookAutomation( array $config = [ 'url' => 'https://example.test/hook', 'secret' => 's3cret' ] ): KanbanAutomation
{
    return KanbanAutomation::factory()->create( [
        'board_id'       => test()->board->id,
        'from_column_id' => test()->packing->id,
        'to_column_id'   => test()->shipped->id,
        'trigger_key'    => 'webhook',
        'trigger_config' => $config,
    ] );
}

it( 'lists the automations with their trigger and conditions', function (): void {
    KanbanAutomation::factory()->create( [
        'board_id'       => $this->board->id,
        'from_column_id' => null,
        'to_column_id'   => $this->shipped->id,
        'trigger_key'    => 'send-email',
        'trigger_config' => [ 'to' => [ 'customer' ], 'subject' => 'Shipped', 'body' => '' ],
        'conditions'     => [ [ 'type' => 'customer-first-order', 'config' => [] ] ],
        'is_active'      => false,
    ] );

    $section = automationsSection();

    expect( $section['automations'][0] )->toMatchArray( [
        'from'       => 'Any column',
        'to'         => 'Shipped',
        'trigger'    => 'Send an email',
        'name'       => 'Any column to Shipped: Send an email',
        'conditions' => 'Orders match when it is the customer\'s first order.',
        'active'     => false,
    ] )
        ->and( $section['hasColumns'] )->toBeTrue()
        ->and( array_column( $section['columnOptions'], 'label' ) )->toBe( [ 'Packing', 'Shipped' ] )
        ->and( array_column( $section['triggerOptions'], 'value' ) )->toContain( 'webhook', 'send-email' );
} );

it( 'says when the board has no columns yet', function (): void {
    $this->board = KanbanBoard::factory()->create();

    expect( automationsSection() )->toMatchArray( [ 'hasColumns' => false, 'automations' => [], 'columnOptions' => [] ] );
} );

it( 'refuses writes without kanbanBoard.update', function (): void {
    $automation = webhookAutomation();
    Gate::define( 'ecommerce.kanbanBoard.update', static fn (): bool => false );

    $section = automationsSection();

    expect( $section['canUpdate'] )->toBeFalse()
        ->and( $section['urls'] )->toMatchArray( [ 'store' => null, 'config' => null ] )
        ->and( $section['automations'][0]['urls'] )->toBe( [ 'update' => null, 'toggle' => null, 'delete' => null ] );

    $this->post( automationRoute( 'store' ), automationForm() )->assertForbidden();
    $this->put( automationRoute( 'update', [ 'automation' => $automation->id ] ), automationForm() )->assertForbidden();
    $this->post( automationRoute( 'toggle', [ 'automation' => $automation->id ] ) )->assertForbidden();
    $this->getJson( automationRoute( 'deletion', [ 'automation' => $automation->id ] ) )->assertForbidden();
    $this->getJson( automationRoute( 'config', [ 'key' => 'webhook' ] ) )->assertForbidden();
} );

it( 'emails the customer when a card reaches Shipped, for first orders only', function (): void {
    $this->post( automationRoute( 'store' ), automationForm( [
        'trigger_key' => 'send-email',
        'config'      => [ 'to' => [ 'customer' ], 'subject' => 'Your order shipped', 'body' => '' ],
        'rules'       => [ 'conditions' => [ [ 'type' => 'customer-first-order', 'config' => [] ] ] ],
    ] ) )->assertSessionHasNoErrors()->assertRedirect();

    $automation = KanbanAutomation::query()->where( 'board_id', $this->board->id )->sole();

    expect( $automation )
        ->from_column_id->toBeNull()
        ->to_column_id->toBe( $this->shipped->id )
        ->trigger_key->toBe( 'send-email' )
        ->is_active->toBeTrue()
        ->conditions->toBe( [ [ 'type' => 'customer-first-order', 'config' => [] ] ] )
        ->and( $automation->trigger_config['to'] )->toBe( [ 'customer' ] )
        ->and( $automation->trigger_config['subject'] )->toBe( 'Your order shipped' )
        ->and( queuedToasts() )->toContain( 'Automation saved.' );
} );

it( 'saves a dispatch-job trigger when jobs are configured', function (): void {
    config()->set( 'artisanpack.ecommerce.kanban.dispatchable_jobs', [ CallQueuedClosure::class ] );

    $this->post( automationRoute( 'store' ), automationForm( [
        'trigger_key' => 'dispatch-job',
        'config'      => [ 'job' => CallQueuedClosure::class ],
    ] ) )->assertSessionHasNoErrors();

    expect( KanbanAutomation::query()->sole()->trigger_config )->toBe( [ 'job' => CallQueuedClosure::class ] );
} );

it( 'never sends a stored signing secret', function (): void {
    $automation = webhookAutomation();

    $row = automationsSection()['automations'][0];

    expect( $row['secretIsSet'] )->toBeTrue()
        ->and( $row['configForm']['values']['secret'] )->toBe( '' )
        ->and( $row['form'] )->toMatchArray( [ 'from_column_id' => $this->packing->id, 'to_column_id' => $this->shipped->id, 'trigger_key' => 'webhook' ] )
        ->and( json_encode( automationsSection() ) )->not->toContain( 's3cret' )
        ->and( $automation->exists )->toBeTrue();
} );

it( 'edits an automation and keeps, replaces or removes its signing secret', function (): void {
    $automation = webhookAutomation();
    $url        = automationRoute( 'update', [ 'automation' => $automation->id ] );
    $form       = automationForm( [ 'from_column_id' => $this->packing->id ] );

    $this->put( $url, [ 'config' => [ 'url' => 'https://example.test/new', 'secret' => '' ] ] + $form )->assertSessionHasNoErrors();

    expect( $automation->fresh()->trigger_config )->toBe( [ 'url' => 'https://example.test/new', 'secret' => 's3cret' ] );

    $this->put( $url, [ 'config' => [ 'url' => 'https://example.test/new', 'secret' => 'rotated' ] ] + $form )->assertSessionHasNoErrors();

    expect( $automation->fresh()->trigger_config['secret'] )->toBe( 'rotated' );

    $this->put( $url, [ 'clear_secret' => true ] + $form )->assertSessionHasNoErrors();

    expect( $automation->fresh()->trigger_config )->not->toHaveKey( 'secret' );
} );

it( 'never flashes a typed signing secret into the session when a save fails', function ( array $invalid, string $field ): void {
    $form = automationForm( $invalid );

    $form['config']['secret'] = 'typed-secret';

    $this->post( automationRoute( 'store' ), $form )->assertSessionHasErrors( $field );

    expect( session()->getOldInput( 'config.secret' ) )->toBeNull()
        ->and( session()->getOldInput( 'config.url' ) )->toBe( $form['config']['url'] );
} )->with( [
    'the request rules'      => [ [ 'to_column_id' => '' ], 'to_column_id' ],
    'the trigger settings'   => [ [ 'config' => [ 'url' => 'not a url', 'secret' => '' ] ], 'config.url' ],
] );

it( 'never flashes trigger settings posted as JSON text when a save fails', function ( array $invalid ): void {
    app( KanbanAutomationRegistry::class )->register( 'json-trigger', new class implements KanbanAutomationTrigger {
        public function key(): string
        {
            return 'json-trigger';
        }

        public function label(): string
        {
            return 'JSON trigger';
        }

        public function fire( Order $order, KanbanAutomation $automation, array $config ): void
        {
        }
    } );

    $this->post( automationRoute( 'store' ), automationForm( [ 'trigger_key' => 'json-trigger', 'config' => '{"secret":"typed-secret"}' ] + $invalid ) )
        ->assertSessionHasErrors();

    expect( session()->getOldInput( 'config' ) )->toBeNull()
        ->and( session()->getOldInput( 'trigger_key' ) )->toBe( 'json-trigger' );
} )->with( [
    'the request rules' => [ [ 'to_column_id' => '' ] ],
    'the conditions'    => [ [ 'rules' => [ 'conditions' => [ [ 'type' => 'nope', 'config' => [] ] ] ] ] ],
] );

it( 'keeps the stored secret only while the trigger stays the same', function (): void {
    $automation = webhookAutomation();

    $this->getJson( automationRoute( 'config', [ 'key' => 'send-email', 'automation' => $automation->id ] ) )
        ->assertOk()
        ->assertJsonPath( 'secretIsSet', false )
        ->assertJsonPath( 'configForm.entry', 'send-email' );

    $this->getJson( automationRoute( 'config', [ 'key' => 'webhook', 'automation' => $automation->id ] ) )
        ->assertJsonPath( 'secretIsSet', true )
        ->assertJsonPath( 'configForm.values.secret', '' )
        ->assertJsonPath( 'configForm.values.url', 'https://example.test/hook' );

    $this->getJson( automationRoute( 'config', [ 'key' => 'webhook' ] ) )
        ->assertJsonPath( 'secretIsSet', false )
        ->assertJsonPath( 'configForm.values.url', null );

    $this->getJson( automationRoute( 'config', [ 'key' => 'nope' ] ) )->assertExactJson( [ 'configForm' => null, 'secretIsSet' => false ] );
} );

it( 'renders the webhook signing secret as a password field (L-S12)', function (): void {
    $fields = $this->getJson( automationRoute( 'config', [ 'key' => 'webhook' ] ) )->json( 'configForm.fields' );
    $secret = collect( $fields )->firstWhere( 'name', 'secret' );

    expect( $secret )->toMatchArray( [ 'type' => 'text', 'sensitive' => true ] );
} );

it( 'validates the automation', function (): void {
    $this->post( automationRoute( 'store' ), automationForm( [ 'to_column_id' => '', 'trigger_key' => '' ] ) )
        ->assertSessionHasErrors( [ 'to_column_id', 'trigger_key' ] );

    $this->post( automationRoute( 'store' ), automationForm( [ 'from_column_id' => $this->shipped->id ] ) )
        ->assertSessionHasErrors( [ 'from_column_id' => 'Choose a different column from the one the card moves to.' ] );

    $this->post( automationRoute( 'store' ), automationForm( [ 'from_column_id' => $this->packing->id, 'config' => [ 'url' => 'not a url' ] ] ) )
        ->assertSessionHasErrors( 'config.url' );

    $this->post( automationRoute( 'store' ), automationForm( [ 'rules' => [ 'conditions' => [ [ 'type' => 'day-of-week', 'config' => [] ] ] ] ] ) )
        ->assertSessionHasErrors( 'rules.conditions.0.config.days' );

    expect( KanbanAutomation::query()->count() )->toBe( 0 );
} );

it( 'refuses a column from another board', function (): void {
    $elsewhere = KanbanColumn::factory()->create( [ 'substatus_id' => substatusId( 'completed' ) ] );

    $this->post( automationRoute( 'store' ), automationForm( [ 'to_column_id' => $elsewhere->id ] ) )
        ->assertSessionHasErrors( 'to_column_id' );
} );

it( 'keeps nested conditions until they are replaced', function (): void {
    $tree       = [ 'not' => [ 'type' => 'customer-first-order', 'config' => [] ] ];
    $automation = KanbanAutomation::factory()->create( [
        'board_id'       => $this->board->id,
        'to_column_id'   => $this->shipped->id,
        'trigger_key'    => 'update-order-field',
        'trigger_config' => [ 'field' => 'meta.touched', 'value' => 'yes' ],
        'conditions'     => $tree,
    ] );
    $url  = automationRoute( 'update', [ 'automation' => $automation->id ] );
    $form = automationForm( [ 'trigger_key' => 'update-order-field', 'config' => [ 'field' => 'meta.touched', 'value' => '"yes"' ] ] );

    $row = automationsSection()['automations'][0];

    expect( $row['conditions'] )->toBe( 'Orders match nested conditions.' )
        ->and( $row['complexConditions'] )->toContain( '"not"' );

    $this->put( $url, $form )->assertSessionHasNoErrors();

    expect( $automation->fresh()->conditions )->toBe( $tree );

    $this->put( $url, [ 'replace_complex_conditions' => true ] + $form )->assertSessionHasNoErrors();

    expect( $automation->fresh()->conditions )->toBe( [] );
} );

it( 'switches an automation off and on', function (): void {
    $automation = KanbanAutomation::factory()->create( [ 'board_id' => $this->board->id, 'to_column_id' => $this->shipped->id ] );

    $this->post( automationRoute( 'toggle', [ 'automation' => $automation->id ] ) )->assertRedirect();

    expect( $automation->fresh()->is_active )->toBeFalse()
        ->and( queuedToasts() )->toContain( 'Automation switched off.' );

    $this->post( automationRoute( 'toggle', [ 'automation' => $automation->id ] ) );

    expect( $automation->fresh()->is_active )->toBeTrue();
} );

it( 'deletes an automation after confirmation, once per token', function (): void {
    $automation = webhookAutomation();
    $other      = webhookAutomation();

    $deletion = $this->getJson( automationRoute( 'deletion', [ 'automation' => $automation->id ] ) )->assertOk()->json();

    expect( $deletion )->toMatchArray( [ 'title' => 'Delete this automation?', 'body' => 'Packing to Shipped: Send a webhook. Deleting it cannot be undone.' ] );

    $this->delete( $deletion['url'], [ 'token' => $deletion['token'] ] )->assertRedirect();
    $this->delete( automationRoute( 'destroy', [ 'automation' => $other->id ] ), [ 'token' => $deletion['token'] ] );

    expect( KanbanAutomation::query()->whereKey( $automation->id )->exists() )->toBeFalse()
        ->and( KanbanAutomation::query()->whereKey( $other->id )->exists() )->toBeTrue();
} );

it( 'ignores automations of other boards', function (): void {
    $other = KanbanAutomation::factory()->create();

    $this->post( automationRoute( 'toggle', [ 'automation' => $other->id ] ) )->assertRedirect();
    $this->getJson( automationRoute( 'deletion', [ 'automation' => $other->id ] ) )->assertNotFound();
    $this->put( automationRoute( 'update', [ 'automation' => $other->id ] ), automationForm() )->assertRedirect();

    expect( $other->fresh()->is_active )->toBeTrue()
        ->and( queuedToasts() )->toContain( 'This automation was deleted.' );
} );

it( 'refuses a webhook trigger URL that points at a private address', function ( string $url ): void {
    config()->set( 'artisanpack.ecommerce.webhooks.allow_insecure_urls', true );

    $this->post( automationRoute( 'store' ), automationForm( [ 'config' => [ 'url' => $url ] ] ) )->assertSessionHasErrors( 'config.url' );

    expect( KanbanAutomation::query()->count() )->toBe( 0 );
} )->with( [ 'loopback' => 'http://127.0.0.1/', 'metadata' => 'http://169.254.169.254/latest' ] );

it( 'refuses a plain-http webhook trigger URL unless insecure URLs are allowed', function (): void {
    $this->post( automationRoute( 'store' ), automationForm( [ 'config' => [ 'url' => 'http://hooks.example.test/' ] ] ) )->assertSessionHasErrors( 'config.url' );
} );

it( 'opens the add drawer from an ?automation=new link', function (): void {
    expect( automationsSection( [ 'automation' => 'new' ] )['open'] )->toBe( 'new' );
} );

it( 'opens an automation\'s edit drawer from an ?automation={id} link', function (): void {
    $automation = webhookAutomation();

    expect( automationsSection( [ 'automation' => (string) $automation->id ] )['open'] )->toBe( $automation->id );
} );

it( 'ignores ?automation= links it cannot act on', function ( Closure $value ): void {
    expect( automationsSection( [ 'automation' => $value() ] )['open'] )->toBeNull();
} )->with( [
    'another board\'s automation' => [ static fn (): string => (string) KanbanAutomation::factory()->create()->id ],
    'a missing id'                => [ static fn (): string => '999999' ],
    'an empty value'              => [ static fn (): string => '' ],
    'a zero id'                   => [ static fn (): string => '0' ],
    'a signed id'                 => [ static fn (): string => '-1' ],
    'a word'                      => [ static fn (): string => 'edit' ],
    'an oversized id'             => [ static fn (): string => str_repeat( '9', 40 ) ],
    'an array'                    => [ static fn (): array => [ 'new' ] ],
] );

it( 'opens no drawer from ?automation= links without kanbanBoard.update', function ( string $which ): void {
    Gate::define( 'ecommerce.kanbanBoard.update', static fn (): bool => false );

    $automation = webhookAutomation();

    expect( automationsSection( [ 'automation' => 'new' === $which ? 'new' : (string) $automation->id ] )['open'] )->toBeNull();
} )->with( [ 'new', 'existing' ] );

it( 'opens no add drawer from ?automation=new on a board without columns', function (): void {
    $this->board = KanbanBoard::factory()->create();

    expect( automationsSection( [ 'automation' => 'new' ] )['open'] )->toBeNull();
} );

it( 'refuses tampered trigger settings instead of failing (L-C1)', function (): void {
    app( KanbanAutomationRegistry::class )->register( 'json-trigger', new class implements KanbanAutomationTrigger {
        public function key(): string
        {
            return 'json-trigger';
        }

        public function label(): string
        {
            return 'JSON trigger';
        }

        public function fire( Order $order, KanbanAutomation $automation, array $config ): void
        {
        }
    } );

    $this->post( automationRoute( 'store' ), automationForm( [ 'trigger_key' => 'json-trigger', 'config' => [ 'nested' => [ 'x' ] ] ] ) )
        ->assertSessionHasErrors( 'config' );
    $this->post( automationRoute( 'store' ), automationForm( [ 'trigger_key' => 'json-trigger', 'config' => '[1, 2]' ] ) )
        ->assertSessionHasErrors( 'config' );

    expect( KanbanAutomation::query()->count() )->toBe( 0 );

    $this->post( automationRoute( 'store' ), automationForm( [ 'trigger_key' => 'json-trigger', 'config' => '{"a": 1}' ] ) )
        ->assertSessionHasNoErrors();

    expect( KanbanAutomation::query()->sole()->trigger_config )->toBe( [ 'a' => 1 ] );
} );
