# ArtisanPack UI Ecommerce Admin (Inertia)

The ArtisanPack UI ecommerce admin for Inertia apps, with React and Vue front ends. It is the Inertia port of [`ecommerce-admin-livewire`](https://github.com/ArtisanPack-UI/ecommerce-admin-livewire) and keeps the same screens, designs, routes and configuration.

Matches `ecommerce-admin-livewire` 2.0.0 design.

The admin ships as four packages that share one version number:

| Package | Registry | What it holds |
|---|---|---|
| `artisanpack-ui/ecommerce-admin-inertia` | Composer (this repo) | Routes, controllers, props, registries, JSON routes, the install command, the root view and the satellite descriptor |
| `@artisanpack-ui/ecommerce-admin-core` | npm (this repo, `packages/ecommerce-admin-core`) | Prop types, the admin stylesheet, translations, money helpers, client hook names and registry contracts |
| `@artisanpack-ui/ecommerce-admin-react` | npm ([ecommerce-admin-react](https://github.com/ArtisanPack-UI/ecommerce-admin-react)) | The React pages, built on `@artisanpack-ui/react` |
| `@artisanpack-ui/ecommerce-admin-vue` | npm ([ecommerce-admin-vue](https://github.com/ArtisanPack-UI/ecommerce-admin-vue)) | The Vue pages, built on `@artisanpack-ui/vue` |

## Requirements

- PHP 8.3+, Laravel 12 or 13
- `artisanpack-ui/ecommerce` 1.x
- `inertiajs/inertia-laravel` 2.x or 3.x

## Installation

```bash
composer require artisanpack-ui/ecommerce-admin-inertia
php artisan ecommerce-admin-inertia:install --stack=react
```

The install command publishes the config and the root view, and prints the npm packages, the Vite entry and the page-resolver lines to add. See the [documentation](https://docs.artisanpackui.dev/ecommerce-admin-inertia/home) (source in [`docs/`](docs/home.md)).

## Contributing

See [CONTRIBUTING.md](CONTRIBUTING.md).

## License

MIT. See [LICENSE](LICENSE).
