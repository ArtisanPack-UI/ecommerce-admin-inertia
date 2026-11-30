<?php

/**
 * Request to revoke a license key.
 *
 * @package    ArtisanPack_UI
 * @subpackage EcommerceAdminInertia
 *
 * @since      1.0.0
 */

declare( strict_types=1 );

namespace ArtisanPackUI\EcommerceAdminInertia\Http\Requests\Catalog;

use ArtisanPackUI\Ecommerce\Models\LicenseKey;
use Illuminate\Support\Facades\Gate;

/**
 * Revokes a license key (`licenseKey.revoke` on it) with an optional
 * `reason` and the confirmation's `token`.
 *
 * @package    ArtisanPack_UI
 * @subpackage EcommerceAdminInertia
 *
 * @since      1.0.0
 */
class RevokeLicenseKeyRequest extends CatalogRequest
{
    /**
     * The key, or null when it is gone.
     *
     * @since 1.0.0
     *
     * @return LicenseKey|null
     */
    public function licenseKey(): ?LicenseKey
    {
        return LicenseKey::query()->find( (int) $this->route( 'key' ) );
    }

    /**
     * Whether the user may revoke the key.
     *
     * @since 1.0.0
     *
     * @return bool
     */
    public function authorize(): bool
    {
        $key = $this->licenseKey();

        return $this->allows( 'licenseKey.revoke' ) && ( null === $key || Gate::forUser( $this->user() )->allows( 'revoke', $key ) );
    }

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
            'reason' => [ 'nullable', 'string', 'max:500' ],
            'token'  => [ 'required', 'string' ],
        ];
    }

    /**
     * The field names in messages.
     *
     * @since 1.0.0
     *
     * @return array<string, string>
     */
    public function attributes(): array
    {
        return [ 'reason' => __( 'reason' ) ];
    }
}
