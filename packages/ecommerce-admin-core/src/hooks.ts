/**
 * Client hook names for `@artisanpack-ui/hooks-js`.
 *
 * The React and Vue admins fire these with hooks-js's `doAction()` and
 * `applyFilters()`, so satellites and hosts can extend the admin from
 * JavaScript the way the `ap.ecommerceAdminInertia.*` server hooks extend it
 * from PHP. Feature areas add their names here as they are ported.
 *
 * @since 1.0.0
 */

/**
 * The prefix of every client hook name.
 *
 * @since 1.0.0
 */
export const CLIENT_HOOK_PREFIX = 'ap.ecommerceAdmin.';

/**
 * The admin's client hooks.
 *
 * @since 1.0.0
 */
export const HOOKS = {
  /**
   * Action, fired once before the first admin page renders, with the
   * {@link EcommerceAdminRegistries}. Register client-side panels and tabs here.
   */
  register: `${CLIENT_HOOK_PREFIX}register`,

  /**
   * Filter, applied to every admin page's props before it renders: `(props, pageName) => props`.
   */
  pageProps: `${CLIENT_HOOK_PREFIX}pageProps`,

  /**
   * Filter, applied to each toast before it is shown: `(toast) => toast | null`.
   */
  toast: `${CLIENT_HOOK_PREFIX}toast`,
} as const;

/**
 * A client hook name.
 *
 * @since 1.0.0
 */
export type EcommerceAdminHookName = (typeof HOOKS)[keyof typeof HOOKS];
