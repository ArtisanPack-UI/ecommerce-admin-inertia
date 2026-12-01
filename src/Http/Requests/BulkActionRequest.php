<?php

/**
 * Bulk action request.
 *
 * @package    ArtisanPack_UI
 * @subpackage EcommerceAdminInertia
 *
 * @since      1.0.0
 */

declare( strict_types=1 );

namespace ArtisanPackUI\EcommerceAdminInertia\Http\Requests;

use Illuminate\Foundation\Http\FormRequest;

/**
 * A resource table's bulk action: which action, which rows (keys, or every
 * row matching the table state sent alongside), and the action token for an
 * action that asks for confirmation.
 *
 * Only the shape is checked here; the table drops keys that aren't positive
 * integers (as the Livewire admin does), caps them, and re-checks the
 * action's ability ({@see \ArtisanPackUI\EcommerceAdminInertia\Tables\ResourceTable::runBulkAction()}).
 *
 * @package    ArtisanPack_UI
 * @subpackage EcommerceAdminInertia
 *
 * @since      1.0.0
 */
class BulkActionRequest extends FormRequest
{
    /**
     * The longest selection accepted before the table trims it.
     *
     * @since 1.0.0
     *
     * @var int
     */
    public const MAX_KEYS = 100_000;

    /**
     * Whether the user may make the request (the table authorizes).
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
     * @return array<string, array<int, mixed>>
     */
    public function rules(): array
    {
        return [
            'action'       => [ 'required', 'string', 'max:100' ],
            'selected'     => [ 'sometimes', 'array', 'max:' . self::MAX_KEYS ],
            'all_matching' => [ 'sometimes', 'boolean' ],
            'token'        => [ 'nullable', 'string', 'max:200' ],
            'q'            => [ 'nullable', 'string', 'max:1000' ],
            'filters'      => [ 'sometimes', 'array' ],
            'sort'         => [ 'nullable', 'string', 'max:100' ],
            'dir'          => [ 'nullable', 'string', 'max:10' ],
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
        return [
            'action'   => __( 'bulk action' ),
            'selected' => __( 'selection' ),
        ];
    }
}
