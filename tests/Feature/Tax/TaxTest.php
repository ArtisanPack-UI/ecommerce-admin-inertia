<?php

declare( strict_types=1 );

use ArtisanPackUI\Ecommerce\Models\Product;
use ArtisanPackUI\Ecommerce\Models\TaxClass;
use ArtisanPackUI\Ecommerce\Models\TaxRate;
use ArtisanPackUI\EcommerceAdminInertia\Support\TaxRateCsv;
use ArtisanPackUI\EcommerceAdminInertia\Tables\ResourceTable;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Gate;
use Inertia\Testing\AssertableInertia as Assert;

beforeEach( function (): void {
    grantAbilities( [ 'taxRate.viewAny', 'taxRate.create', 'taxRate.update', 'taxRate.delete' ] );
    $this->actingAs( makeUser() );
} );

/**
 * A tax route's URL.
 *
 * @param  string                $name        Route name after `tax.`.
 * @param  array<string, mixed>  $parameters  Route parameters.
 *
 * @return string
 */
function taxRoute( string $name, array $parameters = [] ): string
{
    return route( 'artisanpack.ecommerce.admin.tax.' . $name, $parameters );
}

/**
 * The tax page's props.
 *
 * @param  array<string, mixed>  $query  Query parameters.
 *
 * @return array<string, mixed>
 */
function taxPage( array $query = [] ): array
{
    return pageProps( test()->get( taxRoute( 'index', $query ) )->assertOk() );
}

/**
 * An uploaded rates CSV.
 *
 * @param  string  $body  The file.
 *
 * @return UploadedFile
 */
function taxCsv( string $body ): UploadedFile
{
    return UploadedFile::fake()->createWithContent( 'rates.csv', $body );
}

/**
 * A valid rate form.
 *
 * @param  array<string, mixed>  $overrides  Overrides.
 *
 * @return array<string, mixed>
 */
function taxRateForm( array $overrides = [] ): array
{
    return $overrides + [
        'tax_class_key'       => 'standard',
        'country_code'        => 'US',
        'region_code'         => '',
        'postal_pattern'      => '',
        'rate_ubps'           => 83_750_000,
        'label'               => 'Sales tax',
        'is_compound'         => false,
        'is_shipping_taxable' => false,
        'priority'            => 0,
        'is_active'           => true,
    ];
}

it( 'renders classes, rates, and the manual provider', function (): void {
    TaxRate::factory()->create( [ 'country_code' => 'US', 'region_code' => 'NY', 'rate_ubps' => 88_750_000, 'label' => 'NY sales tax' ] );

    $this->get( taxRoute( 'index' ) )
        ->assertOk()
        ->assertInertia( fn ( Assert $page ) => $page->component( 'EcommerceAdmin/Tax/Index' )->etc() );

    $props = taxPage();
    $row   = $props['table']['rows'][0];

    expect( $props['provider'] )->toMatchArray( [ 'key' => 'manual', 'manual' => true, 'description' => null ] )
        ->and( array_column( $props['classes'], 'label' ) )->toContain( 'Reduced rate' )
        ->and( $props['table']['caption'] )->toBe( 'Tax rates' )
        ->and( $row['label'] )->toBe( 'NY sales tax (US)' )
        ->and( $row['cells'] )->toMatchArray( [ 'rate' => '8.875%', 'label' => 'NY sales tax', 'region' => [ 'code' => 'NY' ], 'postal' => [ 'code' => null ] ] )
        ->and( $row['cells']['country'] )->toBe( [ 'code' => 'US', 'name' => 'United States' ] )
        ->and( $row['form'] )->toMatchArray( [ 'rate_ubps' => 88_750_000, 'region_code' => 'NY' ] )
        ->and( $props['hasRates'] )->toBeTrue()
        ->and( $props['import']['columns'] )->toBe( TaxRateCsv::COLUMNS );
} );

it( 'labels the rates unused when another provider is active', function (): void {
    config( [ 'artisanpack.ecommerce.tax.provider' => 'avalara' ] );

    expect( taxPage()['provider'] )->toMatchArray( [ 'key' => 'avalara', 'manual' => false, 'title' => 'These rates are not used.' ] );
} );

it( 'is denied without taxRate.viewAny', function (): void {
    Gate::define( 'ecommerce.taxRate.viewAny', static fn (): bool => false );

    $this->get( taxRoute( 'index' ) )->assertForbidden();
} );

it( 'adds 8.375% for a US state', function (): void {
    $this->post( taxRoute( 'rates.store' ), taxRateForm( [ 'country_code' => 'us', 'region_code' => 'ny', 'is_shipping_taxable' => true ] ) )
        ->assertSessionHasNoErrors();

    expect( TaxRate::query()->sole() )
        ->tax_class_key->toBe( 'standard' )
        ->country_code->toBe( 'US' )
        ->region_code->toBe( 'NY' )
        ->rate_ubps->toBe( 83_750_000 )
        ->is_shipping_taxable->toBeTrue()
        ->is_compound->toBeFalse()
        ->and( queuedToasts() )->toContain( '(8.375%) saved.' );
} );

it( 'prefills a new rate from the class and country filters', function (): void {
    TaxRate::factory()->create( [ 'tax_class_key' => 'reduced', 'country_code' => 'DE' ] );

    expect( taxPage( [ 'filters' => [ 'class' => 'reduced', 'country' => 'DE' ] ] )['newRate'] )
        ->toMatchArray( [ 'tax_class_key' => 'reduced', 'country_code' => 'DE' ] )
        ->and( taxPage()['newRate'] )->toMatchArray( [ 'tax_class_key' => 'standard', 'country_code' => '' ] );
} );

it( 'validates the rate', function (): void {
    $this->post( taxRoute( 'rates.store' ), taxRateForm( [
        'tax_class_key' => 'missing',
        'country_code'  => 'XX',
        'rate_ubps'     => 2_000_000_000,
        'label'         => '',
        'priority'      => 'high',
    ] ) )->assertSessionHasErrors( [ 'tax_class_key', 'country_code', 'rate_ubps', 'label', 'priority' ] );

    $this->post( taxRoute( 'rates.store' ), taxRateForm( [ 'rate_ubps' => null ] ) )->assertSessionHasErrors( 'rate_ubps' );

    expect( TaxRate::query()->count() )->toBe( 0 );
} );

it( 'edits a rate and marks it compound', function (): void {
    $rate = TaxRate::factory()->create( [ 'country_code' => 'CA', 'region_code' => 'QC', 'label' => 'QST', 'priority' => 1 ] );
    $row  = taxPage()['table']['rows'][0];

    $this->put( $row['urls']['update'], array_merge( $row['form'], [ 'is_compound' => true, 'rate_ubps' => 99_750_000 ] ) )->assertSessionHasNoErrors();

    expect( $rate->refresh() )->is_compound->toBeTrue()->rate_ubps->toBe( 99_750_000 )->label->toBe( 'QST' );
} );

it( 'filters rates by class and country', function (): void {
    TaxRate::factory()->create( [ 'tax_class_key' => 'standard', 'country_code' => 'DE', 'label' => 'German VAT' ] );
    TaxRate::factory()->create( [ 'tax_class_key' => 'reduced', 'country_code' => 'DE', 'label' => 'German reduced VAT' ] );
    TaxRate::factory()->create( [ 'tax_class_key' => 'standard', 'country_code' => 'FR', 'label' => 'French VAT' ] );

    $labels = static fn ( array $filters ): array => array_column( array_column( taxPage( [ 'filters' => $filters ] )['table']['rows'], 'cells' ), 'label' );

    expect( $labels( [ 'country' => 'DE' ] ) )->toEqualCanonicalizing( [ 'German VAT', 'German reduced VAT' ] )
        ->and( $labels( [ 'country' => 'DE', 'class' => 'reduced' ] ) )->toBe( [ 'German reduced VAT' ] );
} );

it( 'switches rates off and deletes one through the confirmed bulk delete', function (): void {
    $rates = TaxRate::factory()->count( 2 )->create();

    $this->post( taxRoute( 'bulk' ), [ 'action' => 'deactivate', 'selected' => $rates->pluck( 'id' )->map( 'strval' )->all() ] );

    expect( TaxRate::query()->where( 'is_active', true )->count() )->toBe( 0 )
        ->and( queuedToasts() )->toContain( '2 rates switched off.' );

    $delete = collect( taxPage()['table']['bulkActions'] )->firstWhere( 'key', 'delete' );

    expect( $delete['confirm'] )->toContain( 'Delete the selected tax rates?' );

    $this->post( taxRoute( 'bulk' ), [ 'action' => 'delete', 'selected' => [ (string) $rates->first()->id ], 'token' => $delete['token'] ] );

    expect( TaxRate::query()->pluck( 'id' )->all() )->toBe( [ $rates->last()->id ] );
} );

it( 'adds and relabels a tax class', function (): void {
    $this->post( taxRoute( 'classes.store' ), [ 'key' => ' Books ', 'label' => 'Books' ] )->assertSessionHasNoErrors();

    $class = TaxClass::query()->where( 'key', 'books' )->sole();
    $row   = collect( taxPage()['classes'] )->firstWhere( 'key', 'books' );

    expect( $row['usageSummary'] )->toBe( '0 rates · 0 products · 0 shipping methods' );

    $this->put( $row['urls']['update'], [ 'label' => 'Printed books', 'key' => 'changed' ] )->assertSessionHasNoErrors();

    expect( $class->refresh() )->label->toBe( 'Printed books' )->key->toBe( 'books' );
} );

it( 'validates a new tax class', function (): void {
    $this->post( taxRoute( 'classes.store' ), [ 'key' => 'standard', 'label' => '' ] )->assertSessionHasErrors( [ 'key', 'label' ] );
    $this->post( taxRoute( 'classes.store' ), [ 'key' => 'bad key!', 'label' => 'Bad' ] )->assertSessionHasErrors( 'key' );
} );

it( 'asks the policy about the specific class before editing or deleting it', function (): void {
    $locked = TaxClass::query()->where( 'key', 'reduced' )->sole();
    $other  = TaxClass::query()->where( 'key', 'zero' )->sole();

    foreach ( [ 'update', 'delete' ] as $action ) {
        addFilter( 'ap.ecommerce.abilities.taxRate.' . $action, static fn ( bool $allowed, $user, $request, mixed $subject = null ): bool => $allowed && ! ( $subject instanceof TaxClass && $subject->is( $locked ) ), 10, 4 );
    }

    try {
        $this->put( taxRoute( 'classes.update', [ 'class' => $locked->id ] ), [ 'label' => 'X' ] )->assertForbidden();
        $this->getJson( taxRoute( 'classes.deletion', [ 'class' => $locked->id ] ) )->assertForbidden();
        $this->put( taxRoute( 'classes.update', [ 'class' => $other->id ] ), [ 'label' => 'Zero' ] )->assertSessionHasNoErrors()->assertRedirect();
    } finally {
        removeAllFilters( 'ap.ecommerce.abilities.taxRate.update' );
        removeAllFilters( 'ap.ecommerce.abilities.taxRate.delete' );
    }
} );

it( 'blocks deleting a class that rates or products use', function (): void {
    $class = TaxClass::query()->where( 'key', 'reduced' )->sole();
    TaxRate::factory()->create( [ 'tax_class_key' => 'reduced' ] );
    Product::factory()->create( [ 'tax_class_key' => 'reduced' ] );

    $deletion = $this->getJson( taxRoute( 'classes.deletion', [ 'class' => $class->id ] ) )->assertOk()->json();

    expect( $deletion )->toMatchArray( [ 'blocked' => true, 'token' => null ] )
        ->and( $deletion['message']['description'] )->toBe( '1 rate and 1 product use it. Move them to another class first.' );

    // A token for another class can't be replayed here, and the lock re-checks usage.
    $other = $this->getJson( taxRoute( 'classes.deletion', [ 'class' => TaxClass::query()->where( 'key', 'zero' )->sole()->id ] ) )->json( 'token' );
    $this->delete( $deletion['url'], [ 'token' => $other ] );

    expect( TaxClass::query()->whereKey( $class->id )->exists() )->toBeTrue();
} );

it( 'refuses a delete that becomes blocked after the confirmation opened', function (): void {
    $class    = TaxClass::query()->where( 'key', 'zero' )->sole();
    $deletion = $this->getJson( taxRoute( 'classes.deletion', [ 'class' => $class->id ] ) )->json();

    TaxRate::factory()->create( [ 'tax_class_key' => 'zero' ] );

    $this->delete( $deletion['url'], [ 'token' => $deletion['token'] ] );

    expect( TaxClass::query()->whereKey( $class->id )->exists() )->toBeTrue()
        ->and( queuedToasts() )->toContain( 'The tax class was not deleted.' );
} );

it( 'blocks deleting the default class', function (): void {
    $class    = TaxClass::query()->where( 'key', 'standard' )->sole();
    $deletion = $this->getJson( taxRoute( 'classes.deletion', [ 'class' => $class->id ] ) )->json();

    expect( $deletion['blocked'] )->toBeTrue()
        ->and( $deletion['message']['description'] )->toContain( 'default or shipping tax class' );
} );

it( 'deletes an unused class after confirmation', function (): void {
    $class    = TaxClass::query()->where( 'key', 'zero' )->sole();
    $deletion = $this->getJson( taxRoute( 'classes.deletion', [ 'class' => $class->id ] ) )->assertOk()->json();

    expect( $deletion['blocked'] )->toBeFalse();

    $this->delete( $deletion['url'], [ 'token' => $deletion['token'] ] );

    expect( TaxClass::query()->whereKey( $class->id )->exists() )->toBeFalse()
        ->and( queuedToasts() )->toContain( 'deleted.' );
} );

it( 'dry-runs a CSV import, then loads the valid rows', function (): void {
    $existing = TaxRate::factory()->create( [ 'country_code' => 'DE', 'region_code' => null, 'postal_pattern' => null, 'priority' => 0, 'rate_ubps' => 160_000_000, 'label' => 'MwSt.' ] );

    $csv = implode( "\n", [
        'tax_class_key,country_code,region_code,postal_pattern,rate_percent,label,is_compound,is_shipping_taxable,priority,is_active',
        'standard,DE,,,19,MwSt.,0,1,0,1',
        'standard,FR,,,20,TVA,0,1,0,1',
        'reduced,IT,,,10,IVA ridotta,no,no,,yes',
        'standard,XX,,,20,Nowhere,0,0,0,1',
        'luxury,ES,,,21,IVA,0,0,0,1',
        'standard,NL,,,abc,BTW,0,0,0,1',
    ] );

    $report = $this->post( taxRoute( 'import.check' ), [ 'rates_csv' => taxCsv( $csv ) ], [ 'Accept' => 'application/json' ] )->assertOk()->json();

    expect( $report )->toMatchArray( [ 'create' => 2, 'update' => 1, 'invalid' => 3, 'importCount' => 3, 'applyLabel' => 'Import 3 rates' ] )
        ->and( collect( $report['rows'] )->firstWhere( 'line', 5 ) )->not->toBeNull()
        ->and( json_encode( $report['rows'] ) )->toContain( 'There is no tax class \"luxury\".' )
        ->and( TaxRate::query()->count() )->toBe( 1 );

    $this->post( taxRoute( 'import.store' ), [ 'rates_csv' => taxCsv( $csv ), 'token' => $report['token'] ] )->assertSessionHasNoErrors();

    expect( TaxRate::query()->count() )->toBe( 3 )
        ->and( $existing->refresh() )->rate_ubps->toBe( 190_000_000 )->is_shipping_taxable->toBeTrue()
        ->and( TaxRate::query()->where( 'country_code', 'IT' )->sole() )->tax_class_key->toBe( 'reduced' )->rate_ubps->toBe( 100_000_000 )->is_active->toBeTrue()
        ->and( queuedToasts() )->toContain( 'Rates imported: 2 added, 1 updated.' );

    // The token is spent.
    $this->post( taxRoute( 'import.store' ), [ 'rates_csv' => taxCsv( $csv ), 'token' => $report['token'] ] );

    expect( TaxRate::query()->count() )->toBe( 3 );
} );

it( 'applies only the file that was checked', function (): void {
    $checked = "tax_class_key,country_code,rate_percent,label\nstandard,FR,20,TVA";
    $token   = $this->post( taxRoute( 'import.check' ), [ 'rates_csv' => taxCsv( $checked ) ], [ 'Accept' => 'application/json' ] )->json( 'token' );

    $this->post( taxRoute( 'import.store' ), [ 'rates_csv' => taxCsv( "tax_class_key,country_code,rate_percent,label\nstandard,DE,19,MwSt." ), 'token' => $token ] );

    expect( TaxRate::query()->count() )->toBe( 0 )
        ->and( queuedToasts() )->toContain( 'This action has expired.' );
} );

it( 'refuses a CSV without the required columns or a file', function (): void {
    $this->post( taxRoute( 'import.check' ), [ 'rates_csv' => taxCsv( "country_code,label\nUS,Tax" ) ], [ 'Accept' => 'application/json' ] )
        ->assertUnprocessable()
        ->assertJsonValidationErrors( 'rates_csv' );

    $this->postJson( taxRoute( 'import.check' ), [] )->assertJsonValidationErrors( 'rates_csv' );
} );

it( 'refuses import rows that update rates without taxRate.update', function (): void {
    Gate::define( 'ecommerce.taxRate.update', static fn (): bool => false );
    TaxRate::factory()->create( [ 'country_code' => 'DE', 'region_code' => null, 'postal_pattern' => null, 'priority' => 0 ] );

    $report = $this->post( taxRoute( 'import.check' ), [ 'rates_csv' => taxCsv( "tax_class_key,country_code,rate_percent,label\nstandard,DE,19,MwSt." ) ], [ 'Accept' => 'application/json' ] )->json();

    expect( $report )->toMatchArray( [ 'update' => 0, 'invalid' => 1, 'token' => null, 'applyLabel' => null ] );
} );

it( 'matches import rows to existing rates whose region is empty or null', function (): void {
    TaxRate::factory()->create( [ 'country_code' => 'FR', 'region_code' => '', 'postal_pattern' => null, 'priority' => 0, 'label' => 'TVA' ] );

    $report = $this->post( taxRoute( 'import.check' ), [ 'rates_csv' => taxCsv( "tax_class_key,country_code,rate_percent,label\nstandard,fr,20,TVA" ) ], [ 'Accept' => 'application/json' ] )->json();

    expect( $report )->toMatchArray( [ 'update' => 1, 'create' => 0, 'applyLabel' => 'Import 1 rate' ] );
} );

it( 'checks each existing rate an import updates against its own record (L-S7)', function (): void {
    $locked = TaxRate::factory()->create( [ 'country_code' => 'DE', 'region_code' => null, 'postal_pattern' => null, 'priority' => 0, 'rate_ubps' => 160_000_000 ] );
    $open   = TaxRate::factory()->create( [ 'country_code' => 'FR', 'region_code' => null, 'postal_pattern' => null, 'priority' => 0, 'rate_ubps' => 190_000_000 ] );

    Gate::define( 'ecommerce.taxRate.update', static fn ( $user, $rate = null ): bool => ! ( $rate instanceof TaxRate && $rate->is( $locked ) ) );

    $csv    = "tax_class_key,country_code,rate_percent,label\nstandard,DE,19,MwSt.\nstandard,FR,20,TVA";
    $report = $this->post( taxRoute( 'import.check' ), [ 'rates_csv' => taxCsv( $csv ) ], [ 'Accept' => 'application/json' ] )->json();

    expect( $report )->toMatchArray( [ 'update' => 1, 'invalid' => 1 ] )
        ->and( json_encode( $report['rows'] ) )->toContain( 'This rate already exists and you are not allowed to change existing rates.' );

    $this->post( taxRoute( 'import.store' ), [ 'rates_csv' => taxCsv( $csv ), 'token' => $report['token'] ] );

    expect( $locked->refresh()->rate_ubps )->toBe( 160_000_000 )
        ->and( $open->refresh()->rate_ubps )->toBe( 200_000_000 );
} );

it( 'downloads rates in the import format and a sample', function (): void {
    TaxRate::factory()->create( [ 'country_code' => 'US', 'region_code' => 'NY', 'rate_ubps' => 88_750_000, 'label' => 'NY sales tax' ] );

    $response = $this->get( taxRoute( 'rates.download' ) )->assertOk()->assertHeader( 'Content-Type', 'text/csv; charset=UTF-8' );

    expect( $response->getContent() )->toContain( 'tax_class_key,country_code,region_code' )->toContain( 'standard,US,NY,,8.875,"NY sales tax"' )
        ->and( $response->headers->has( ResourceTable::TRUNCATED_HEADER ) )->toBeFalse()
        ->and( $this->get( taxRoute( 'import.sample' ) )->assertOk()->getContent() )->toContain( 'tax_class_key' );
} );

it( 'cuts a download at tables.export_max_rows and says so', function (): void {
    config()->set( 'artisanpack.ecommerce-admin-inertia.tables.export_max_rows', 2 );
    TaxRate::factory()->count( 3 )->sequence( [ 'country_code' => 'US' ], [ 'country_code' => 'CA' ], [ 'country_code' => 'DE' ] )->create();

    $response = $this->get( taxRoute( 'rates.download' ) )->assertOk()->assertHeader( ResourceTable::TRUNCATED_HEADER, '2' );
    $lines    = array_values( array_filter( explode( "\n", trim( (string) $response->getContent() ) ) ) );

    expect( $lines )->toHaveCount( 3 );
} );

it( 'hides and refuses write controls without the abilities', function (): void {
    Gate::define( 'ecommerce.taxRate.create', static fn (): bool => false );
    Gate::define( 'ecommerce.taxRate.update', static fn (): bool => false );
    Gate::define( 'ecommerce.taxRate.delete', static fn (): bool => false );
    $rate  = TaxRate::factory()->create();
    $props = taxPage();

    expect( $props )->toMatchArray( [ 'canCreate' => false, 'canUpdate' => false, 'canDelete' => false ] )
        ->and( $props['table']['rows'][0]['urls']['update'] )->toBeNull()
        ->and( collect( $props['table']['bulkActions'] )->pluck( 'key' )->all() )->toBe( [ 'export' ] );

    $this->post( taxRoute( 'rates.store' ), taxRateForm() )->assertForbidden();
    $this->put( taxRoute( 'rates.update', [ 'rate' => $rate->id ] ), taxRateForm() )->assertForbidden();
    $this->post( taxRoute( 'classes.store' ), [ 'key' => 'x', 'label' => 'X' ] )->assertForbidden();
    $this->post( taxRoute( 'import.check' ), [ 'rates_csv' => taxCsv( "tax_class_key\nx" ) ] )->assertForbidden();
} );

it( 'does not recreate a rate deleted while it was being edited', function (): void {
    $rate = TaxRate::factory()->create( [ 'label' => 'Gone soon' ] );
    $id   = $rate->id;
    $rate->delete();

    $this->put( taxRoute( 'rates.update', [ 'rate' => $id ] ), taxRateForm() );

    expect( TaxRate::query()->count() )->toBe( 0 )
        ->and( queuedToasts() )->toContain( 'This tax rate was deleted while you were editing it.' );
} );

it( 'warns an editor without taxRate.create when their rate was deleted', function (): void {
    Gate::define( 'ecommerce.taxRate.create', static fn (): bool => false );
    $rate = TaxRate::factory()->create();
    $id   = $rate->id;
    $rate->delete();

    $this->put( taxRoute( 'rates.update', [ 'rate' => $id ] ), taxRateForm() )->assertRedirect();

    expect( queuedToasts() )->toContain( 'This tax rate was deleted while you were editing it.' );
} );

it( 'spends a class deletion token only on the class it was issued for', function (): void {
    $zero  = TaxClass::query()->where( 'key', 'zero' )->sole();
    $other = TaxClass::query()->create( [ 'key' => 'other', 'label' => 'Other' ] );
    $token = $this->getJson( taxRoute( 'classes.deletion', [ 'class' => $zero->id ] ) )->assertOk()->json( 'token' );

    $this->delete( taxRoute( 'classes.destroy', [ 'class' => $other->id ] ), [ 'token' => $token ] );

    expect( TaxClass::query()->whereKey( [ $zero->id, $other->id ] )->count() )->toBe( 2 );
} );

it( 'refuses an import token checked by another user', function (): void {
    $csv   = "tax_class_key,country_code,rate_percent,label\nstandard,FR,20,TVA";
    $token = $this->post( taxRoute( 'import.check' ), [ 'rates_csv' => taxCsv( $csv ) ], [ 'Accept' => 'application/json' ] )->json( 'token' );

    $this->actingAs( makeUser() )->post( taxRoute( 'import.store' ), [ 'rates_csv' => taxCsv( $csv ), 'token' => $token ] );

    expect( TaxRate::query()->count() )->toBe( 0 );
} );

it( 'round-trips formula-like labels through a download and an import', function (): void {
    TaxRate::factory()->create( [ 'country_code' => 'US', 'region_code' => 'NY', 'postal_pattern' => '100*', 'rate_ubps' => 88_750_000, 'label' => '=HYPERLINK("x")' ] );

    $csv = $this->get( taxRoute( 'rates.download' ) )->assertOk()->getContent();

    expect( $csv )->toContain( "'=HYPERLINK" );

    TaxRate::query()->delete();

    $token = $this->post( taxRoute( 'import.check' ), [ 'rates_csv' => taxCsv( $csv ) ], [ 'Accept' => 'application/json' ] )->json( 'token' );
    $this->post( taxRoute( 'import.store' ), [ 'rates_csv' => taxCsv( $csv ), 'token' => $token ] )->assertSessionHasNoErrors();

    expect( TaxRate::query()->sole() )->label->toBe( '=HYPERLINK("x")' )->postal_pattern->toBe( '100*' )->rate_ubps->toBe( 88_750_000 );
} );

it( 'counts the import check and apply toward the mutation limit', function (): void {
    config()->set( 'artisanpack.ecommerce.rate_limits.admin.mutate.per_user', 2 );

    $csv = "tax_class_key,country_code,rate_percent,label\nstandard,FR,20,TVA";

    try {
        $this->post( taxRoute( 'import.check' ), [ 'rates_csv' => taxCsv( $csv ) ], [ 'Accept' => 'application/json' ] )->assertOk();
        $token = $this->post( taxRoute( 'import.check' ), [ 'rates_csv' => taxCsv( $csv ) ], [ 'Accept' => 'application/json' ] )->assertOk()->json( 'token' );

        $this->post( taxRoute( 'import.store' ), [ 'rates_csv' => taxCsv( $csv ), 'token' => $token ], [ 'Accept' => 'application/json' ] )->assertStatus( 429 );

        expect( TaxRate::query()->count() )->toBe( 0 );
    } finally {
        Illuminate\Support\Facades\RateLimiter::clear( 'ecommerce.admin.mutate' );
    }
} );
