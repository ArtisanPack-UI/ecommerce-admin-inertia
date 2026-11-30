<?php

/**
 * Request to create or edit a digital file.
 *
 * @package    ArtisanPack_UI
 * @subpackage EcommerceAdminInertia
 *
 * @since      1.0.0
 */

declare( strict_types=1 );

namespace ArtisanPackUI\EcommerceAdminInertia\Http\Requests\Catalog;

use ArtisanPackUI\Ecommerce\Models\DigitalFile;
use ArtisanPackUI\Ecommerce\Models\Product;
use ArtisanPackUI\Ecommerce\Models\ProductVariant;
use ArtisanPackUI\EcommerceAdminInertia\Support\DigitalDisks;
use Illuminate\Support\Facades\Gate;
use Illuminate\Validation\Rule;

/**
 * Creates or edits a digital file: `product_id` (and optionally one of its
 * variants, `product_variant_id`), `label`, `version`, `is_streaming_only`,
 * `is_archived`, and its `source`: a `disk` and relative `path`, or a
 * private media-library item (`media_id`) the user may view.
 *
 * The engine tells buyers whenever a saved version changes, including to
 * nothing, so a version can be changed but not cleared.
 *
 * @package    ArtisanPack_UI
 * @subpackage EcommerceAdminInertia
 *
 * @since      1.0.0
 */
class SaveDigitalFileRequest extends CatalogRequest
{
    /**
     * The file being edited, or null when creating (or when it is gone).
     *
     * @since 1.0.0
     *
     * @return DigitalFile|null
     */
    public function digitalFile(): ?DigitalFile
    {
        $id = $this->route( 'file' );

        return null === $id ? null : DigitalFile::query()->find( (int) $id );
    }

    /**
     * Whether the user may save.
     *
     * @since 1.0.0
     *
     * @return bool
     */
    public function authorize(): bool
    {
        $file = $this->digitalFile();
        if ( ! $this->viewsScreen( 'digital-files' ) ) {
            return false;
        }

        $gate = Gate::forUser( $this->user() );

        if ( null === $this->route( 'file' ) ) {
            return $gate->allows( 'create', DigitalFile::class );
        }

        return null === $file ? $this->allows( 'digitalFile.update' ) : $gate->allows( 'update', $file );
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
        $file = $this->digitalFile();

        return [
            'product_id'         => [ 'required', 'integer', Rule::exists( Product::class, 'id' ) ],
            'product_variant_id' => [
                'nullable',
                'integer',
                Rule::exists( ProductVariant::class, 'id' )->where( 'product_id', (int) $this->input( 'product_id' ) ),
            ],
            'label'              => [ 'required', 'string', 'max:255' ],
            'version'            => [ null === $file || null === $file->version ? 'nullable' : 'required', 'string', 'max:60' ],
            'is_streaming_only'  => [ 'boolean' ],
            'is_archived'        => [ 'boolean' ],
            'source'             => [ 'required', Rule::in( [ 'path', 'media' ] ) ],
            'disk'               => [ 'nullable', 'required_if:source,path', Rule::in( DigitalDisks::allowed() ) ],
            'path'               => [ 'nullable', 'required_if:source,path', 'string', 'max:1000', DigitalDisks::relativePath() ],
            'media_id'           => [
                'bail',
                'nullable',
                'required_if:source,media',
                'integer',
                'min:1',
                DigitalDisks::viewableMedia( null === $file ? [] : [ $file->media_id ] ),
                DigitalDisks::privateMedia(),
            ],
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
        return [
            'product_id'         => __( 'product' ),
            'product_variant_id' => __( 'variant' ),
            'label'              => __( 'label' ),
            'version'            => __( 'version' ),
            'disk'               => __( 'disk' ),
            'path'               => __( 'path' ),
            'media_id'           => __( 'media file' ),
        ];
    }
}
