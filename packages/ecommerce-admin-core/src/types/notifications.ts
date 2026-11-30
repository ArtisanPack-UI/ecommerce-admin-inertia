/**
 * The notification templates screens' props (`EcommerceAdmin/Notifications/Index`
 * and `EcommerceAdmin/Notifications/Edit`).
 *
 * @since 1.0.0
 */

import type { AdminPageProps } from './shared';
import type { ControlOption } from './table';

/**
 * When a template row was last edited. `never` is the copy the store
 * shipped (or a row not saved since it was created), `unknown` edited copy
 * with no saved time, `edited` a localized date.
 *
 * @since 1.0.0
 */
export interface NotificationLastEdited {
  state: 'never' | 'unknown' | 'edited';
  /** For `<time datetime>`; null unless `edited`. */
  iso: string | null;
  /** "Never", "Unknown" or the date. */
  label: string;
}

/**
 * One channel and locale of a template, in the list.
 *
 * @since 1.0.0
 */
export interface NotificationTemplateRow {
  id: number;
  /** `mail`, `sms`, `database`, ... */
  channel: string;
  /** "Email", "SMS", "In-app", ... */
  channelLabel: string;
  /** A Lucide icon name. */
  channelIcon: string;
  locale: string;
  /** "German (de)". */
  localeLabel: string;
  isActive: boolean;
  lastEdited: NotificationLastEdited;
  /** "Edit :template (:channel, :language)", the Edit link's name. */
  editLabel: string;
  /** The editor. */
  url: string;
}

/**
 * The templates of one key (one card), by label.
 *
 * @since 1.0.0
 */
export interface NotificationTemplateGroup {
  key: string;
  label: string;
  /** The table's caption. */
  caption: string;
  templates: NotificationTemplateRow[];
}

/**
 * The notification templates list's props. Filter with `?channel=` and
 * `?locale=`; `total` 0 is "No notification templates", no `groups` with
 * `total` above 0 is "No matches".
 *
 * @since 1.0.0
 */
export type NotificationTemplatesPageProps = AdminPageProps<{
  groups: NotificationTemplateGroup[];
  /** Every template row, before the filters. */
  total: number;
  channelOptions: ControlOption[];
  localeOptions: ControlOption[];
  filters: { channel: string; locale: string };
  filtersActive: boolean;
  urls: { index: string };
}>;

/**
 * A template source or preview problem. `field` is the editor field it
 * belongs to; `line` the line a Twig error points at.
 *
 * @since 1.0.0
 */
export interface NotificationTemplateError {
  field: 'subject' | 'body' | 'preview_json';
  message: string;
  line: number | null;
}

/**
 * A code editor diagnostic.
 *
 * @since 1.0.0
 */
export interface NotificationDiagnostic {
  line: number;
  message: string;
  severity: 'error';
}

/**
 * How an SMS splits: "`characters` / `limit` characters · `messages`
 * messages".
 *
 * @since 1.0.0
 */
export interface NotificationSmsSegments {
  characters: number;
  limit: number;
  messages: number;
}

/**
 * A rendered preview, as the edit page's `preview` prop and the preview
 * route's JSON. With errors, `subject` is null and `body` empty: show the
 * last good preview dimmed. Render an email `body` only inside an
 * `<iframe sandbox="">` (`srcdoc`), so template markup can't run script.
 *
 * @since 1.0.0
 */
export interface NotificationPreview {
  subject: string | null;
  body: string;
  errors: NotificationTemplateError[];
  diagnostics: { subject: NotificationDiagnostic[]; body: NotificationDiagnostic[] };
  /** Null unless the template is an SMS. */
  sms: NotificationSmsSegments | null;
}

/**
 * The values the editor posts.
 *
 * @since 1.0.0
 */
export interface NotificationTemplateForm {
  subject: string;
  /** Twig source. */
  body: string;
  /** The preview data, a JSON object. */
  preview_json: string;
}

/**
 * The notification template editor's props.
 *
 * @since 1.0.0
 */
export type NotificationTemplateEditPageProps = AdminPageProps<{
  template: { id: number; key: string; channel: string; locale: string; isActive: boolean };
  label: string;
  channelLabel: string;
  /** False for channels without a subject line (SMS). */
  hasSubject: boolean;
  /** An email: preview in a sandboxed iframe and offer "Send test to me". */
  isHtml: boolean;
  isSms: boolean;
  /** Offer "Reset to default". */
  hasDefault: boolean;
  /** False: read-only code editors, no writes, no live preview. */
  canUpdate: boolean;
  /** The stored copy. */
  form: NotificationTemplateForm;
  /** The stored copy's preview. */
  preview: NotificationPreview;
  /** Every error of a save that just failed (the error summary); else empty. */
  saveErrors: NotificationTemplateError[];
  /** Each declared variable with the Twig it inserts. */
  variables: Array<{ path: string; snippet: string }>;
  /** The template's languages; switch by visiting `url`. */
  translations: Array<{ id: number; locale: string; label: string; current: boolean; url: string }>;
  /** Languages a translation can be added in; empty without `canUpdate`. */
  newLocales: ControlOption[];
  limits: { subject: number; body: number; previewBytes: number; previewItems: number };
  urls: {
    index: string | null;
    /** PUT a {@link NotificationTemplateForm}. */
    update: string;
    /** POST a {@link NotificationTemplateForm} for a {@link NotificationPreview} (JSON). */
    preview: string;
    /** PATCH `is_active`. */
    active: string;
    /** POST to restore the default subject and body. */
    reset: string;
    /** POST `locale`; redirects to the new translation. */
    translations: string;
    /** POST a {@link NotificationTemplateForm} to mail its preview to the signed-in admin. */
    test: string;
  };
}>;
