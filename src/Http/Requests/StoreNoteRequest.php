<?php

/**
 * Store note request.
 *
 * @package    ArtisanPack_UI
 * @subpackage EcommerceAdminInertia
 *
 * @since      1.0.0
 */

declare( strict_types=1 );

namespace ArtisanPackUI\EcommerceAdminInertia\Http\Requests;

use ArtisanPackUI\EcommerceAdminInertia\Inertia\Presenters\NotesPresenter;
use Illuminate\Foundation\Http\FormRequest;

/**
 * A new note: its body (trimmed, required, at most
 * {@see NotesPresenter::MAX_LENGTH} characters) and, on an order, whether the
 * customer may see it. The controller authorizes.
 *
 * @package    ArtisanPack_UI
 * @subpackage EcommerceAdminInertia
 *
 * @since      1.0.0
 */
class StoreNoteRequest extends FormRequest
{
    /**
     * Whether the user may make the request (the controller authorizes).
     *
     * @since 1.0.0
     *
     * @return bool
     */
    public function authorize(): bool
    {
        return true;
    }

    /**
     * The validation rules.
     *
     * @since 1.0.0
     *
     * @return array<string, array<int, string>>
     */
    public function rules(): array
    {
        return [
            'body'                => [ 'required', 'string', 'max:' . NotesPresenter::MAX_LENGTH ],
            'is_customer_visible' => [ 'sometimes', 'boolean' ],
        ];
    }

    /**
     * The attribute names in validation messages.
     *
     * @since 1.0.0
     *
     * @return array<string, string>
     */
    public function attributes(): array
    {
        return [ 'body' => __( 'note' ) ];
    }

    /**
     * Trims the body before validating it.
     *
     * @since 1.0.0
     *
     * @return void
     */
    protected function prepareForValidation(): void
    {
        $body = $this->input( 'body' );

        if ( is_string( $body ) ) {
            $this->merge( [ 'body' => trim( $body ) ] );
        }
    }
}
