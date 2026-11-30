<?php

declare( strict_types=1 );

use ArtisanPackUI\EcommerceAdminInertia\Http\Middleware\EnsureAdminAccess;
use ArtisanPackUI\EcommerceAdminInertia\Http\Middleware\HandleAdminInertiaRequests;
use ArtisanPackUI\EcommerceAdminInertia\Http\Middleware\ThrottleAdminMutations;
use ArtisanPackUI\EcommerceAdminInertia\Support\AdminRoutes;
use ArtisanPackUI\EcommerceAdminInertia\Tables\ResourceTable;
use ArtisanPackUI\EcommerceAdminInertia\Tables\ResourceTableRoutes;
use ArtisanPackUI\EcommerceAdminInertia\Tables\TableState;
use Illuminate\Support\Carbon;
use Inertia\Testing\AssertableInertia as Assert;
use Tests\Fixtures\Http\UsersTableController;
use Tests\Fixtures\Tables\UsersTable;
use Tests\Fixtures\User;

beforeEach( function (): void {
    Route::prefix( 'ecommerce-admin' )
        ->middleware( [ 'web', 'auth', EnsureAdminAccess::class, ThrottleAdminMutations::class, HandleAdminInertiaRequests::class ] )
        ->name( AdminRoutes::prefix() )
        ->group( static function (): void {
            Route::get( 'test-users', [ UsersTableController::class, 'index' ] )->name( 'test-users.index' );
            ResourceTableRoutes::register( 'test-users', UsersTableController::class );
        } );
    Route::getRoutes()->refreshNameLookups();

    UsersTable::$deleted = [];
    grantAbilities( [ 'customer.viewAny' ] );

    $this->admin = makeUser( [ 'name' => 'Ada Admin', 'email' => 'ada@example.test' ] );
    makeUser( [ 'name' => 'Bea Buyer', 'email' => 'bea@example.test' ] );
    makeUser( [ 'name' => 'Cal Other', 'email' => 'cal@other.test' ] );
} );

it( 'renders the table prop with columns, rows, filters, state and paging', function (): void {
    $this->actingAs( $this->admin )
        ->get( '/ecommerce-admin/test-users' )
        ->assertOk()
        ->assertInertia( fn ( Assert $page ) => $page
            ->component( 'EcommerceAdmin/TestUsers' )
            ->where( 'table.screen', 'test-users' )
            ->where( 'table.caption', 'Users' )
            ->where( 'table.columns', fn ( $columns ): bool => [ 'name', 'email', 'badge', 'created_at' ] === collect( $columns )->pluck( 'key' )->all() )
            ->where( 'table.columns.0', [ 'key' => 'name', 'label' => 'Name', 'sortable' => true, 'class' => '', 'numeric' => false, 'component' => null, 'labelHidden' => false ] )
            ->where( 'table.columns.2.component', 'status' )
            ->has( 'table.rows', 3 )
            ->where( 'table.rows.0.label', 'Ada Admin' )
            ->where( 'table.rows.0.url', fn ( string $url ): bool => str_starts_with( $url, '/users/' ) )
            ->where( 'table.rows.0.cells.name', 'Ada Admin' )
            ->where( 'table.rows.0.cells.badge', [ 'label' => 'Active' ] )
            ->where( 'table.filters.0.options.0', [ 'value' => 'example.test', 'label' => 'example.test' ] )
            ->where( 'table.filters.1.type', 'date-range' )
            ->where( 'table.state.sort', 'name' )
            ->where( 'table.state.direction', 'asc' )
            ->where( 'table.state.perPage', 25 )
            ->where( 'table.perPageValues', [ 10, 25, 50, 100 ] )
            ->where( 'table.filtersActive', false )
            ->where( 'table.pagination.total', 3 )
            ->where( 'table.pagination.lastPage', 1 )
            ->where( 'table.selection', [ 'selectable' => true, 'max' => 5000 ] )
            ->where( 'table.urls.bulk', AdminRoutes::url( 'test-users.bulk' ) )
            ->where( 'table.urls.export', AdminRoutes::url( 'test-users.export' ) ) );
} );

it( 'localizes a date cell that has no value callback, in the store time zone', function (): void {
    config()->set( 'artisanpack.ecommerce.timezone', 'America/Chicago' );
    $this->admin->forceFill( [ 'created_at' => Carbon::parse( '2026-03-04 15:30:00', 'UTC' ) ] )->save();

    $this->actingAs( $this->admin )
        ->get( '/ecommerce-admin/test-users' )
        ->assertInertia( fn ( Assert $page ) => $page->where( 'table.rows.0.cells.created_at', fn ( string $cell ): bool => str_contains( $cell, '2026' ) && str_contains( $cell, 'Mar' ) ) );
} );

it( 'searches, filters, sorts and pages from the query string under the Livewire names', function (): void {
    $this->actingAs( $this->admin )
        ->get( '/ecommerce-admin/test-users?q=example&filters[domain]=example.test&sort=email&dir=desc&per_page=10' )
        ->assertInertia( fn ( Assert $page ) => $page
            ->has( 'table.rows', 2 )
            ->where( 'table.rows.0.cells.name', 'Bea Buyer' )
            ->where( 'table.state.search', 'example' )
            ->where( 'table.state.filters', [ 'domain' => 'example.test' ] )
            ->where( 'table.state.sort', 'email' )
            ->where( 'table.state.direction', 'desc' )
            ->where( 'table.state.perPage', 10 )
            ->where( 'table.filtersActive', true )
            ->where( 'table.filterCount', 1 ) );
} );

it( 'ignores unknown sorts, filter values, filters and page sizes', function (): void {
    $this->actingAs( $this->admin )
        ->get( '/ecommerce-admin/test-users?sort=password&filters[domain]=evil.test&filters[nope]=1&filters[joined][from]=2026-02-31&per_page=7' )
        ->assertInertia( fn ( Assert $page ) => $page
            ->has( 'table.rows', 3 )
            ->where( 'table.state.sort', 'name' )
            ->where( 'table.state.filters', [] )
            ->where( 'table.state.perPage', 25 )
            ->where( 'table.filtersActive', false ) );
} );

it( 'refuses a user without the table ability', function (): void {
    Gate::define( 'ecommerce.customer.viewAny', static fn (): bool => false );
    grantAbilities( [ 'order.viewAny' ] );

    $this->actingAs( $this->admin )->get( '/ecommerce-admin/test-users' )->assertForbidden();
    $this->actingAs( $this->admin )->post( '/ecommerce-admin/test-users/bulk', [ 'action' => 'touch', 'selected' => [ 1 ] ] )->assertForbidden();
    $this->actingAs( $this->admin )->get( '/ecommerce-admin/test-users/export' )->assertForbidden();
} );

it( 'passes columns, filters and bulk actions through the table filters', function (): void {
    addFilter( 'ap.ecommerceAdminInertia.table.testUsers.columns', static fn ( array $columns ): array => [ ...$columns, [ 'key' => 'id', 'label' => 'ID' ] ] );
    addFilter( 'ap.ecommerceAdminInertia.table.test-users.filters', static fn ( array $filters ): array => [ ...$filters, [ 'key' => 'vip', 'label' => 'VIP', 'type' => 'boolean', 'apply' => static fn ( $query, $value ) => $query->where( 'name', 'like', 'Ada%' ) ] ] );
    addFilter( 'ap.ecommerceAdminInertia.table.testUsers.bulkActions', static fn ( array $actions ): array => [ ...$actions, [ 'key' => 'broken' ] ] );

    try {
        $this->actingAs( $this->admin )
            ->get( '/ecommerce-admin/test-users?filters[vip]=1' )
            ->assertInertia( fn ( Assert $page ) => $page
                ->where( 'table.columns.4.key', 'id' )
                ->where( 'table.filters.2.options', [ [ 'value' => '1', 'label' => 'Yes' ], [ 'value' => '0', 'label' => 'No' ] ] )
                ->has( 'table.rows', 1 )
                ->where( 'table.bulkActions', fn ( $actions ): bool => ! in_array( 'broken', collect( $actions )->pluck( 'key' )->all(), true ) ) );
    } finally {
        removeAllFilters( 'ap.ecommerceAdminInertia.table.testUsers.columns' );
        removeAllFilters( 'ap.ecommerceAdminInertia.table.test-users.filters' );
        removeAllFilters( 'ap.ecommerceAdminInertia.table.testUsers.bulkActions' );
    }
} );

it( 'offers only the bulk actions the user may run, with a token for each that confirms', function (): void {
    $this->actingAs( $this->admin )
        ->get( '/ecommerce-admin/test-users' )
        ->assertInertia( fn ( Assert $page ) => $page
            ->where( 'table.bulkActions', fn ( $actions ): bool => [ 'touch', 'export' ] === collect( $actions )->pluck( 'key' )->all() )
            ->where( 'table.bulkActions.0.token', null )
            ->where( 'table.bulkActions.1.download', true ) );

    grantAbilities( [ 'customer.delete' ] );

    $this->actingAs( $this->admin )
        ->get( '/ecommerce-admin/test-users' )
        ->assertInertia( fn ( Assert $page ) => $page
            ->where( 'table.bulkActions.1.key', 'delete' )
            ->where( 'table.bulkActions.1.confirm', 'Delete them?' )
            ->where( 'table.bulkActions.1.token', fn ( string $token ): bool => 3 === count( explode( '.', $token ) ) ) );
} );

it( 'runs a bulk action on the selected rows and sends the user back with its toast', function (): void {
    $this->actingAs( $this->admin )
        ->from( '/ecommerce-admin/test-users?sort=email' )
        ->post( '/ecommerce-admin/test-users/bulk', [ 'action' => 'touch', 'selected' => [ $this->admin->id, '2', 'x', -1 ] ] )
        ->assertStatus( 303 )
        ->assertRedirect( '/ecommerce-admin/test-users?sort=email' );

    $this->actingAs( $this->admin )
        ->get( '/ecommerce-admin/test-users' )
        ->assertInertia( fn ( Assert $page ) => $page->where( 'ecommerceAdmin.toasts.0', [ 'title' => 'Touched 2.', 'description' => null, 'color' => 'success' ] ) );
} );

it( 'acts on every row matching the filters the client sends', function (): void {
    grantAbilities( [ 'customer.delete' ] );
    $this->actingAs( $this->admin );
    $token = ( new UsersTable() )->props( new TableState() )['bulkActions'][1]['token'];

    $this->actingAs( $this->admin )
        ->post( '/ecommerce-admin/test-users/bulk', [ 'action' => 'delete', 'all_matching' => true, 'filters' => [ 'domain' => 'example.test' ], 'token' => $token ] )
        ->assertStatus( 303 );

    expect( User::query()->pluck( 'name' )->all() )->toBe( [ 'Cal Other' ] )
        ->and( session( 'ecommerce-admin-inertia.toasts' )[0]['title'] )->toBe( 'Deleted 2. 1 row skipped because you may not change it.' );
} );

it( 'warns when nothing is selected', function (): void {
    $this->actingAs( $this->admin )->post( '/ecommerce-admin/test-users/bulk', [ 'action' => 'touch', 'selected' => [] ] )->assertStatus( 303 );

    expect( session( 'ecommerce-admin-inertia.toasts' )[0] )->toMatchArray( [ 'title' => 'Select at least one row first.', 'color' => 'warning' ] );
} );

it( 'refuses an unknown action, a malformed one, and one the user may not run', function (): void {
    $this->actingAs( $this->admin )->post( '/ecommerce-admin/test-users/bulk', [ 'action' => 'nope', 'selected' => [ 1 ] ] )->assertForbidden();
    $this->actingAs( $this->admin )->post( '/ecommerce-admin/test-users/bulk', [ 'action' => 'delete', 'selected' => [ 1 ] ] )->assertForbidden();
    $this->actingAs( $this->admin )->postJson( '/ecommerce-admin/test-users/bulk', [ 'selected' => 'all' ] )->assertJsonValidationErrors( [ 'action', 'selected' ] );

    expect( User::query()->count() )->toBe( 3 );
} );

it( 'runs a confirmed action once per token and refuses a missing or forged one', function (): void {
    grantAbilities( [ 'customer.delete' ] );
    $bea   = User::query()->where( 'name', 'Bea Buyer' )->firstOrFail();
    $cal   = User::query()->where( 'name', 'Cal Other' )->firstOrFail();
    $this->actingAs( $this->admin );
    $token = ( new UsersTable() )->props( new TableState() )['bulkActions'][1]['token'];

    $this->actingAs( $this->admin )->post( '/ecommerce-admin/test-users/bulk', [ 'action' => 'delete', 'selected' => [ $bea->id ] ] );
    expect( session( 'ecommerce-admin-inertia.toasts' )[0]['title'] )->toBe( 'This action has expired.' );

    $this->actingAs( $this->admin )->post( '/ecommerce-admin/test-users/bulk', [ 'action' => 'delete', 'selected' => [ $bea->id ], 'token' => $token . 'x' ] );
    expect( User::query()->count() )->toBe( 3 );

    $this->actingAs( $this->admin )->post( '/ecommerce-admin/test-users/bulk', [ 'action' => 'delete', 'selected' => [ $bea->id ], 'token' => $token ] );
    $this->actingAs( $this->admin )->post( '/ecommerce-admin/test-users/bulk', [ 'action' => 'delete', 'selected' => [ $cal->id ], 'token' => $token ] );

    expect( UsersTable::$deleted )->toBe( [ [ $bea->id ] ] )
        ->and( collect( session( 'ecommerce-admin-inertia.toasts' ) )->last()['title'] )->toBe( 'That action was already submitted.' )
        ->and( User::query()->whereKey( $cal->id )->exists() )->toBeTrue();
} );

it( 'caps the keys a selection may hold', function (): void {
    config()->set( 'artisanpack.ecommerce-admin-inertia.tables.max_selection', 2 );
    $table = new UsersTable();

    expect( $table->maxSelection() )->toBe( 2 )
        ->and( $table->normalizedSelection( [ 3, '3', 4, 5 ] ) )->toBe( [ 3, 4 ] )
        ->and( ( new UsersTable() )->selectionQuery( new TableState(), [ 1, 2, 3 ], false )->count() )->toBe( 2 );
} );

it( 'exports the filtered rows as CSV, neutralizing formulas and keeping unlisted columns', function (): void {
    $response = $this->actingAs( $this->admin )
        ->get( '/ecommerce-admin/test-users/export?filters[domain]=example.test' )
        ->assertOk()
        ->assertHeader( 'Content-Type', 'text/csv; charset=UTF-8' )
        ->assertHeaderMissing( ResourceTable::TRUNCATED_HEADER );

    $csv = (string) $response->getContent();

    expect( $response->headers->get( 'Content-Disposition' ) )->toMatch( '/^attachment; filename="test-users-\d{4}-\d{2}-\d{2}-\d{6}\.csv"$/' )
        ->and( $csv )->toStartWith( "\xEF\xBB\xBFName,Email,Joined,Secret\n" )
        ->toContain( '"Ada Admin",ada@example.test,' )
        ->toContain( ',hidden' )
        ->not->toContain( 'cal@other.test' );
} );

it( 'cuts an export short at export_max_rows and says so in a header', function (): void {
    config()->set( 'artisanpack.ecommerce-admin-inertia.tables.export_max_rows', 2 );

    $response = $this->actingAs( $this->admin )->get( '/ecommerce-admin/test-users/export' )->assertHeader( ResourceTable::TRUNCATED_HEADER, '2' );

    expect( substr_count( (string) $response->getContent(), "\n" ) )->toBe( 3 );
} );

it( 'downloads the selection with the export bulk action', function (): void {
    $response = $this->actingAs( $this->admin )
        ->post( '/ecommerce-admin/test-users/bulk', [ 'action' => 'export', 'selected' => [ $this->admin->id ] ] )
        ->assertOk();

    expect( (string) $response->getContent() )->toContain( 'Ada Admin' )->not->toContain( 'Bea Buyer' );
} );

it( 'counts bulk actions toward the mutation limiter and exports as reads', function (): void {
    config()->set( 'artisanpack.ecommerce.rate_limits.admin.mutate.per_user', 1 );

    $this->actingAs( $this->admin )->get( '/ecommerce-admin/test-users/export' )->assertOk();
    $this->actingAs( $this->admin )->get( '/ecommerce-admin/test-users/export' )->assertOk();
    $this->actingAs( $this->admin )->postJson( '/ecommerce-admin/test-users/bulk', [ 'action' => 'touch', 'selected' => [ 1 ] ] )->assertRedirect();
    $this->actingAs( $this->admin )->postJson( '/ecommerce-admin/test-users/bulk', [ 'action' => 'touch', 'selected' => [ 1 ] ] )->assertStatus( 429 );

    RateLimiter::clear( 'ecommerce.admin.mutate' );
} );

it( 'adds the denied note only when rows were skipped', function (): void {
    expect( ResourceTable::withDeniedNote( 'Done.', 0 ) )->toBe( 'Done.' )
        ->and( ResourceTable::withDeniedNote( 'Done.', 3 ) )->toBe( 'Done. 3 rows skipped because you may not change them.' );
} );
