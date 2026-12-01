<?php

/**
 * Reset setting request.
 *
 * @package    ArtisanPack_UI
 * @subpackage EcommerceAdminInertia
 *
 * @since      1.0.0
 */

declare( strict_types=1 );

namespace ArtisanPackUI\EcommerceAdminInertia\Http\Requests\Settings;

/**
 * Resets one setting of the group to its configured default: `key`, the
 * setting key. Needs `settings.view` and `settings.update`.
 *
 * @package    ArtisanPack_UI
 * @subpackage EcommerceAdminInertia
 *
 * @since      1.0.0
 */
class ResetSettingRequest extends SettingsRequest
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
            'key' => [ 'required', 'string', 'max:191' ],
        ];
    }

    /**
     * The setting key.
     *
     * @since 1.0.0
     *
     * @return string
     */
    public function settingKey(): string
    {
        return (string) $this->validated( 'key' );
    }
}
