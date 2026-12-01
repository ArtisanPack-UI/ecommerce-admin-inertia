/**
 * Notes and timeline props.
 *
 * @since 1.0.0
 */

/**
 * A moment (`TimePresenter`): ISO for `<time datetime>`, a relative time and
 * the full localized date.
 *
 * @since 1.0.0
 */
export interface TimeProps {
  iso: string;
  relative: string;
  full: string;
}

/**
 * The subject of notes or a timeline.
 *
 * @since 1.0.0
 */
export interface ActivitySubject {
  type: 'order' | 'customer' | 'product' | 'promotion';
  id: number;
}

/**
 * A note.
 *
 * @since 1.0.0
 */
export interface NoteProps {
  id: number;
  body: string;
  author: string;
  time: TimeProps | null;
  /** Visible to the customer (orders only). */
  visible: boolean;
  canDelete: boolean;
  /** `DELETE` here to delete it. */
  deleteUrl: string | null;
}

/**
 * The notes of an order or customer (`NotesPresenter`).
 *
 * @since 1.0.0
 */
export interface NotesProps {
  subject: ActivitySubject;
  isOrder: boolean;
  canAdd: boolean;
  maxLength: number;
  /** `POST` `{ body, is_customer_visible? }` here to add a note. */
  storeUrl: string | null;
  notes: NoteProps[];
}

/**
 * A timeline entry.
 *
 * @since 1.0.0
 */
export interface TimelineEntry {
  id: number;
  type: string;
  icon: string;
  tone: 'success' | 'warning' | 'error' | 'info' | null;
  /** The sentence, or the raw type when the event is unknown. */
  description: string;
  known: boolean;
  actor: string;
  time: TimeProps | null;
  /** The redacted payload as JSON, for an unknown event. */
  payload: string | null;
  isNote: boolean;
}

/**
 * A timeline filter.
 *
 * @since 1.0.0
 */
export type TimelineFilter = 'all' | 'notes' | 'system';

/**
 * A timeline (`TimelinePresenter`); the JSON route answers the same shape.
 *
 * @since 1.0.0
 */
export interface TimelineProps {
  subject: ActivitySubject;
  filter: TimelineFilter;
  filters: Array<{ value: TimelineFilter; label: string }>;
  entries: TimelineEntry[];
  hasMore: boolean;
  limit: number;
  pageSize: number;
  /** `GET` here with `filter` and `limit` to load more or switch the filter. */
  url: string | null;
}
