---
title: Front End
menu_order: 40
meta_description: The contract between the Composer package and the React or Vue admin pages: page names, the root view, shared props and toasts.
---

# Front End

The Composer package renders Inertia pages by name, and `@artisanpack-ui/ecommerce-admin-react` or `@artisanpack-ui/ecommerce-admin-vue` draws them. This section describes the contract between the two halves: what a page is called, where it renders, what every page receives, and how a controller sends a message to the next page.

- [Pages](frontend/pages.md): every page name, the screen and route behind it, and the resolver convention the front-end packages follow.
- [Root View](frontend/root-view.md): the Blade view every admin page renders into, and what a root view of your own must keep.
- [Shared Props](frontend/shared-props.md): the `ecommerceAdmin` prop every page receives, key by key, and how to add your own.
- [Toasts](frontend/toasts.md): queuing toasts from a controller, how the next page shows them, and how to change them in the browser.

Extending the pages from JavaScript (client registries, the `pageProps` and `toast` filters) is covered in [Client Hooks](extending/client-hooks.md), and the admin's strings in [Localization](localization.md).
