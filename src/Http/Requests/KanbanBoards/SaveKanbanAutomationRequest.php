<?php

/**
 * Request to add or update a kanban board automation.
 *
 * @package    ArtisanPack_UI
 * @subpackage EcommerceAdminInertia
 *
 * @since      1.0.0
 */

declare( strict_types=1 );

namespace ArtisanPackUI\EcommerceAdminInertia\Http\Requests\KanbanBoards;

use ArtisanPackUI\Ecommerce\Models\KanbanAutomation;
use ArtisanPackUI\Ecommerce\Models\KanbanColumn;
use ArtisanPackUI\EcommerceAdminInertia\Support\KanbanBoards;
use Illuminate\Validation\Rule;
use Illuminate\Validation\Validator;

/**
 * Adds an automation to a board or updates one (`{automation}`):
 * `from_column_id` (empty for any column), `to_column_id`, `trigger_key`,
 * `config` (the trigger's settings; JSON text for a trigger without a
 * config form), `is_active`, the conditions
 * (`rules[conditions][] = { type, config }`), `clear_secret` and
 * `replace_complex_conditions`.
 *
 * Both columns must be on the board, and they must differ. The settings and
 * conditions are validated by the controller once the trigger is known good.
 *
 * @package    ArtisanPack_UI
 * @subpackage EcommerceAdminInertia
 *
 * @since      1.0.0
 */
class SaveKanbanAutomationRequest extends KanbanBoardPartRequest
{
    /**
     * The automation being updated, or null for a new one or one that is gone.
     *
     * @since 1.0.0
     *
     * @return KanbanAutomation|null
     */
    public function automation(): ?KanbanAutomation
    {
        $id = $this->route( 'automation' );

        return null === $id ? null : KanbanAutomation::query()->where( 'board_id', (int) $this->route( 'board' ) )->find( (int) $id );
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
        $onBoard = Rule::exists( KanbanColumn::class, 'id' )->where( 'board_id', (int) $this->route( 'board' ) );

        return [
            'from_column_id'             => [ 'nullable', 'integer', $onBoard ],
            'to_column_id'               => [ 'required', 'integer', $onBoard ],
            'trigger_key'                => [ 'required', 'string', Rule::in( array_keys( KanbanBoards::triggerLabels() ) ) ],
            'is_active'                  => [ 'boolean' ],
            'clear_secret'               => [ 'boolean' ],
            'replace_complex_conditions' => [ 'boolean' ],
        ];
    }

    /**
     * Refuses a "from" column that is the "to" column.
     *
     * @since 1.0.0
     *
     * @return array<int, callable(Validator): void>
     */
    public function after(): array
    {
        return [
            function ( Validator $validator ): void {
                $from = $this->input( 'from_column_id' );

                if ( null !== $from && ! $validator->errors()->has( 'from_column_id' ) && (int) $from === (int) $this->input( 'to_column_id' ) ) {
                    $validator->errors()->add( 'from_column_id', __( 'Choose a different column from the one the card moves to.' ) );
                }
            },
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
            'trigger_key.in' => __( 'This trigger is no longer available. Choose another.' ),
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
            'from_column_id' => __( 'from column' ),
            'to_column_id'   => __( 'to column' ),
            'trigger_key'    => __( 'trigger' ),
        ];
    }

    /**
     * Treats an empty "from" column as any column.
     *
     * @since 1.0.0
     *
     * @return void
     */
    protected function prepareForValidation(): void
    {
        if ( '' === $this->input( 'from_column_id' ) ) {
            $this->merge( [ 'from_column_id' => null ] );
        }
    }
}
