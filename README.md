<div align="center">

# Kobiza

### Sell online. Sell in person. Run the business from one workspace.

**A multi-tenant commerce and business-management SaaS built for African merchants.**

[![Laravel](https://img.shields.io/badge/Laravel-13-FE2D20?logo=laravel&logoColor=white)](https://laravel.com)
[![React](https://img.shields.io/badge/React-19-61DAFB?logo=react&logoColor=040B26)](https://react.dev)
[![TypeScript](https://img.shields.io/badge/TypeScript-5-3178C6?logo=typescript&logoColor=white)](https://www.typescriptlang.org)
[![Tests](https://img.shields.io/badge/tests-116%20passing-FE6207)](#quality-and-security)
[![CI](https://github.com/oprahayo/kobiza/actions/workflows/ci.yml/badge.svg)](https://github.com/oprahayo/kobiza/actions/workflows/ci.yml)

</div>

![Kobiza merchant dashboard](docs/screenshots/dashboard.jpg)

## The product

Kobiza combines the tools a growing merchant normally has to manage across several applications: a public online store, web POS, invoicing, inventory, customer CRM, procurement, hospitality operations, marketing, payments and Nigerian business services.

The application is responsive and installable as a Progressive Web App, so the same workspace works on phones, tablets, computers and browser-enabled Android POS devices.

> This repository presents the working product as a portfolio project. A hosted public demo is not currently available; the screenshots below were captured directly from the local application.

## Product highlights

| Commerce | Operations | Growth |
| --- | --- | --- |
| Public mini-store, cart and guest checkout | Products, variations and multi-location inventory | Promotions and tenant-scoped coupons |
| Touch-friendly browser POS | Suppliers, purchase orders and stock receiving | Segments and consent-aware campaigns |
| Orders, quotations and invoices | Expenses, shifts, taxes and reports | Loyalty, referrals and abandoned-cart recovery |
| Partial, split and online payments | Hospitality tables and preparation stations | Verified reviews and product alerts |
| PDF and QR-verifiable receipts | Staff roles, permissions and audit logs | Events, deposits and secure QR tickets |

Additional capabilities include Paystack-ready payment flows, CAC verification and business-name registration architecture, customer statements, searchable global records, server-generated financial reports, barcode labels, camera scanning and automated reminders.

## Product gallery

| Catalogue and inventory | Kobiza POS |
| --- | --- |
| ![Kobiza products and inventory](docs/screenshots/products.jpg) | ![Kobiza browser POS](docs/screenshots/pos.jpg) |

| Public storefront | Marketing centre |
| --- | --- |
| ![Kobiza public storefront](docs/screenshots/storefront.jpg) | ![Kobiza marketing centre](docs/screenshots/marketing.jpg) |

## A shared transaction engine

Kobiza does not maintain separate business logic for storefront, POS and manual sales. Every channel uses the same tenant-aware services and produces the same reliable records.

```mermaid
flowchart LR
    A["Storefront / POS / Manual order"] --> B["Central sales and pricing engine"]
    B --> C["Order"]
    C --> D["Invoice"]
    D --> E["Payment"]
    E --> F["Receipt"]
    C --> G["Inventory movement"]
    E --> H["Reports and automation"]
```

## Scan Engine

The scanner layer is deliberately separated from sales logic. Camera, USB, Bluetooth and future native-terminal adapters all resolve codes through one tenant-scoped product endpoint.

- Code 128, EAN-13, EAN-8, UPC-A, UPC-E, QR and Data Matrix support
- Browser `BarcodeDetector` with ZXing fallback
- Keyboard-wedge scanner support without a focused input
- Exact product-variation and location-stock resolution
- Continuous scanning and duplicate suppression
- Event ticket check-in through the same scanner interface
- Offline lookup cache preparation and queued-sale states

## Multi-tenant and security design

- Business ownership enforced on domain records and service queries
- Configurable staff roles and permissions
- Secure random public tokens instead of database IDs
- Verified and idempotent payment webhooks
- Idempotent campaigns, referral rewards and event check-ins
- Audited financial and sensitive changes
- Consent history and promotional opt-out enforcement
- Rate-limited public document and statement links
- Cross-tenant feature tests across the product
- Secrets and local databases excluded from source control

## Technology

- **Backend:** PHP 8.3+, Laravel 13, Laravel Sanctum
- **Frontend:** React 19, TypeScript, Inertia.js and Tailwind CSS
- **Data:** SQLite locally; schema is compatible with production SQL deployments
- **Documents:** Dompdf, Endroid QR Code and Picqer Barcode Generator
- **Scanning:** Barcode Detector API and ZXing
- **Build and tests:** Vite, PHPUnit, Vitest and Laravel Pint

## Local setup

Requirements: PHP 8.3+, Composer, Node.js 22+ and SQLite.

```bash
git clone https://github.com/oprahayo/kobiza.git
cd kobiza

composer install
cp .env.example .env
php artisan key:generate
touch database/database.sqlite
php artisan migrate

npm install
npm run build
php artisan serve
```

Open `http://127.0.0.1:8000` and create the first merchant account through the onboarding flow.

For active frontend development, run `npm run dev` in a second terminal.

## Quality and security

The current application regression suite contains **116 passing tests with 1,265 assertions**, including dedicated tenant-isolation coverage.

```bash
php artisan test --compact
npm run test:scan
npm run build
./vendor/bin/pint --test
```

GitHub Actions runs the PHP tests, scanner tests, formatter check and production frontend build on every push and pull request.

## Product scope

Kobiza currently covers nine connected product increments:

1. Authentication, business workspaces and onboarding
2. Catalogue, variations and inventory
3. Customers and the central sales engine
4. Invoices, payments, receipts, barcodes, QR codes and scanning
5. Storefront, checkout, shipping, hospitality and real-time operations
6. Finance, CRM, reports, staff operations and automation
7. CAC verification and business-registration workflows
8. Suppliers, procurement, stock receiving, returns and payables
9. Marketing, loyalty, referrals, reviews, product alerts and events

## Brand

Kobiza's interface uses its official orange shopping-bag identity and compact visual system:

- Primary orange: `#FE6207`
- Secondary orange: `#FE851D`
- Dark navy: `#040B26`
- Light background: `#FFF8F3`

## License

This portfolio project is available under the [MIT License](LICENSE).
