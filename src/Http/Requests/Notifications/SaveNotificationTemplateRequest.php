<?php

/**
 * Request to save a notification template.
 *
 * @package    ArtisanPack_UI
 * @subpackage EcommerceAdminInertia
 *
 * @since      1.0.0
 */

declare( strict_types=1 );

namespace ArtisanPackUI\EcommerceAdminInertia\Http\Requests\Notifications;

use ArtisanPackUI\EcommerceAdminInertia\Notifications\TemplateEditor;

/**
 * Saves a template's `subject`, `body` and `preview_json`: the body is
 * required, and each source is capped.
 *
 * @package    ArtisanPack_UI
 * @subpackage EcommerceAdminInertia
 *
 * @since      1.0.0
 */
class SaveNotificationTemplateRequest extends NotificationTemplateSourceRequest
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
            'subject'      => [ 'nullable', 'string', 'max:' . TemplateEditor::MAX_SUBJECT ],
            'body'         => [ 'required', 'string', 'max:' . TemplateEditor::MAX_BODY ],
            'preview_json' => [ 'required', 'string', 'max:' . TemplateEditor::MAX_PREVIEW_BYTES ],
        ];
    }
}
