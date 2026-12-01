<?php

/**
 * Request to create or update an order sub-status.
 *
 * @package    ArtisanPack_UI
 * @subpackage EcommerceAdminInertia
 *
 * @since      1.0.0
 */

declare( strict_types=1 );

namespace ArtisanPackUI\EcommerceAdminInertia\Http\Requests\OrderStatuses;

use ArtisanPackUI\Ecommerce\Models\OrderSubstatus;
use ArtisanPackUI\Ecommerce\Services\OrderSubstatusService;
use ArtisanPackUI\EcommerceAdminInertia\Support\IconChoices;
use Closure;
use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Support\Facades\Gate;
use Illuminate\Validation\Rule;

/**
 * Creates a sub-status (`system_status`, `key`, `label`, `color`, `icon`,
 * `is_terminal`) or updates one (`label`, `color`, `icon`, `is_terminal`;
 * the key and status are fixed).
 *
 * Updating needs `update` on the sub-status; creating, or updating one that
 * was deleted meanwhile, needs `create`.
 *
 * @package    ArtisanPack_UI
 * @subpackage EcommerceAdminInertia
 *
 * @since      1.0.0
 */
class SaveOrderSubstatusRequest extends FormRequest
{
    /**
     * The sub-status being updated, or null for a new one or a deleted one.
     *
     * @since 1.0.0
     *
     * @return OrderSubstatus|null
     */
    public function substatus(): ?OrderSubstatus
    {
        $id = $this->route( 'substatus' );

        return null === $id ? null : OrderSubstatus::query()->find( (int) $id );
    }

    /**
     * Whether the user may save the sub-status.
     *
     * @since 1.0.0
     *
     * @return bool
     */
    public function authorize(): bool
    {
        $substatus = $this->substatus();
        $gate      = Gate::forUser( $this->user() );

        return null === $substatus ? $gate->allows( 'create', OrderSubstatus::class ) : $gate->allows( 'update', $substatus );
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
        $rules = [
            'key'         => [ 'nullable', 'string', 'max:80', 'regex:/^[a-z0-9]+(?:[-_][a-z0-9]+)*$/' ],
            'label'       => [ 'required', 'string', 'max:120' ],
            'color'       => [ 'nullable', 'string', 'regex:/^#[0-9A-F]{6}$/' ],
            'icon'        => [
                'nullable',
                'string',
                'max:80',
                ...( IconChoices::isAvailable() ? [ Rule::in( array_column( IconChoices::options(), 'id' ) ) ] : [] ),
                static function ( string $attribute, mixed $value, Closure $fail ): void {
                    if ( is_string( $value ) && '' !== trim( $value ) && ! IconChoices::exists( trim( $value ) ) ) {
                        $fail( __( 'There is no icon with this name.' ) );
                    }
                },
            ],
            'is_terminal' => [ 'boolean' ],
        ];

        if ( null === $this->route( 'substatus' ) ) {
            $rules['system_status'] = [ 'required', Rule::in( OrderSubstatusService::systemStatuses() ) ];
        }

        return $rules;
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
            'key.regex'   => __( 'Use lowercase letters, numbers, hyphens, or underscores, like "awaiting-label".' ),
            'color.regex' => __( 'Enter the color as a hex code like #3B82F6.' ),
            'icon.in'     => __( 'Choose an icon from the list.' ),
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
            'key'         => __( 'key' ),
            'label'       => __( 'label' ),
            'color'       => __( 'color' ),
            'icon'        => __( 'icon' ),
            'is_terminal' => __( 'terminal' ),
        ];
    }

    /**
     * Upper-cases and trims the color before validation.
     *
     * @since 1.0.0
     *
     * @return void
     */
    protected function prepareForValidation(): void
    {
        $color = $this->input( 'color' );

        $this->merge( [ 'color' => is_string( $color ) ? strtoupper( trim( $color ) ) : $color ] );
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
