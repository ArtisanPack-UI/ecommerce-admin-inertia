<?php

declare( strict_types=1 );

use ArtisanPackUI\Ecommerce\Contracts\PromotionCondition as PromotionConditionContract;
use ArtisanPackUI\Ecommerce\Models\Cart;
use ArtisanPackUI\Ecommerce\Models\Coupon;
use ArtisanPackUI\Ecommerce\Models\Product;
use ArtisanPackUI\Ecommerce\Models\ProductCategory;
use ArtisanPackUI\Ecommerce\Models\Promotion;
use ArtisanPackUI\Ecommerce\Models\PromotionAction;
use ArtisanPackUI\Ecommerce\Models\PromotionCondition;
use ArtisanPackUI\Ecommerce\Registries\PromotionConditionRegistry;
use ArtisanPackUI\EcommerceAdminInertia\Inertia\Presenters\Promotions\PromotionPresenter;
use ArtisanPackUI\EcommerceAdminInertia\Support\RuleBuilder;
use ArtisanPackUI\EcommerceAdminInertia\Support\RuleSummary;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\Facades\RateLimiter;
use Inertia\Testing\AssertableInertia as Assert;

beforeEach( function (): void {
    grantAbilities( [ 'promotion.viewAny', 'promotion.view', 'promotion.create', 'promotion.update', 'product.viewAny', 'coupon.create', 'coupon.update', 'coupon.delete' ] );
    $this->actingAs( makeUser() );
} );

afterEach( function (): void {
    removeAllFilters( 'ap.ecommerceAdminInertia.ruleBuilder.describe' );
} );

/**
 * A complete save payload.
 *
 * @param  array<string, mixed>  $overrides  Field overrides.
 *
 * @return array<string, mixed>
 */
function promotionPayload( array $overrides = [] ): array
{
    return $overrides + [
        'name'                     => 'Spring',
        'key'                      => 'spring',
        'description'              => '',
        'source_type'              => 'automatic',
        'is_active'                => true,
        'is_exclusive'             => false,
        'priority'                 => 0,
        'starts_at'                => '',
        'ends_at'                  => '',
        'usage_limit_total'        => '',
        'usage_limit_per_customer' => '',
        'rules'                    => [ 'conditions' => [], 'actions' => [] ],
    ];
}

/**
 * The promotion form's props.
 *
 * @param  Promotion|null        $promotion  The promotion; null for the create form.
 * @param  array<string, mixed>  $query      Query parameters.
 *
 * @return array<string, mixed>
 */
function promotionForm( ?Promotion $promotion = null, array $query = [] ): array
{
    $url = null === $promotion
        ? route( 'artisanpack.ecommerce.admin.promotions.create', $query )
        : route( 'artisanpack.ecommerce.admin.promotions.edit', [ 'promotion' => $promotion->id ] + $query );

    return pageProps( test()->get( $url )->assertOk() );
}

/**
 * A rule list of the form's rule builder, by key.
 *
 * @param  array<string, mixed>  $props  The form props.
 * @param  string                $list   `conditions` or `actions`.
 *
 * @return array<string, mixed>
 */
function promotionRuleList( array $props, string $list ): array
{
    return collect( $props['ruleBuilder']['lists'] )->firstWhere( 'key', $list );
}

describe( 'details', function (): void {
    it( 'renders the create form with the details and rules tabs', function (): void {
        $this->get( route( 'artisanpack.ecommerce.admin.promotions.create' ) )
            ->assertOk()
            ->assertInertia( fn ( Assert $page ) => $page->component( 'EcommerceAdmin/Promotions/Form' )
                ->where( 'isCreate', true )
                ->where( 'readOnly', false )
                ->where( 'tabs', [ 'details', 'rules' ] )
                ->where( 'tab', 'details' )
                ->where( 'promotion', null )
                ->where( 'values.source_type', 'automatic' )
                ->where( 'urls.save', route( 'artisanpack.ecommerce.admin.promotions.store' ) )
                ->where( 'urls.summary', route( 'artisanpack.ecommerce.admin.promotions.rules.summary' ) )
                ->missing( 'coupons' )
                ->missing( 'usage' )
                ->etc() );

        $props = promotionForm();

        expect( $props['sourceOptions'] )->toContain( [ 'value' => 'automatic', 'label' => 'Automatic', 'icon' => 'zap' ] )
            ->toContain( [ 'value' => 'coupon', 'label' => 'Coupon code', 'icon' => 'tag' ] )
            ->and( $props['ruleBuilder']['summary'] )->toStartWith( 'No discount yet.' );
    } );

    it( 'is denied without promotion.create', function (): void {
        Gate::define( 'ecommerce.promotion.create', static fn (): bool => false );

        $this->get( route( 'artisanpack.ecommerce.admin.promotions.create' ) )->assertForbidden();
        $this->post( route( 'artisanpack.ecommerce.admin.promotions.store' ), promotionPayload() )->assertForbidden();

        expect( Promotion::query()->count() )->toBe( 0 );
    } );

    it( 'is denied an existing promotion without promotion.view', function (): void {
        Gate::define( 'ecommerce.promotion.view', static fn (): bool => false );

        $this->get( route( 'artisanpack.ecommerce.admin.promotions.edit', [ 'promotion' => Promotion::factory()->create()->id ] ) )->assertForbidden();
    } );

    it( 'answers 403, not 404, for a missing promotion when the user cannot list promotions', function (): void {
        $url = route( 'artisanpack.ecommerce.admin.promotions.edit', [ 'promotion' => 999 ] );

        $this->get( $url )->assertNotFound();
        $this->put( route( 'artisanpack.ecommerce.admin.promotions.update', [ 'promotion' => 999 ] ), promotionPayload() )->assertNotFound();

        Gate::define( 'ecommerce.promotion.viewAny', static fn (): bool => false );

        $this->get( $url )->assertForbidden();
        $this->put( route( 'artisanpack.ecommerce.admin.promotions.update', [ 'promotion' => 999 ] ), promotionPayload() )->assertForbidden();
    } );

    it( 'answers 404 for a missing promotion before validating the save', function (): void {
        $this->put( route( 'artisanpack.ecommerce.admin.promotions.update', [ 'promotion' => 999 ] ), [] )->assertNotFound();
    } );

    it( 'keeps a name and description with angle brackets intact', function (): void {
        $promotion = Promotion::factory()->create( [ 'name' => 'Spring', 'key' => 'spring' ] );

        $this->put( route( 'artisanpack.ecommerce.admin.promotions.update', [ 'promotion' => $promotion->id ] ), promotionPayload( [
            'name'        => '  Spend <$50, get 10% off  ',
            'description' => 'For carts <3 kg',
        ] ) )->assertSessionHasNoErrors();

        expect( $promotion->fresh() )
            ->name->toBe( 'Spend <$50, get 10% off' )
            ->description->toBe( 'For carts <3 kg' );
    } );

    it( 'creates a promotion with its rules and goes to its edit page', function (): void {
        $response = $this->post( route( 'artisanpack.ecommerce.admin.promotions.store' ), promotionPayload( [
            'name'                     => 'Black Friday',
            'key'                      => 'Black-Friday',
            'description'              => 'Doorbusters',
            'priority'                 => 5,
            'is_exclusive'             => true,
            'starts_at'                => '2026-11-27T00:00',
            'ends_at'                  => '2026-11-30T23:59',
            'usage_limit_total'        => '500',
            'usage_limit_per_customer' => '1',
            'rules'                    => [
                'conditions' => [ [ 'type' => 'min-subtotal', 'config' => [ 'amount' => 5000 ] ] ],
                'actions'    => [ [ 'type' => 'percent-off-cart', 'config' => [ 'percent' => '10' ] ] ],
            ],
        ] ) )->assertSessionHasNoErrors();

        $promotion = Promotion::query()->where( 'key', 'black-friday' )->sole();

        $response->assertRedirect( route( 'artisanpack.ecommerce.admin.promotions.edit', [ 'promotion' => $promotion->id ] ) );

        expect( queuedToasts() )->toContain( 'Promotion created.' )
            ->and( $promotion )
            ->name->toBe( 'Black Friday' )
            ->description->toBe( 'Doorbusters' )
            ->priority->toBe( 5 )
            ->is_exclusive->toBeTrue()
            ->usage_limit_total->toBe( 500 )
            ->usage_limit_per_customer->toBe( 1 )
            ->and( $promotion->starts_at->format( 'Y-m-d H:i' ) )->toBe( '2026-11-27 00:00' )
            ->and( $promotion->conditions->map->only( [ 'type', 'config' ] )->all() )->toBe( [ [ 'type' => 'min-subtotal', 'config' => [ 'amount' => 5000 ] ] ] )
            ->and( $promotion->actions->map->only( [ 'type', 'config' ] )->all() )->toBe( [ [ 'type' => 'percent-off-cart', 'config' => [ 'percent' => 10 ] ] ] );

        $edit = promotionForm( $promotion );

        expect( $edit['promotion'] )->toMatchArray( [ 'id' => $promotion->id, 'name' => 'Black Friday', 'title' => 'Edit Black Friday' ] )
            ->and( $edit['values'] )->toMatchArray( [ 'key' => 'black-friday', 'starts_at' => '2026-11-27T00:00', 'usage_limit_total' => 500 ] );
    } );

    it( 'validates the details', function (): void {
        Promotion::factory()->create( [ 'key' => 'taken' ] );

        $this->post( route( 'artisanpack.ecommerce.admin.promotions.store' ), promotionPayload( [
            'name'              => '',
            'key'               => 'taken',
            'priority'          => 'high',
            'starts_at'         => '2026-12-01T00:00',
            'ends_at'           => '2026-11-01T00:00',
            'usage_limit_total' => '0',
        ] ) )->assertSessionHasErrors( [ 'name', 'key', 'priority', 'ends_at', 'usage_limit_total' ] );

        $this->post( route( 'artisanpack.ecommerce.admin.promotions.store' ), promotionPayload( [ 'name' => 'x', 'key' => 'Not A Key' ] ) )
            ->assertSessionHasErrors( [ 'key' => 'Use lowercase letters, numbers, and single hyphens, like black-friday-2026.' ] );

        expect( Promotion::query()->count() )->toBe( 1 );
    } );

    it( 'updates a promotion and switches it off early', function (): void {
        $promotion = Promotion::factory()->create( [ 'name' => 'Spring', 'key' => 'spring' ] );

        $this->put( route( 'artisanpack.ecommerce.admin.promotions.update', [ 'promotion' => $promotion->id ] ), promotionPayload( [ 'name' => 'Spring sale', 'is_active' => false ] ) )
            ->assertSessionHasNoErrors()
            ->assertRedirect();

        expect( $promotion->fresh() )
            ->name->toBe( 'Spring sale' )
            ->key->toBe( 'spring' )
            ->is_active->toBeFalse()
            ->and( queuedToasts() )->toContain( 'Promotion saved.' );
    } );

    it( 'keeps the source on coupon while the promotion has codes', function (): void {
        $promotion = Promotion::factory()->coupon()->create( [ 'key' => 'coded' ] );
        Coupon::factory()->create( [ 'promotion_id' => $promotion->id ] );

        expect( promotionForm( $promotion )['sourceLocked'] )->toBeTrue();

        $this->put( route( 'artisanpack.ecommerce.admin.promotions.update', [ 'promotion' => $promotion->id ] ), promotionPayload( [ 'key' => 'coded', 'source_type' => 'automatic' ] ) )
            ->assertSessionHasErrors( [ 'source_type' => 'This promotion still has coupon codes. Delete them before changing the source.' ] );
    } );

    it( 'shows the coupons tab only for coupon promotions, and the usage and activity tabs once saved', function (): void {
        $automatic = promotionForm( Promotion::factory()->create() );
        $coupon    = promotionForm( Promotion::factory()->coupon()->create() );

        expect( $automatic['tabs'] )->toBe( [ 'details', 'rules', 'usage', 'activity' ] )
            ->and( $automatic )->not->toHaveKey( 'coupons' )
            ->and( $automatic )->toHaveKeys( [ 'usage', 'timeline' ] )
            ->and( $coupon['tabs'] )->toBe( [ 'details', 'rules', 'coupons', 'usage', 'activity' ] )
            ->and( $coupon )->toHaveKey( 'coupons' );
    } );

    it( 'opens the tab the URL names, falling back to details', function (): void {
        $promotion = Promotion::factory()->coupon()->create();

        expect( promotionForm( $promotion, [ 'tab' => 'coupons' ] )['tab'] )->toBe( 'coupons' )
            ->and( promotionForm( Promotion::factory()->create(), [ 'tab' => 'coupons' ] )['tab'] )->toBe( 'details' )
            ->and( promotionForm( null, [ 'tab' => 'usage' ] )['tab'] )->toBe( 'details' );
    } );

    it( 'falls back to the defaults for array tab and code parameters', function (): void {
        $promotion = Promotion::factory()->coupon()->create();

        $this->get( route( 'artisanpack.ecommerce.admin.promotions.edit', [ 'promotion' => $promotion->id ] ) . '?tab[]=x&code[]=y' )->assertOk();
        $this->get( route( 'artisanpack.ecommerce.admin.promotions.create' ) . '?tab[]=x' )->assertOk();

        expect( promotionForm( $promotion, [ 'tab' => [ 'coupons' ] ] )['tab'] )->toBe( 'details' );
    } );

    it( 'leads the edit page with the state and source badges', function (): void {
        $promotion = Promotion::factory()->coupon()->create( [ 'name' => 'Fall sale', 'is_active' => true, 'starts_at' => null, 'ends_at' => null ] );

        expect( promotionForm( $promotion )['promotion'] )
            ->state->toMatchArray( [ 'state' => 'active', 'label' => 'Active' ] )
            ->source->toBe( [ 'source' => 'coupon', 'label' => 'Coupon code', 'icon' => 'tag' ] )
            ->timelineUrl->toBe( route( 'artisanpack.ecommerce.admin.timeline.index', [ 'subjectType' => 'promotion', 'subject' => $promotion->id ] ) );

        expect( PromotionPresenter::sourceIcon( 'satellite-source' ) )->toBeNull();
    } );

    it( 'is read-only without promotion.update', function (): void {
        Gate::define( 'ecommerce.promotion.update', static fn (): bool => false );

        $promotion = Promotion::factory()->create( [ 'name' => 'Locked' ] );
        $props     = promotionForm( $promotion );

        expect( $props['readOnly'] )->toBeTrue()
            ->and( $props['urls']['save'] )->toBeNull()
            ->and( $props['urls']['summary'] )->toBeNull();

        $this->put( route( 'artisanpack.ecommerce.admin.promotions.update', [ 'promotion' => $promotion->id ] ), promotionPayload( [ 'name' => 'Changed' ] ) )->assertForbidden();

        expect( $promotion->fresh()->name )->toBe( 'Locked' );
    } );

    it( 'records saved times in the app time zone', function (): void {
        config( [ 'app.timezone' => 'UTC' ] );

        $this->post( route( 'artisanpack.ecommerce.admin.promotions.store' ), promotionPayload( [ 'name' => 'Timed', 'key' => 'timed', 'starts_at' => '2026-11-27T09:30' ] ) );

        expect( Promotion::query()->sole()->starts_at->equalTo( Carbon::parse( '2026-11-27 09:30:00', 'UTC' ) ) )->toBeTrue();
    } );
} );

describe( 'rule builder', function (): void {
    it( 'loads stored rules in order', function (): void {
        $promotion = Promotion::factory()->create();
        PromotionAction::factory()->create( [ 'promotion_id' => $promotion->id, 'type' => 'free-shipping', 'config' => [] ] );
        PromotionAction::factory()->create( [ 'promotion_id' => $promotion->id, 'type' => 'fixed-off-cart', 'config' => [ 'amount' => 500 ] ] );

        $actions = promotionRuleList( promotionForm( $promotion ), 'actions' );

        expect( array_column( $actions['rows'], 'type' ) )->toBe( [ 'free-shipping', 'fixed-off-cart' ] )
            ->and( $actions['rows'][1]['form']['values']['amount'] )->toBe( 500 )
            ->and( $actions['rows'][1]['form']['model'] )->toBe( 'config' )
            ->and( $actions['rows'][1]['description'] )->toBe( '$5.00 off the cart' );
    } );

    it( 'names the rule lists conditions and discounts', function (): void {
        $props = promotionForm();

        expect( promotionRuleList( $props, 'conditions' ) )->toMatchArray( [
            'label'       => 'Conditions',
            'add'         => 'Add a condition',
            'description' => 'All of these must be true for the promotion to apply.',
        ] )
            ->and( promotionRuleList( $props, 'actions' ) )->toMatchArray( [
                'label' => 'Discounts',
                'add'   => 'Add a discount',
                'empty' => 'No discounts yet. Add one to give this promotion an effect.',
            ] )
            ->and( $props['ruleBuilder']['maxRules'] )->toBe( RuleBuilder::MAX_RULES );
    } );

    it( 'offers every registered condition and action with its empty form, including satellite ones', function (): void {
        app( PromotionConditionRegistry::class )->register( 'has-points', new class implements PromotionConditionContract {
            public function key(): string
            {
                return 'has-points';
            }

            public function label(): string
            {
                return 'Customer has loyalty points';
            }

            public function evaluate( Cart $cart, array $config ): bool
            {
                return true;
            }
        } );

        $props      = promotionForm();
        $conditions = collect( promotionRuleList( $props, 'conditions' )['options'] )->keyBy( 'value' );
        $actions    = collect( promotionRuleList( $props, 'actions' )['options'] )->keyBy( 'value' );

        expect( $conditions['min-subtotal']['label'] )->toBe( 'Minimum subtotal' )
            ->and( $conditions['min-subtotal']['form']['mode'] )->toBe( 'form' )
            ->and( $conditions['has-points'] )->toMatchArray( [ 'label' => 'Customer has loyalty points' ] )
            ->and( $conditions['has-points']['form']['mode'] )->toBe( 'json' )
            ->and( $actions['percent-off-cart']['label'] )->toBe( 'Percent off cart' )
            ->and( $actions['free-shipping']['label'] )->toBe( 'Free shipping' );
    } );

    it( 'saves a schema-less row\'s JSON settings, and refuses settings that are not a JSON object', function (): void {
        app( PromotionConditionRegistry::class )->register( 'has-points', new class implements PromotionConditionContract {
            public function key(): string
            {
                return 'has-points';
            }

            public function label(): string
            {
                return 'Customer has loyalty points';
            }

            public function evaluate( Cart $cart, array $config ): bool
            {
                return true;
            }
        } );

        $promotion = Promotion::factory()->create( [ 'key' => 'points' ] );
        PromotionCondition::factory()->create( [ 'promotion_id' => $promotion->id, 'type' => 'customer-first-order', 'config' => [] ] );
        $url  = route( 'artisanpack.ecommerce.admin.promotions.update', [ 'promotion' => $promotion->id ] );
        $save = fn ( mixed $config ) => $this->put( $url, promotionPayload( [
            'key'   => 'points',
            'rules' => [ 'conditions' => [ [ 'type' => 'has-points', 'config' => $config ] ], 'actions' => [] ],
        ] ) );

        foreach ( [ 'not json', '[1, 2]', '"text"', '12', '', str_pad( '{"a": "', RuleBuilder::MAX_CONFIG_JSON, 'x' ) . '"}', [ 'min' => 5 ] ] as $bad ) {
            $save( $bad )->assertSessionHasErrors( 'rules.conditions.0.config' );
        }

        expect( $promotion->conditions()->pluck( 'type' )->all() )->toBe( [ 'customer-first-order' ] );

        $save( '{"min": 5}' )->assertSessionHasNoErrors();

        expect( $promotion->conditions()->sole()->config )->toBe( [ 'min' => 5 ] );
    } );

    it( 'saves rules in the order posted', function (): void {
        $promotion = Promotion::factory()->create( [ 'key' => 'ordered' ] );

        $this->put( route( 'artisanpack.ecommerce.admin.promotions.update', [ 'promotion' => $promotion->id ] ), promotionPayload( [
            'key'   => 'ordered',
            'rules' => [ 'conditions' => [], 'actions' => [
                [ 'type' => 'fixed-off-cart', 'config' => [ 'amount' => 250 ] ],
                [ 'type' => 'free-shipping' ],
            ] ],
        ] ) )->assertSessionHasNoErrors();

        expect( $promotion->actions()->pluck( 'type' )->all() )->toBe( [ 'fixed-off-cart', 'free-shipping' ] );
    } );

    it( 'replaces the stored rules on save', function (): void {
        $promotion = Promotion::factory()->create( [ 'key' => 'replaced' ] );
        PromotionCondition::factory()->create( [ 'promotion_id' => $promotion->id, 'type' => 'customer-first-order', 'config' => [] ] );

        $this->put( route( 'artisanpack.ecommerce.admin.promotions.update', [ 'promotion' => $promotion->id ] ), promotionPayload( [ 'key' => 'replaced' ] ) )
            ->assertSessionHasNoErrors();

        expect( $promotion->conditions()->count() )->toBe( 0 );
    } );

    it( 'validates each row before saving', function (): void {
        $this->post( route( 'artisanpack.ecommerce.admin.promotions.store' ), promotionPayload( [
            'rules' => [ 'conditions' => [], 'actions' => [
                [ 'type' => 'free-shipping' ],
                [ 'type' => 'percent-off-cart', 'config' => [ 'percent' => '' ] ],
            ] ],
        ] ) )->assertSessionHasErrors( [ 'rules.actions.1.config.percent' ] );

        expect( Promotion::query()->count() )->toBe( 0 );
    } );

    it( 'refuses a row whose type is not registered', function (): void {
        $promotion = Promotion::factory()->create( [ 'key' => 'gone' ] );
        PromotionCondition::factory()->create( [ 'promotion_id' => $promotion->id, 'type' => 'gone-satellite', 'config' => [] ] );

        $row = promotionRuleList( promotionForm( $promotion ), 'conditions' )['rows'][0];

        expect( $row )->toMatchArray( [ 'label' => 'Unavailable (gone-satellite)', 'available' => false ] );

        $this->put( route( 'artisanpack.ecommerce.admin.promotions.update', [ 'promotion' => $promotion->id ] ), promotionPayload( [
            'key'   => 'gone',
            'rules' => [ 'conditions' => [ [ 'type' => 'gone-satellite', 'config' => '{}' ] ], 'actions' => [] ],
        ] ) )->assertSessionHasErrors( [ 'rules.conditions.0.type' => 'This is no longer available. Remove it.' ] );
    } );

    it( 'caps each list at the most rows a list accepts', function (): void {
        $rows = array_fill( 0, RuleBuilder::MAX_RULES + 1, [ 'type' => 'free-shipping' ] );

        $this->post( route( 'artisanpack.ecommerce.admin.promotions.store' ), promotionPayload( [ 'rules' => [ 'conditions' => [], 'actions' => $rows ] ] ) )
            ->assertSessionHasErrors( [ 'rules.actions' => 'A list can have at most 20 rows.' ] );
    } );

    it( 'ignores unknown lists', function (): void {
        $this->post( route( 'artisanpack.ecommerce.admin.promotions.store' ), promotionPayload( [
            'rules' => [
                'bogus'      => [ [ 'type' => 'min-subtotal', 'config' => [ 'amount' => 1 ] ] ],
                'conditions' => [],
                'actions'    => [ [ 'type' => 'free-shipping' ] ],
            ],
        ] ) )->assertSessionHasNoErrors();

        $promotion = Promotion::query()->sole();

        expect( $promotion->conditions()->count() )->toBe( 0 )
            ->and( $promotion->actions()->pluck( 'type' )->all() )->toBe( [ 'free-shipping' ] );
    } );

    it( 'refuses malformed rows by their posted place, and keeps the stored rules', function (): void {
        $promotion = Promotion::factory()->create( [ 'key' => 'kept' ] );
        PromotionCondition::factory()->create( [ 'promotion_id' => $promotion->id, 'type' => 'customer-first-order', 'config' => [] ] );

        $this->put( route( 'artisanpack.ecommerce.admin.promotions.update', [ 'promotion' => $promotion->id ] ), promotionPayload( [
            'key'   => 'kept',
            'rules' => [
                'conditions' => [ 'not a row', [ 'config' => [] ], [ 'type' => [ 'array' ] ], [ 'type' => 'customer-first-order', 'config' => 5 ] ],
                'actions'    => [],
            ],
        ] ) )->assertSessionHasErrors( [ 'rules.conditions.0', 'rules.conditions.1.type', 'rules.conditions.2.type', 'rules.conditions.3.config' ] );

        expect( $promotion->conditions()->pluck( 'type' )->all() )->toBe( [ 'customer-first-order' ] );
    } );

    it( 'keys a row\'s errors by its posted place', function (): void {
        $this->post( route( 'artisanpack.ecommerce.admin.promotions.store' ), promotionPayload( [
            'rules' => [ 'conditions' => [], 'actions' => [
                [ 'type' => 'free-shipping' ],
                [ 'type' => 'free-shipping' ],
                [ 'type' => 'percent-off-cart', 'config' => [ 'percent' => '' ] ],
            ] ],
        ] ) )->assertSessionHasErrors( [ 'rules.actions.2.config.percent' ] );
    } );

    it( 'refuses a save that leaves out a list or the rules, and keeps the stored rules', function ( array $rules ): void {
        $promotion = Promotion::factory()->create( [ 'key' => 'partial' ] );
        PromotionCondition::factory()->create( [ 'promotion_id' => $promotion->id, 'type' => 'customer-first-order', 'config' => [] ] );
        PromotionAction::factory()->create( [ 'promotion_id' => $promotion->id, 'type' => 'free-shipping', 'config' => [] ] );

        $payload = promotionPayload( [ 'key' => 'partial' ] );
        unset( $payload['rules'] );

        $this->put( route( 'artisanpack.ecommerce.admin.promotions.update', [ 'promotion' => $promotion->id ] ), $payload + $rules )
            ->assertSessionHasErrors();

        expect( $promotion->conditions()->count() )->toBe( 1 )
            ->and( $promotion->actions()->count() )->toBe( 1 );
    } )->with( [
        'no rules'      => [ [] ],
        'no conditions' => [ [ 'rules' => [ 'actions' => [ [ 'type' => 'free-shipping' ] ] ] ] ],
        'no actions'    => [ [ 'rules' => [ 'conditions' => [] ] ] ],
        'not a list'    => [ [ 'rules' => [ 'conditions' => 'nope', 'actions' => [] ] ] ],
    ] );

    it( 'counts the rows before checking each one', function (): void {
        $rows = array_fill( 0, 2000, [ 'type' => 'percent-off-cart', 'config' => [ 'percent' => '' ] ] );

        $this->post( route( 'artisanpack.ecommerce.admin.promotions.store' ), promotionPayload( [ 'rules' => [ 'conditions' => [], 'actions' => $rows ] ] ) )
            ->assertSessionHasErrors( [ 'rules.actions' => 'A list can have at most 20 rows.' ] )
            ->assertSessionDoesntHaveErrors( [ 'rules.actions.0.config.percent' ] );
    } );

    it( 'saves a cart-contains-category condition with match any', function (): void {
        $category = ProductCategory::factory()->create();

        $this->post( route( 'artisanpack.ecommerce.admin.promotions.store' ), promotionPayload( [
            'rules' => [
                'conditions' => [ [ 'type' => 'cart-contains-category', 'config' => [ 'category_ids' => [ $category->id ], 'include_descendants' => true, 'match' => 'any' ] ] ],
                'actions'    => [ [ 'type' => 'percent-off-cart', 'config' => [ 'percent' => 10 ] ] ],
            ],
        ] ) )->assertSessionHasNoErrors();

        expect( PromotionCondition::query()->sole()->config )->toBe( [ 'category_ids' => [ $category->id ], 'include_descendants' => true, 'match' => 'any' ] );
    } );

    it( 'requires a percent on percent-off-cart', function (): void {
        $this->post( route( 'artisanpack.ecommerce.admin.promotions.store' ), promotionPayload( [
            'rules' => [ 'conditions' => [], 'actions' => [ [ 'type' => 'percent-off-cart', 'config' => [] ] ] ],
        ] ) )->assertSessionHasErrors( [ 'rules.actions.0.config.percent' ] );

        expect( Promotion::query()->count() )->toBe( 0 );
    } );

    it( 'rejects an empty min-quantity quantity', function (): void {
        $this->post( route( 'artisanpack.ecommerce.admin.promotions.store' ), promotionPayload( [
            'rules' => [
                'conditions' => [ [ 'type' => 'min-quantity', 'config' => [ 'quantity' => '' ] ] ],
                'actions'    => [ [ 'type' => 'percent-off-cart', 'config' => [ 'percent' => 10 ] ] ],
            ],
        ] ) )->assertSessionHasErrors( [ 'rules.conditions.0.config.quantity' ] );
    } );

    it( 'runs the engine schema check on a cast config', function (): void {
        $this->post( route( 'artisanpack.ecommerce.admin.promotions.store' ), promotionPayload( [
            'rules' => [
                'conditions' => [ [ 'type' => 'min-quantity', 'config' => [ 'quantity' => '2.5' ] ] ],
                'actions'    => [ [ 'type' => 'percent-off-cart', 'config' => [ 'percent' => 10 ] ] ],
            ],
        ] ) )->assertSessionHasErrors( [ 'rules.conditions.0.config.quantity' ] );

        expect( Promotion::query()->count() )->toBe( 0 );
    } );

    it( 'summarizes unsaved rules in plain language', function (): void {
        $product = Product::factory()->create( [ 'name' => 'Linen Shirt' ] );
        $url     = route( 'artisanpack.ecommerce.admin.promotions.rules.summary' );

        $this->postJson( $url, [ 'rules' => [] ] )->assertOk()->assertJsonPath( 'summary', 'No discount yet. Add an action to say what the promotion gives.' );

        $this->postJson( $url, [ 'rules' => [ 'actions' => [ [ 'type' => 'percent-off-cart', 'config' => [ 'percent' => 10 ] ] ] ] ] )
            ->assertJsonPath( 'summary', '10% off the cart on every cart.' );

        $this->postJson( $url, [ 'rules' => [
            'conditions' => [ [ 'type' => 'min-subtotal', 'config' => [ 'amount' => 5000 ] ], [ 'type' => 'customer-first-order', 'config' => [] ] ],
            'actions'    => [
                [ 'type' => 'percent-off-cart', 'config' => [ 'percent' => 10 ] ],
                [ 'type' => 'buy-x-get-y', 'config' => [ 'buy_quantity' => 2, 'buy_product_ids' => [ $product->id ] ] ],
            ],
        ] ] )
            ->assertJsonPath( 'descriptions.conditions.0', 'the subtotal is at least $50.00' )
            ->assertJsonPath( 'descriptions.actions.1', 'buy 2 of Linen Shirt, get 1 free' )
            ->assertJsonPath( 'summary', '10% off the cart and buy 2 of Linen Shirt, get 1 free when the subtotal is at least $50.00 and it is the customer\'s first order.' );
    } );

    it( 'lets a satellite describe its own rows', function (): void {
        addFilter( 'ap.ecommerceAdminInertia.ruleBuilder.describe', static fn ( ?string $text, string $registry, string $type ): ?string => 'free-shipping' === $type ? 'shipping on the house' : $text, 10, 3 );

        $this->postJson( route( 'artisanpack.ecommerce.admin.promotions.rules.summary' ), [ 'rules' => [ 'actions' => [ [ 'type' => 'free-shipping' ] ] ] ] )
            ->assertJsonPath( 'summary', 'Shipping on the house on every cart.' );
    } );

    it( 'refuses the summary to users who may neither create nor change promotions', function (): void {
        Gate::define( 'ecommerce.promotion.create', static fn (): bool => false );
        Gate::define( 'ecommerce.promotion.update', static fn (): bool => false );

        $this->postJson( route( 'artisanpack.ecommerce.admin.promotions.rules.summary' ), [ 'rules' => [] ] )->assertForbidden();
    } );

    it( 'reads at most the validator\'s cap of ids and strings from an unsaved row', function (): void {
        $categories = range( 1, 5000 );

        DB::enableQueryLog();

        $response = $this->postJson( route( 'artisanpack.ecommerce.admin.promotions.rules.summary' ), [
            'rules' => [ 'conditions' => [ [ 'type' => 'cart-contains-category', 'config' => [ 'category_ids' => $categories, 'match' => 'any' ] ] ], 'actions' => [] ],
        ] )->assertOk();

        $bindings = collect( DB::getQueryLog() )->map( static fn ( array $query ): int => count( $query['bindings'] ) )->max();

        expect( $bindings )->toBeLessThanOrEqual( RuleSummary::MAX_VALUES )
            ->and( $response->json( 'descriptions.conditions.0' ) )->toBeString();
    } );

    it( 'does not count the summary preview toward the admin mutation limit', function (): void {
        config()->set( 'artisanpack.ecommerce.rate_limits.admin.mutate.per_user', 1 );
        RateLimiter::clear( 'ecommerce.admin.mutate' );

        $url  = route( 'artisanpack.ecommerce.admin.promotions.rules.summary' );
        $body = [ 'rules' => [ 'conditions' => [], 'actions' => [] ] ];

        $this->postJson( $url, $body )->assertOk();
        $this->postJson( $url, $body )->assertOk();
        $this->postJson( $url, $body )->assertOk();
    } );
} );
