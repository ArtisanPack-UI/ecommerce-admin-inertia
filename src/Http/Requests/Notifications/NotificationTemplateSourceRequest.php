<?php

/**
 * Request carrying a notification template's unsaved sources.
 *
 * @package    ArtisanPack_UI
 * @subpackage EcommerceAdminInertia
 *
 * @since      1.0.0
 */

declare( strict_types=1 );

namespace ArtisanPackUI\EcommerceAdminInertia\Http\Requests\Notifications;

/**
 * Previews or test-sends a template's unsaved `subject`, `body` and
 * `preview_json`. The size caps and the preview-data check run when the
 * preview renders (`Notifications\TemplateEditor`), so their errors come back
 * with the rendered copy instead of as a failed request.
 *
 * @package    ArtisanPack_UI
 * @subpackage EcommerceAdminInertia
 *
 * @since      1.0.0
 */
class NotificationTemplateSourceRequest extends NotificationTemplateRequest
{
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
            'subject'      => [ 'nullable', 'string' ],
            'body'         => [ 'nullable', 'string' ],
            'preview_json' => [ 'nullable', 'string' ],
        ];
    }

    /**
     * A source as posted, or an empty string.
     *
     * @since 1.0.0
     *
     * @param  string  $field  `subject`, `body` or `preview_json`.
     *
     * @return string
     */
    public function source( string $field ): string
    {
        $value = $this->validated( $field );

        return is_string( $value ) ? $value : '';
    }
}
