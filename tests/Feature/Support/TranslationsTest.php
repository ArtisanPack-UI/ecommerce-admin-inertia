<?php

declare( strict_types=1 );

use ArtisanPackUI\EcommerceAdminInertia\Support\Translations;

/**
 * A string from a locale's catalogue.
 *
 * @param  string  $locale  The locale.
 * @param  string  $key     The key.
 *
 * @return string
 */
function catalogueLine( string $locale, string $key ): string
{
    return json_decode( (string) file_get_contents( dirname( __DIR__, 3 ) . '/lang/' . $locale . '.json' ), true )[ $key ];
}

it( 'builds the locale\'s catalogue from the admin\'s keys', function (): void {
    $catalogue = Translations::catalogue( 'de' );

    expect( $catalogue['Orders'] )->toBe( catalogueLine( 'de', 'Orders' ) )
        ->and( count( $catalogue ) )->toBeGreaterThan( 1000 );
} );

it( 'leaves English out: every value is its key', function (): void {
    expect( Translations::catalogue( 'en' ) )->toBe( [] )
        ->and( Translations::json( 'en' ) )->toBe( '{}' );
} );

it( 'applies a host override from lang/vendor/ecommerce-admin', function (): void {
    $directory = $this->app->langPath( 'vendor/ecommerce-admin' );
    @mkdir( $directory, 0777, true );
    file_put_contents( $directory . '/fr.json', json_encode( [ 'Orders' => 'Les commandes' ] ) );

    app( 'translator' )->setLoaded( [] );
    $this->app['translator']->getLoader()->addJsonPath( $directory );

    try {
        expect( Translations::catalogue( 'fr' )['Orders'] )->toBe( 'Les commandes' );
    } finally {
        @unlink( $directory . '/fr.json' );
    }
} );

it( 'keeps out strings that are not the admin\'s', function (): void {
    expect( Translations::catalogue( 'es' ) )->not->toHaveKey( 'validation.required' );
} );

it( 'encodes the catalogue so it cannot close its script element', function (): void {
    $directory = $this->app->langPath( 'vendor/ecommerce-admin' );
    @mkdir( $directory, 0777, true );
    file_put_contents( $directory . '/it.json', json_encode( [ 'Orders' => '</script><script>alert(1)</script>' ] ) );
    $this->app['translator']->getLoader()->addJsonPath( $directory );

    try {
        $json = Translations::json( 'it' );

        expect( $json )->not->toContain( '</script>' )
            ->and( json_decode( $json, true )['Orders'] )->toBe( '</script><script>alert(1)</script>' );
    } finally {
        @unlink( $directory . '/it.json' );
    }
} );

it( 'reports the text direction and HTML lang of a locale', function ( string $locale, string $direction, string $lang ): void {
    expect( Translations::direction( $locale ) )->toBe( $direction )
        ->and( Translations::htmlLang( $locale ) )->toBe( $lang );
} )->with( [
    'English'              => [ 'en', 'ltr', 'en' ],
    'Arabic'               => [ 'ar', 'rtl', 'ar' ],
    'Hebrew with a region' => [ 'he_IL', 'rtl', 'he-IL' ],
    'Brazilian Portuguese' => [ 'pt_BR', 'ltr', 'pt-BR' ],
    'Simplified Chinese'   => [ 'zh_CN', 'ltr', 'zh-CN' ],
] );
