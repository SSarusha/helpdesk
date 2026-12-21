# Frontend Static Client

## Overview

This area houses the static web presentation interface for railway staff. It connects to the headless backend REST API using asynchronous browser fetch calls, with zero server side PHP rendering.

## Key files

| File | Owns |
|---|---|
| `frontend/index.html` | Client entrypoint routing users based on authentication status |
| `frontend/login.html` | Secure staff login interface with railway livery styling |
| `frontend/dashboard.html` | AO/BO portal for logging support tickets and monitoring asset statuses |
| `frontend/officer-dashboard.html` | Canonical AO/BO portal file served to logged in department officers |
| `frontend/admin-dashboard.html` | Administrative interface for ticket triage, personnel review, and asset management (Super Admin via `?workspace=super-admin`) |
| `frontend/technician-dashboard.html` | Field and workshop technician interface for diagnosis and job logging |
| `frontend/subject-dashboard.html` | Specialized portal for subject clerk reviews |
| `frontend/js/core/api.js` | Fetch wrapper injecting CSRF tokens and handling JSON responses |
| `frontend/js/core/auth.js` | Client authentication state verifier and route guard |
| `frontend/js/core/layout.js` | Dynamic injector for top navigation and sidebar fragments |
| `frontend/js/widgets/scanner.js` | Optical barcode and QR camera detection component |
| `frontend/css/base.css` | Color tokens, typography, and foundational CSS custom properties |
| `frontend/css/layout.css` | Grid layout, framed card containers, and responsive wrappers |

## Conventions

* The client is strictly static HTML, CSS, and vanilla JavaScript. Never introduce PHP inside the frontend directory.
* Interfaces must adhere to the Sri Lanka Railways Livery Design System tokens documented in `docs/design_system.md`.
* Follow strict anti AI rules: never use glowing neon status dots, pseudo philosophical SaaS slogans, fake transit diagrams, arrow symbols on standard buttons, or SaaS style greetings.
* Preserve natural photographic color for railway imagery (`train_image.jpg`). Never apply heavy monochromatic wash filters.
* Desktop layouts center inside structured framed cards. Mobile screens below 820px collapse to a single column vertical flow.

## Gotchas

* Mutating HTTP requests (POST, PUT, DELETE) must pass through `frontend/js/core/api.js` to ensure valid CSRF token headers.
* Session checks rely on HTTP cookies managed by the browser. Always verify session validity via `frontend/js/core/auth.js`.
* Touch targets on mobile screens must maintain a minimum height of 44px to 48px.

## Related specs

* [docs/design_system.md](../docs/design_system.md)
* [docs/admin_dashboard_visual_spec.md](../docs/admin_dashboard_visual_spec.md)
* [docs/adr/0003-decoupled-frontend-and-headless-backend.md](../docs/adr/0003-decoupled-frontend-and-headless-backend.md)
* [docs/adr/0004-slr-livery-design-system.md](../docs/adr/0004-slr-livery-design-system.md)

_Drafted by /audit from the repo, worth a quick human pass. Edit freely: once a line stops matching this draft, later runs treat it as curated and will flag rather than overwrite it._
