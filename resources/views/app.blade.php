{{--
    The admin's Inertia root view.

    Every admin page renders into this view (`inertia.root_view`). It loads
    the Vite entry in `inertia.entry`, which boots Inertia with the admin's
    page resolver from @artisanpack-ui/ecommerce-admin-react or -vue, and
    embeds the current locale's translations for `__()` and
    `trans_choice()` from @artisanpack-ui/ecommerce-admin-core. Inertia
    visits between admin pages reuse both.

    `dir` follows the locale: right-to-left languages (Arabic, Hebrew,
    Persian, Urdu, ...) get `dir="rtl"`.

    The Vite entries are `inertia.entry`, filterable with
    `ap.ecommerceAdminInertia.layout.viteEntries` (add the host's own
    stylesheet, for example).

    Publish with `php artisan vendor:publish --tag=ecommerce-admin-inertia-views`.

    @package    ArtisanPack_UI
    @subpackage EcommerceAdminInertia

    @since      1.0.0
--}}
@php
    use ArtisanPackUI\EcommerceAdminInertia\Support\Translations;

    $entry = (string) config( 'artisanpack.ecommerce-admin-inertia.inertia.entry', 'resources/js/ecommerce-admin.tsx' );
    $stack = (string) config( 'artisanpack.ecommerce-admin-inertia.inertia.stack', 'react' );

    $viteEntries = array_values( array_filter(
        (array) applyFilters( 'ap.ecommerceAdminInertia.layout.viteEntries', [ $entry ] ),
        static fn ( mixed $viteEntry ): bool => is_string( $viteEntry ) && '' !== $viteEntry,
    ) );
@endphp
<!DOCTYPE html>
<html lang="{{ Translations::htmlLang() }}" dir="{{ Translations::direction() }}">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <meta name="csrf-token" content="{{ csrf_token() }}">
    <title inertia>{{ __( 'Store admin' ) }} &middot; {{ config( 'app.name' ) }}</title>
    <script type="application/json" id="ecommerce-admin-translations">{!! Translations::json() !!}</script>
    @if ( 'react' === $stack )
        @viteReactRefresh
    @endif
    @if ( [] !== $viteEntries )
        @vite( $viteEntries )
    @endif
    @inertiaHead
</head>
<body class="ecommerce-admin">
    @inertia
</body>
</html>
