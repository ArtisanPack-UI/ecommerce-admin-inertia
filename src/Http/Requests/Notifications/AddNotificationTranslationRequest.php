<?php

/**
 * Request to add a notification template translation.
 *
 * @package    ArtisanPack_UI
 * @subpackage EcommerceAdminInertia
 *
 * @since      1.0.0
 */

declare( strict_types=1 );

namespace ArtisanPackUI\EcommerceAdminInertia\Http\Requests\Notifications;

use ArtisanPackUI\EcommerceAdminInertia\Notifications\TemplateEditor;
use Illuminate\Validation\Rule;

/**
 * Adds a translation of a template in `locale`, one it is not translated
 * into yet.
 *
 * @package    ArtisanPack_UI
 * @subpackage EcommerceAdminInertia
 *
 * @since      1.0.0
 */
class AddNotificationTranslationRequest extends NotificationTemplateRequest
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
            'locale' => [ 'required', 'string', Rule::in( TemplateEditor::availableLocales( $this->template() ) ) ],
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
        return [ 'locale.in' => __( 'Choose a language this template is not translated into yet.' ) ];
    }
}
