---
title: Accessibility
menu_order: 70
meta_description: The admin's WCAG 2.2 AA target, what the server and -core provide for it, what the React and Vue pages must keep, and how to report a problem.
---

# Accessibility

The admin targets **WCAG 2.2 AA**, the same target and the same design as ecommerce-admin-livewire 2.0. Every flow is meant to work by keyboard and with a screen reader. The work is split between the packages: this Composer package and `-core` supply the text, labels, state and helpers, and the React and Vue packages render the markup. This page says what each part provides, what is known not to be covered, and how to report a problem.

## What the admin provides

The pages port the Livewire admin's behavior:

- **Keyboard reordering.** Every reorderable list (rule-builder rows, variants, attributes, gallery images, categories, sub-statuses, kanban columns and widgets, shipping methods) has move up and move down buttons beside the drag handle. After a move, focus stays on the moved item, and screen readers hear "Moved :item to position :position of :total."
- **Focus return.** Cancel, Save and Confirm in inline confirmations and edit rows send focus back to the control that opened them.
- **Error summaries.** A failed save shows a summary at the top of the form ("Not saved. Fix the 3 highlighted fields.") that takes focus and links to each field. Each field shows its own message from the page's `errors` prop.
- **Status in text, not color.** Order, payment, fulfillment, review and shipment statuses are badges with text labels. Report changes against the previous period are written out in words.
- **Tables.** Every table has a caption, header cells with `scope`, and `aria-sort` on sortable columns (from `ariaSort()` in `-core`). Row checkboxes are labeled with the row they select.
- **Live regions.** Real-time updates, result counts and reorder messages are announced through polite live regions. A real-time reload carries its own announcement from the server.
- **Charts.** Report charts are captioned by a text summary and have the data table below them as their text equivalent. The dashboard sparkline is hidden from screen readers, and its caption carries the data.
- **Navigation.** A "Skip to content" link, a navigation drawer on phones that traps focus and returns it to the menu button, links whose accessible names include their counts, and `aria-keyshortcuts` on the command palette button.
- **Unsaved changes.** The product, promotion, notification template, kanban board and settings forms ask before you leave with unsaved changes (`unsavedChangesMessage()` in `-core`).
- **Format errors.** Money and percent fields announce a format error and point to it while the value is invalid.
- **New tabs.** Links that open a new tab say so to screen readers ("(opens in a new tab)").
- **Color contrast warnings.** The sub-status and kanban column editors warn when a chosen color would fall below the 3:1 non-text contrast WCAG 1.4.11 asks for, against the light or the dark surface (`colorContrastWarning()` in `-core`).
- **Right to left.** Right-to-left locales get `dir="rtl"` from the root view, with or without cms-framework. See [Localization](localization.md#right-to-left-languages).

## What the server sends for it

Much of the above depends on data the Composer package puts in the props, so a page of your own (or a satellite's panel) can use the same pieces:

| Piece | Where |
|---|---|
| Each navigation entry's accessible name, such as "Orders (12 orders awaiting fulfillment)", and the badge's meaning | `ecommerceAdmin.nav.sections[].items[].accessibleName` and `badgeLabel` |
| The palette shortcut for `aria-keyshortcuts`, such as `Meta+K` | `ecommerceAdmin.spotlight.ariaShortcut` |
| The page's language and direction | `<html lang>` and `<html dir>` from the root view, and `ecommerceAdmin.locale` and `direction` |
| Every visible string, error summary and announcement, translated | The embedded catalog, read with `__()` and `trans_choice()` |
| Field errors for the error summary | Inertia's `errors` prop |

The shared props are described in [Shared Props](frontend/shared-props.md).

## What a custom root view or page must keep

- A root view of your own must set `lang` and `dir` on `<html>` and embed the translations element. Without them, screen readers announce the wrong language and right-to-left pages don't mirror. See [Root View](frontend/root-view.md#using-a-root-view-of-your-own).
- A client panel or tab registered through `HOOKS.register` renders inside an admin page and should follow the same patterns: labeled controls, errors tied to their fields, status in text, and focus kept or returned after an action.

## Known limitations

- **Tests in this repository are server-side.** The Composer package's test suite checks the props, translations and direction the pages receive, not the rendered markup. Rendering, focus handling and automated axe checks belong to the React and Vue packages.
- **Automated checks see the initial state.** An axe run checks a screen as it first renders. Content that appears after an action (open drawers and dialogs, tabs other than the first, the bulk-action bar) needs its own checks.
- **Not a screen-reader test.** Automated checks catch missing names, roles and contrast. They don't prove the reading order, the wording of announcements, or that a flow makes sense by ear. Those are checked by hand.

## Reporting an issue

Open an issue on the [GitHub repository](https://github.com/ArtisanPack-UI/ecommerce-admin-inertia/issues) with:

- the screen and what you were doing;
- whether you use the React or the Vue admin, and the package versions;
- the assistive technology, browser and operating system;
- what you expected and what happened.
