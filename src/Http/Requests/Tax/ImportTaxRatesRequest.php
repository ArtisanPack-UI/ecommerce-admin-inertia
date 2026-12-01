<?php

/**
 * Request to check or apply a tax rates CSV.
 *
 * @package    ArtisanPack_UI
 * @subpackage EcommerceAdminInertia
 *
 * @since      1.0.0
 */

declare( strict_types=1 );

namespace ArtisanPackUI\EcommerceAdminInertia\Http\Requests\Tax;

use ArtisanPackUI\Ecommerce\Models\TaxRate;
use ArtisanPackUI\EcommerceAdminInertia\Support\Csv;
use ArtisanPackUI\EcommerceAdminInertia\Support\TaxRateImport;
use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Gate;

/**
 * A multipart upload of a rates CSV (`rates_csv`), for the dry run or the
 * apply (which also sends `token`). Needs `create` on tax rates.
 *
 * @package    ArtisanPack_UI
 * @subpackage EcommerceAdminInertia
 *
 * @since      1.0.0
 */
class ImportTaxRatesRequest extends FormRequest
{
    /**
     * Whether the user may import rates.
     *
     * @since 1.0.0
     *
     * @return bool
     */
    public function authorize(): bool
    {
        return Gate::forUser( $this->user() )->allows( 'create', TaxRate::class );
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
            TaxRateImport::FIELD => [ 'required', 'file', 'mimes:' . implode( ',', Csv::MIMES ), 'max:' . TaxRateImport::MAX_UPLOAD_KB ],
        ];
    }

    /**
     * The attribute names.
     *
     * @since 1.0.0
     *
     * @return array<string, string>
     */
    public function attributes(): array
    {
        return [ TaxRateImport::FIELD => __( 'CSV file' ) ];
    }

    /**
     * The uploaded file.
     *
     * @since 1.0.0
     *
     * @return UploadedFile
     */
    public function csv(): UploadedFile
    {
        $file = $this->file( TaxRateImport::FIELD );

        return $file instanceof UploadedFile ? $file : abort( 422 );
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
