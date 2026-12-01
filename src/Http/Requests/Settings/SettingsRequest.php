<?php

/**
 * Settings write request.
 *
 * @package    ArtisanPack_UI
 * @subpackage EcommerceAdminInertia
 *
 * @since      1.0.0
 */

declare( strict_types=1 );

namespace ArtisanPackUI\EcommerceAdminInertia\Http\Requests\Settings;

use ArtisanPackUI\Ecommerce\Models\EcommerceSetting;
use ArtisanPackUI\EcommerceAdminInertia\Inertia\Presenters\SettingsPresenter;
use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Support\Facades\Gate;
use Symfony\Component\HttpKernel\Exception\NotFoundHttpException;

/**
 * A write on one settings tab (`{group}` in the route).
 *
 * Authorizes before validating, as the Livewire screen did: the user needs
 * `settings.view` and `settings.update`, and anyone else gets a 403 whatever
 * they sent. A tab the user can't see answers 404. The settings values
 * themselves are validated by the engine's `SettingsRepository`, with each
 * definition's rules.
 *
 * @package    ArtisanPack_UI
 * @subpackage EcommerceAdminInertia
 *
 * @since      1.0.0
 */
abstract class SettingsRequest extends FormRequest
{
    /**
     * The open tab.
     *
     * @since 1.0.0
     *
     * @throws NotFoundHttpException For a tab the user can't see.
     *
     * @return array{key: string, label: string, description: string|null, kind: string, component: string|null, position: int}
     */
    public function tab(): array
    {
        $tab = SettingsPresenter::tab( (string) $this->route( 'group' ), $this->user() );

        if ( null === $tab ) {
            throw new NotFoundHttpException();
        }

        return $tab;
    }

    /**
     * Whether the user may view and update the settings.
     *
     * @since 1.0.0
     *
     * @return bool
     */
    public function authorize(): bool
    {
        $gate = Gate::forUser( $this->user() );

        return $gate->allows( 'view', EcommerceSetting::class ) && $gate->allows( 'update', EcommerceSetting::class );
    }

    /**
     * Answers 403 with the admin's message.
     *
     * @since 1.0.0
     *
     * @throws AuthorizationException Always.
     *
     * @return void
     */
    protected function failedAuthorization(): void
    {
        throw new AuthorizationException( __( 'You are not allowed to do that.' ) );
    }
}
