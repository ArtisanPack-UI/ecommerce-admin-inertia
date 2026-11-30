<?php

/**
 * Request to save a kanban board's details and routing rules.
 *
 * @package    ArtisanPack_UI
 * @subpackage EcommerceAdminInertia
 *
 * @since      1.0.0
 */

declare( strict_types=1 );

namespace ArtisanPackUI\EcommerceAdminInertia\Http\Requests\KanbanBoards;

use ArtisanPackUI\Ecommerce\Models\KanbanBoard;
use ArtisanPackUI\EcommerceAdminInertia\Support\Authorization;
use ArtisanPackUI\EcommerceAdminInertia\Support\KanbanBoards;
use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Support\Facades\Gate;

/**
 * Saves a board (`{board}` in the route): `name`, `description`,
 * `is_active`, `is_default`, the routing rules
 * (`rules[conditions][] = { type, config }`) and `replace_complex_rules`.
 * The key is permanent.
 *
 * Needs `update` on the board; for a board that is gone, the bare
 * `kanbanBoard.update` ability, so the answer doesn't tell whether it
 * exists. The rules are validated by the controller.
 *
 * @package    ArtisanPack_UI
 * @subpackage EcommerceAdminInertia
 *
 * @since      1.0.0
 */
class UpdateKanbanBoardRequest extends FormRequest
{
    /**
     * The board being saved, or null when it is gone.
     *
     * @since 1.0.0
     *
     * @return KanbanBoard|null
     */
    public function board(): ?KanbanBoard
    {
        return KanbanBoard::query()->find( (int) $this->route( 'board' ) );
    }

    /**
     * Whether the user may change the board.
     *
     * @since 1.0.0
     *
     * @return bool
     */
    public function authorize(): bool
    {
        $board = $this->board();

        return null === $board
            ? Authorization::allows( $this->user(), 'kanbanBoard.update' )
            : Gate::forUser( $this->user() )->allows( 'update', $board );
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
            'name'                  => [ 'required', 'string', 'max:255' ],
            'description'           => [ 'nullable', 'string', 'max:2000' ],
            'is_active'             => [ 'boolean' ],
            'is_default'            => [ 'boolean' ],
            'replace_complex_rules' => [ 'boolean' ],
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
            'description' => __( 'description' ),
        ];
    }

    /**
     * Cleans the name and description before validation.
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
