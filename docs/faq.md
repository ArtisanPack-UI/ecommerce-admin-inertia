---
title: FAQ
menu_order: 95
---

# FAQ

## Do I need the Livewire admin too?

No. This package replaces it for Inertia apps. You can run both while migrating; see [Running beside the Livewire admin](installation.md#running-beside-the-livewire-admin).

## Can I use React and Vue at the same time?

No. `inertia.stack` picks one, and you install that stack's page package.

## Why are the page names not file paths?

So one controller serves both front ends. Each front-end package maps the names to its own files; see [Front End](frontend.md#page-names).

## Do the four packages need the same version?

Yes. The Composer package, `-core`, `-react` and `-vue` release together and share one version number. Keep them on the same version.

## Where do I change a translation?

Publish the translations with `--tag=ecommerce-admin-inertia-lang` and edit `lang/vendor/ecommerce-admin/{locale}.json`. The Livewire admin reads the same folder.
