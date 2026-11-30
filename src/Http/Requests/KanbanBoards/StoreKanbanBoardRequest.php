<?php

/**
 * Request to create a kanban board.
 *
 * @package    ArtisanPack_UI
 * @subpackage EcommerceAdminInertia
 *
 * @since      1.0.0
 */

declare( strict_types=1 );

namespace ArtisanPackUI\EcommerceAdminInertia\Http\Requests\KanbanBoards;

use ArtisanPackUI\Ecommerce\Models\KanbanBoard;
use ArtisanPackUI\EcommerceAdminInertia\Support\KanbanBoards;
use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\Str;
use Illuminate\Validation\Rule;

/**
 * Creates a board: `name`, `key` (permanent; the client fills it from the
 * name until it is typed), `description`, `is_active` and `is_default`.
 *
 * The name and description are trimmed and stripped of control characters
 * (markup is kept as typed), and the key is lower-cased, before validation.
 *
 * @package    ArtisanPack_UI
 * @subpackage EcommerceAdminInertia
 *
 * @since      1.0.0
 */
class StoreKanbanBoardRequest extends FormRequest
{
    /**
     * Whether the user may create boards.
     *
     * @since 1.0.0
     *
     * @return bool
     */
    public function authorize(): bool
    {
        return Gate::forUser( $this->user() )->allows( 'create', KanbanBoard::class );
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
            'name'        => [ 'required', 'string', 'max:255' ],
            'key'         => [ 'required', 'string', 'max:120', 'regex:' . KanbanBoards::KEY_PATTERN, Rule::unique( KanbanBoard::class, 'key' ) ],
            'description' => [ 'nullable', 'string', 'max:2000' ],
            'is_active'   => [ 'boolean' ],
            'is_default'  => [ 'boolean' ],
        ];
    }

    /**
     * The validation messages.
     *
     * @since 1.0.0
     *
     * @return array<string, string>
     */
    public function messages(): array
    {
        return [
            'key.regex' => __( 'Use lowercase letters, numbers, and hyphens, like "production".' ),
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
        return [
            'name'        => __( 'name' ),
            'key'         => __( 'key' ),
            'description' => __( 'description' ),
        ];
    }

    /**
     * Cleans the name, description and key before validation.
     *
     * @since 1.0.0
     *
     * @return void
     */
    protected function prepareForValidation(): void
    {
        $clean = [];

        foreach ( [ 'name', 'description' ] as $field ) {
            $value = $this->input( $field );

            if ( is_string( $value ) ) {
                $clean[ $field ] = KanbanBoards::plainText( $value );
            }
        }

        $key = $this->input( 'key' );

        if ( is_string( $key ) ) {
            $clean['key'] = Str::lower( trim( $key ) );
        }

        $this->merge( $clean );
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
