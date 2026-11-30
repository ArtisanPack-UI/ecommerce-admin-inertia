<?php

/**
 * Save settings request.
 *
 * @package    ArtisanPack_UI
 * @subpackage EcommerceAdminInertia
 *
 * @since      1.0.0
 */

declare( strict_types=1 );

namespace ArtisanPackUI\EcommerceAdminInertia\Http\Requests\Settings;

/**
 * Saves a settings group: `form` keyed by field name (the setting key with
 * `__` for dots, as the page's `form` prop sends it), and
 * `confirm_base_currency` once the base-currency change was confirmed.
 * Needs `settings.view` and `settings.update`.
 *
 * @package    ArtisanPack_UI
 * @subpackage EcommerceAdminInertia
 *
 * @since      1.0.0
 */
class SaveSettingsRequest extends SettingsRequest
{
    /**
     * The validation rules.
     *
     * @since 1.0.0
     *
     * @return array<string, mixed>
     */
    public function rules(): array
    {
        return [
            'form'                  => [ 'present', 'array' ],
            'confirm_base_currency' => [ 'sometimes', 'boolean' ],
        ];
    }

    /**
     * The submitted form.
     *
     * @since 1.0.0
     *
     * @return array<string, mixed>
     */
    public function form(): array
    {
        return (array) $this->validated( 'form', [] );
    }

    /**
     * Whether the base-currency change was confirmed.
     *
     * @since 1.0.0
     *
     * @return bool
     */
    public function confirmsBaseCurrency(): bool
    {
        return $this->boolean( 'confirm_base_currency' );
    }
}
