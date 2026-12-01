<?php

/**
 * Request to put an order on a kanban board.
 *
 * @package    ArtisanPack_UI
 * @subpackage EcommerceAdminInertia
 *
 * @since      1.0.0
 */

declare( strict_types=1 );

namespace ArtisanPackUI\EcommerceAdminInertia\Http\Requests\Orders;

use ArtisanPackUI\Ecommerce\Models\KanbanBoard;
use ArtisanPackUI\Ecommerce\Models\OrderBoardAssignment;
use ArtisanPackUI\EcommerceAdminInertia\Support\Authorization;
use Illuminate\Validation\Rule;

/**
 * Puts an order on a kanban board (`board_id`). Needs `kanbanCard.move`.
 *
 * @package    ArtisanPack_UI
 * @subpackage EcommerceAdminInertia
 *
 * @since      1.0.0
 */
class StoreOrderBoardRequest extends OrderRequest
{
    /**
     * Whether the user may view the order and move its cards.
     *
     * @since 1.0.0
     *
     * @return bool
     */
    public function authorize(): bool
    {
        return parent::authorize() && Authorization::allows( $this->user(), 'kanbanCard.move', $this->order() );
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
        $onBoards = OrderBoardAssignment::query()
            ->where( 'order_id', $this->order()->id )
            ->whereNull( 'removed_at' )
            ->pluck( 'board_id' )
            ->map( static fn ( mixed $id ): int => (int) $id )
            ->all();

        return [
            'board_id' => [
                'required',
                'integer',
                Rule::exists( KanbanBoard::class, 'id' )->where( 'is_active', true ),
                Rule::notIn( $onBoards ),
            ],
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
        return [ 'board_id.not_in' => __( 'The order is already on that board.' ) ];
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
        return [ 'board_id' => __( 'board' ) ];
    }

    /**
     * No order policy ability besides `view`.
     *
     * @since 1.0.0
     *
     * @return string|null
     */
    protected function ability(): ?string
    {
        return null;
    }
}
