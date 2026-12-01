<?php

/**
 * Request to add or update a kanban board column.
 *
 * @package    ArtisanPack_UI
 * @subpackage EcommerceAdminInertia
 *
 * @since      1.0.0
 */

declare( strict_types=1 );

namespace ArtisanPackUI\EcommerceAdminInertia\Http\Requests\KanbanBoards;

use ArtisanPackUI\Ecommerce\Models\KanbanColumn;
use ArtisanPackUI\Ecommerce\Models\OrderSubstatus;
use ArtisanPackUI\EcommerceAdminInertia\Inertia\Presenters\KanbanBoards\ColumnsPresenter;
use ArtisanPackUI\EcommerceAdminInertia\Support\IconChoices;
use ArtisanPackUI\EcommerceAdminInertia\Support\KanbanBoards;
use Closure;
use Illuminate\Validation\Rule;

/**
 * Adds a column to a board or updates one (`{column}`): `substatus_id`,
 * `label_override`, `color_override`, `icon_override`, `wip_limit` and the
 * ordered `card_widgets` (an empty list uses the board's default).
 *
 * @package    ArtisanPack_UI
 * @subpackage EcommerceAdminInertia
 *
 * @since      1.0.0
 */
class SaveKanbanColumnRequest extends KanbanBoardPartRequest
{
    /**
     * The column being updated, or null for a new one or one that is gone.
     *
     * @since 1.0.0
     *
     * @return KanbanColumn|null
     */
    public function column(): ?KanbanColumn
    {
        $id = $this->route( 'column' );

        return null === $id ? null : KanbanColumn::query()->where( 'board_id', (int) $this->route( 'board' ) )->find( (int) $id );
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
        $boardId = (int) $this->route( 'board' );
        $column  = $this->route( 'column' );

        return [
            'substatus_id'   => [
                'required',
                'integer',
                Rule::exists( OrderSubstatus::class, 'id' ),
                Rule::unique( KanbanColumn::class, 'substatus_id' )->where( 'board_id', $boardId )->ignore( null === $column ? null : (int) $column ),
            ],
            'label_override' => [ 'nullable', 'string', 'max:120' ],
            'color_override' => [ 'nullable', 'string', 'regex:/^#[0-9A-F]{6}$/' ],
            'icon_override'  => [
                'nullable',
                'string',
                'max:80',
                ...( IconChoices::isAvailable() ? [ Rule::in( array_column( IconChoices::options(), 'id' ) ) ] : [] ),
                static function ( string $attribute, mixed $value, Closure $fail ): void {
                    if ( is_string( $value ) && '' !== $value && ! IconChoices::exists( $value ) ) {
                        $fail( __( 'There is no icon with this name.' ) );
                    }
                },
            ],
            'wip_limit'      => [ 'nullable', 'integer', 'min:1', 'max:100000' ],
            'card_widgets'   => [ 'array', 'max:' . ColumnsPresenter::MAX_WIDGETS ],
            'card_widgets.*' => [ 'string', 'distinct', Rule::in( array_keys( KanbanBoards::widgetLabels() ) ) ],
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
            'substatus_id.unique'     => __( 'This board already has a column for that sub-status.' ),
            'color_override.regex'    => __( 'Enter the color as a hex code like #3B82F6.' ),
            'icon_override.in'        => __( 'Choose an icon from the list.' ),
            'card_widgets.max'        => __( 'A card can show at most :count widgets.', [ 'count' => ColumnsPresenter::MAX_WIDGETS ] ),
            'card_widgets.*.in'       => __( 'This widget is no longer available. Remove it.' ),
            'card_widgets.*.distinct' => __( 'This widget is on the card twice.' ),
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
            'substatus_id'   => __( 'sub-status' ),
            'label_override' => __( 'label' ),
            'color_override' => __( 'color' ),
            'icon_override'  => __( 'icon' ),
            'wip_limit'      => __( 'WIP limit' ),
            'card_widgets'   => __( 'card widgets' ),
        ];
    }

    /**
     * Normalizes the color, icon, label, WIP limit and widgets before validation.
     *
     * @since 1.0.0
     *
     * @return void
     */
    protected function prepareForValidation(): void
    {
        $color   = $this->input( 'color_override' );
        $icon    = $this->input( 'icon_override' );
        $label   = $this->input( 'label_override' );
        $limit   = $this->input( 'wip_limit' );
        $widgets = $this->input( 'card_widgets' );

        $this->merge( [
            'color_override' => is_string( $color ) ? strtoupper( trim( $color ) ) : $color,
            'icon_override'  => is_string( $icon ) ? trim( $icon ) : $icon,
            'label_override' => is_string( $label ) ? KanbanBoards::plainText( $label ) : $label,
            'wip_limit'      => null === $limit || ( is_string( $limit ) && '' === trim( $limit ) ) ? null : $limit,
            'card_widgets'   => match ( true ) {
                null === $widgets      => [],
                is_array( $widgets )   => array_values( $widgets ),
                default                => $widgets,
            },
        ] );
    }
}
