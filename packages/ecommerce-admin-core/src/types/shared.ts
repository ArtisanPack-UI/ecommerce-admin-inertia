/**
 * Prop types shared by every admin page.
 *
 * Each feature area adds the props of its pages in its own module as it is
 * ported. The server builds `ecommerceAdmin` in `Support\SharedProps`.
 *
 * @since 1.0.0
 */

import type { AdminNavProps, AdminStoreProps, RealtimeProps, SpotlightProps } from './layout';

/**
 * A toast queued on the server (`Support\Toasts`).
 *
 * @since 1.0.0
 */
export interface AdminToast {
  title: string;
  description: string | null;
  color: 'success' | 'warning' | 'error' | 'info';
}

/**
 * The `ecommerceAdmin` prop shared with every admin page.
 *
 * @since 1.0.0
 */
export interface EcommerceAdminSharedProps {
  /** The app locale, such as `pt_BR`. */
  locale: string;
  /** The locale's text direction. */
  direction: 'ltr' | 'rtl';
  /** The admin's route naming. */
  routes: {
    /** The route-name prefix, such as `artisanpack.ecommerce.admin.`. */
    namePrefix: string;
    /** The dashboard URL. */
    base: string;
  };
  /** Toasts to show once, queued by the previous request. */
  toasts: AdminToast[];
  /** The store shown in the sidebar. */
  store: AdminStoreProps;
  /** The sidebar navigation. */
  nav: AdminNavProps;
  /** The command palette, or null when it is off. */
  spotlight: SpotlightProps | null;
  /** The real-time settings. */
  realtime: RealtimeProps;
  /** Keys added by the `ap.ecommerceAdminInertia.sharedProps` filter. */
  [key: string]: unknown;
}

/**
 * The props of an admin page: its own props plus the shared ones.
 *
 * @since 1.0.0
 */
export type AdminPageProps<TProps extends object = Record<string, never>> = TProps & {
  ecommerceAdmin: EcommerceAdminSharedProps;
  errors: Record<string, string>;
};
