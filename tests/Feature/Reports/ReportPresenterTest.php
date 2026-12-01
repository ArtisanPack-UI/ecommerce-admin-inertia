<?php

declare( strict_types=1 );

use ArtisanPackUI\EcommerceAdminInertia\Support\ReportPresenter;

afterEach( function (): void {
    removeAllFilters( 'ap.ecommerceAdminInertia.reports.topProducts.table' );
    removeAllFilters( 'ap.ecommerceAdminInertia.reports.sales.table' );
} );

it( 'filters a report table under the camelCase report name', function (): void {
    addFilter( 'ap.ecommerceAdminInertia.reports.topProducts.table', static function ( array $table, array $result ): array {
        $table['seen'][] = $result['marker'];

        return $table;
    }, 10, 2 );

    expect( ReportPresenter::tableHook( 'top-products' ) )->toBe( 'ap.ecommerceAdminInertia.reports.topProducts.table' )
        ->and( ReportPresenter::table( 'top-products', [ 'rows' => [], 'marker' => 'camel' ] )['seen'] ?? [] )->toBe( [ 'camel' ] );
} );

it( 'runs a single-word report hook once', function (): void {
    addFilter( 'ap.ecommerceAdminInertia.reports.sales.table', static function ( array $table ): array {
        $table['seen'][] = 'sales';

        return $table;
    } );

    expect( ReportPresenter::table( 'sales', [ 'rows' => [] ] )['seen'] ?? [] )->toBe( [ 'sales' ] );
} );

it( 'strips markup from chart labels', function (): void {
    $chart = [ 'type' => 'bar', 'title' => 'Net revenue', 'categories' => [ '<img src=x onerror=alert(1)>Mug', 'Cup <b>' ], 'series' => [ [ 'name' => 'Net revenue', 'data' => [ 12.5, 25.0 ] ] ], 'raw' => [ 1_250, 2_500 ], 'money' => true, 'summary' => '' ];

    expect( ReportPresenter::bars( $chart, 'USD' ) )->toBe( [
        [ 'name' => 'Mug', 'value' => '$12.50', 'percent' => 50.0 ],
        [ 'name' => 'Cup', 'value' => '$25.00', 'percent' => 100.0 ],
    ] );

    $plot = ReportPresenter::plot( [ ...$chart, 'type' => 'area' ], 'USD' );

    expect( array_column( $plot['marks'], 'title' ) )->toBe( [ 'Mug', 'Cup' ] )
        ->and( $plot['marks'][1]['body'] )->toBe( '$25' );
} );

it( 'keeps about eight x-axis labels on a long range', function (): void {
    $plot = ReportPresenter::plot( [
        'type'       => 'area',
        'categories' => array_map( static fn ( int $day ): string => 'Day ' . $day, range( 1, 30 ) ),
        'series'     => [ [ 'name' => 'Orders', 'data' => range( 1, 30 ) ] ],
        'money'      => false,
    ], 'USD' );

    expect( $plot['categories'] )->toHaveCount( 8 )
        ->and( $plot['marks'] )->toHaveCount( 30 );
} );

it( 'draws the same geometry as the design-system chart', function (): void {
    $plot = ReportPresenter::plot( [
        'type'       => 'area',
        'categories' => [ 'Mon', 'Tue', 'Wed' ],
        'series'     => [ [ 'name' => 'Orders', 'data' => [ 0, 5, 10 ] ] ],
        'money'      => false,
    ], 'USD' );

    expect( $plot )->toMatchArray( [ 'type' => 'area', 'width' => 960, 'height' => 280, 'left' => '40.0', 'right' => '952.0', 'tickX' => '32.0', 'labelY' => '274.0' ] )
        ->and( array_column( $plot['ticks'], 'label' ) )->toBe( [ '0', '2', '4', '6', '8', '10' ] )
        ->and( $plot['lines'] )->toBe( [ [ 'series' => 1, 'd' => 'M40.0,256.0 L496.0,134.0 L952.0,12.0' ] ] )
        ->and( $plot['areas'][0]['d'] )->toBe( 'M40.0,256.0 L496.0,134.0 L952.0,12.0 L952.0,256.0 L40.0,256.0 Z' )
        ->and( $plot['points'][1] )->toBe( [ 'index' => 1, 'x' => '496.0', 'top' => '12.0', 'bottom' => '256.0', 'dots' => [ [ 'series' => 1, 'cx' => '496.0', 'cy' => '134.0' ] ] ] )
        ->and( $plot['marks'][0] )->toMatchArray( [ 'x' => '40.0', 'width' => '228.0', 'label' => 'Mon: 0' ] );
} );

it( 'writes chart numbers in the app locale', function (): void {
    app()->setLocale( 'de' );

    $plot = ReportPresenter::plot( [
        'type'       => 'area',
        'categories' => [ 'Mo', 'Di' ],
        'series'     => [ [ 'name' => 'Diese Periode', 'data' => [ 1500.5, 12500.0 ] ], [ 'name' => 'Vorperiode', 'data' => [ 900.0, 1000.0 ] ] ],
        'money'      => false,
    ], 'EUR' );

    expect( $plot['marks'][0]['body'] )->toBe( 'Diese Periode 1.500,5 · Vorperiode 900' )
        ->and( $plot['marks'][1]['label'] )->toBe( 'Di: Diese Periode 12.500, Vorperiode 1.000' )
        ->and( array_column( $plot['ticks'], 'label' ) )->toContain( '10.000' );
} );

it( 'keeps adjacent y-axis labels apart on a tiny money range', function (): void {
    $plot = ReportPresenter::plot( [
        'type'       => 'area',
        'categories' => [ 'Mar 1', 'Mar 2' ],
        'series'     => [ [ 'name' => 'Net revenue', 'data' => [ 0, 0.01 ] ] ],
        'money'      => true,
    ], 'USD' );

    $labels = array_column( $plot['ticks'], 'label' );

    expect( $labels )->toBe( array_values( array_unique( $labels ) ) )
        ->and( $labels[0] )->toBe( '$0' );
} );

it( 'keeps the full precision of three-decimal currencies in chart values', function (): void {
    $plot = ReportPresenter::plot( [
        'type'       => 'area',
        'categories' => [ 'Mar 1' ],
        'series'     => [ [ 'name' => 'Net revenue', 'data' => [ 1.234 ] ] ],
        'money'      => true,
    ], 'KWD' );

    expect( $plot['marks'][0]['body'] )->toContain( '1.234' );
} );

it( 'treats refunds going down as good news', function (): void {
    $kpis = collect( ReportPresenter::kpis( 'sales', [
        'totals'   => [ 'net' => 900, 'orders' => 4, 'refunds' => 100 ],
        'previous' => [ 'totals' => [ 'net' => 1_000, 'orders' => 4, 'refunds' => 200 ] ],
    ] ) )->keyBy( 'key' );

    expect( $kpis['refunds']['tone'] )->toBe( 'good' )
        ->and( $kpis['net']['tone'] )->toBe( 'bad' )
        ->and( $kpis['orders']['tone'] )->toBe( 'flat' );
} );

it( 'skips the change when a filtered total is not numeric', function (): void {
    $kpis = ReportPresenter::kpis( 'sales', [
        'totals'   => [ 'net' => 'n/a', 'orders' => 4 ],
        'previous' => [ 'totals' => [ 'net' => 100, 'orders' => 2 ] ],
    ] );

    expect( collect( $kpis )->firstWhere( 'key', 'net' )['change'] )->toBeNull()
        ->and( collect( $kpis )->firstWhere( 'key', 'orders' )['change'] )->toBe( 100.0 );
} );
