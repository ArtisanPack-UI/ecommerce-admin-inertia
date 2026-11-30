<?php

/**
 * Navigation presenter.
 *
 * @package    ArtisanPack_UI
 * @subpackage EcommerceAdminInertia
 *
 * @since      1.0.0
 */

declare( strict_types=1 );

namespace ArtisanPackUI\EcommerceAdminInertia\Inertia\Presenters;

use ArtisanPackUI\EcommerceAdminInertia\Spotlight\AdminSpotlight;
use ArtisanPackUI\EcommerceAdminInertia\Support\AdminNav;
use ArtisanPackUI\EcommerceAdminInertia\Support\NavBadges;
use Illuminate\Contracts\Auth\Authenticatable;
use Illuminate\Http\Request;
use Throwable;

/**
 * The sidebar navigation as props: what ecommerce-admin-livewire's
 * `Navigation` component renders.
 *
 * Sections come in position order, without empty ones. Each entry carries
 * its URL, whether it is the current page (one entry at most), its badge
 * count and the count's description, the badge tone (primary for orders to
 * ship, warning for low stock, neutral otherwise) and its accessible name
 * ("Orders (12 orders awaiting fulfillment)"). Core Heroicon names become
 * the design system's Lucide names.
 *
 * @package    ArtisanPack_UI
 * @subpackage EcommerceAdminInertia
 *
 * @since      1.0.0
 */
final class NavigationPresenter
{
    /**
     * The navigation sections for a user.
     *
     * @since 1.0.0
     *
     * @param  Authenticatable|null  $user     The user.
     * @param  string|null           $pageUrl  The page the navigation is drawn for; the current request when null.
     *
     * @return array<int, array{key: string, label: string|null, items: array<int, array<string, mixed>>}>
     */
    public static function sections( ?Authenticatable $user, ?string $pageUrl = null ): array
    {
        $activeKey = self::activeKey( $pageUrl );
        $sections  = [];

        foreach ( AdminNav::grouped( $user ) as $sectionKey => $section ) {
            $items = [];

            foreach ( $section['items'] as $item ) {
                $items[] = self::item( $item, $item['key'] === $activeKey );
            }

            $sections[] = [
                'key'   => (string) $sectionKey,
                'label' => $section['label'],
                'items' => $items,
            ];
        }

        return $sections;
    }

    /**
     * The key of the entry for a page, if any: the entry whose route the page
     * is, or the index or show route of the page's area.
     *
     * @since 1.0.0
     *
     * @param  string|null  $pageUrl  A URL on this site; the current request when null.
     *
     * @return string|null
     */
    public static function activeKey( ?string $pageUrl = null ): ?string
    {
        $routeName = null === $pageUrl ? null : self::routeNameFor( $pageUrl );

        if ( null !== $pageUrl && null === $routeName ) {
            return null;
        }

        foreach ( AdminNav::items() as $item ) {
            $active = null === $routeName ? AdminNav::isActive( $item ) : self::routeMatches( $item, $routeName );

            if ( $active ) {
                return $item['key'];
            }
        }

        return null;
    }

    /**
     * One entry as props.
     *
     * @since 1.0.0
     *
     * @param  array<string, mixed>  $item    The AdminNav entry.
     * @param  bool                  $active  Whether it is the current page.
     *
     * @return array{key: string, label: string, icon: string, url: string, active: bool, badgeCount: int|null, badgeLabel: string|null, badgeTone: string|null, accessibleName: string}
     */
    public static function item( array $item, bool $active ): array
    {
        // A registry entry carries its count; a core entry names a badge.
        $count = $item['badgeCount'] ?? ( null === $item['badge'] ? null : NavBadges::count( $item['badge'] ) );
        $count = null !== $count && $count > 0 ? (int) $count : null;
        $label = null === $count ? null : NavBadges::describe( $item['badge'] ?? $item['key'], $count );

        return [
            'key'            => (string) $item['key'],
            'label'          => (string) $item['label'],
            'icon'           => AdminSpotlight::icon( $item['icon'] ) ?? (string) $item['icon'],
            'url'            => AdminNav::url( $item ),
            'active'         => $active,
            'badgeCount'     => $count,
            'badgeLabel'     => $label,
            'badgeTone'      => null === $count ? null : NavBadges::tone( $item['badge'] ),
            'accessibleName' => null === $label ? (string) $item['label'] : __( ':label (:badge)', [ 'label' => $item['label'], 'badge' => $label ] ),
        ];
    }

    /**
     * The name of the route a URL on this site resolves to.
     *
     * @since 1.0.0
     *
     * @param  string  $url  The URL.
     *
     * @return string|null
     */
    private static function routeNameFor( string $url ): ?string
    {
        $host = parse_url( $url, PHP_URL_HOST );

        if ( null !== $host && false !== $host && $host !== request()->getHost() ) {
            return null;
        }

        try {
            return app( 'router' )->getRoutes()->match( Request::create( $url ) )->getName();
        } catch ( Throwable ) {
            return null;
        }
    }

    /**
     * Whether an entry is active for a route name, as {@see AdminNav::isActive()} decides.
     *
     * @since 1.0.0
     *
     * @param  array<string, mixed>  $item       The entry.
     * @param  string                $routeName  The page's route name.
     *
     * @return bool
     */
    private static function routeMatches( array $item, string $routeName ): bool
    {
        $route = (string) $item['route'];

        if ( $route === $routeName ) {
            return true;
        }

        $base = (string) preg_replace( '/\.(index|show)$/', '', $route );

        return $base !== $route && str_starts_with( $routeName, $base . '.' );
    }
}
