# Product

<!-- impeccable:product-schema 1 -->

## Platform

web

## Users

- **Primary buyers (stores & installers — فروشگاه / همکار و نصاب):** Trade buyers in Iran's decoration and building-materials market (parquet, flooring, adhesives, skirting, installation accessories) mostly ordering on phones. They need fast search, clear colleague/wholesale pricing vs. retail pricing, stock visibility, reliable checkout with delivery address capture, and straightforward order tracking.
- **Consumers (مصرف‌کننده):** Homeowners and renovation buyers browsing the same catalog at consumer retail prices, comparing products, tracking orders, and earning loyalty points.
- **Suppliers / producers (تأمین‌کننده / تولیدکننده):** Manufacturers and distributors managing their product catalog, per-role pricing, stock levels, sub-orders, confirmation, shipping, and waybill numbers.
- **Marketers (بازاریاب):** Field sales agents using referral links and QR codes to onboard stores, checking attribution, and tracking commissions.
- **Admins (مدیر سامانه):** Platform operators behind mandatory 2FA approving merchants/users, overseeing catalog, orders, sub-orders, payments, refunds, counters, and audit events.

## Product Purpose

Dekolife (سامانه دکولایف) is a Persian RTL B2B/B2C multi-vendor building-materials marketplace for Iran. It replaces informal phone-call pricing and paper catalogues with one trustworthy web platform (and installable PWA) spanning role-scoped pricing, loyalty points and tiered next-invoice discounts, marketer QR attribution, order splitting into supplier sub-orders, payments, and auditable fulfilment.

Success means buyers on phones can find materials, verify the right price for their active role, place orders without friction, and track every shipment clearly, while suppliers, marketers, and admins manage daily operations with zero ambiguity.

## Positioning

- Role-scoped pricing on one shared catalog: consumers see retail prices; verified stores/colleagues see colleague/wholesale prices according to their active role.
- Multi-vendor parent-order and supplier sub-order fulfilment with explicit Persian status tracking and waybill recording.
- Built-in field-sales attribution (unique marketer referral links and QR codes) paired with loyalty points and tiered next-invoice discounts (4% / 5%).
- Bespoke Persian RTL-first design (no ready-made marketplace template per contract Appendix 2 clause 1), structured around a familiar, trustworthy modern Persian marketplace storefront (Appendix 2 clause 2: search bar, categories, hero banner, special offers, best sellers, newest products).

## Operating Context

- **Mobile-first field and shop usage:** Stores and installers check prices, stock, and orders on smartphones in bright showrooms or job sites; touch targets, legibility, and zero horizontal scrolling on small screens matter as much as desktop density.
- **Panel workflows:** Suppliers confirm and ship sub-orders with waybills; marketers share referral links/QR codes and inspect commissions; admins verify merchants, users, payments, refunds, and counters.
- **Money and calendar conventions:** All money is integer Toman (never Rial, never floats), formatted with Persian digits and U+066C thousands separators plus «تومان». Dates and timestamps reflect `Asia/Tehran` Jalali conventions where displayed.
- **Local demo environment:** Demo stack runs at `http://localhost:8080` via Docker Compose (accounts and walkthrough in `docs/demo/script-fa.md`).

## Capabilities and Constraints

- **Stack:** Existing Laravel 13 modular monolith, MySQL 8, Blade + Livewire 4 + Tailwind CSS v4 + Vite 8. No new JS or CSS framework beyond what the repository already uses.
- **UI-only scope:** Presentation layer refinements must never alter money calculation, authentication/2FA, stock reservation, or order/sub-order state machine logic.
- **RTL-first, Persian only:** `<html lang="fa" dir="rtl">`, CSS logical properties, LTR islands only for technical identifiers (SKU, postal code, mobile/email, tracking/waybill codes, OTP, IBAN).
- **Contract Appendix 2 constraints:** Custom UX/UI (no ready-made user-facing template). Storefront home includes search bar, categories, banner, special offers, best sellers, and newest products.
- **Security and PWA constraints:** Service worker (`public/sw.js`) caches only `/build/` and `/icons/` and never API, money, checkout, or HTML responses. Admin panel stays separated behind `admin.2fa` and is not installable.
- **Existing tests and preview capture:** Every existing Pest/PHPStan/Pint check and `php artisan preview:capture` must continue to return 200 and pass.

## Brand Commitments

- **Name:** دکولایف (`config('app.brand.fa')`, Dekolife).
- **Tone and voice:** Trustworthy, direct, respectful Persian commercial copy; imperative 1–3 word action labels; fixed Persian status vocabulary; errors explain both the problem and the next step. Do not change business text meaning.
- **Typography commitment:** **Vazirmatn** (self-hosted WOFF2, Arabic/Persian + Latin subsets, zero CDN).
- **Palette baseline:** Grounded in `docs/UX/design-system.md` (Dekolife green-teal primary `#1B715E`, warm wood/amber promotional accent `#B87A17` / `#D4922C`, crisp neutral surfaces).

## Evidence on Hand

- `docs/UX/design-system.md` — Baseline color ramps, typography scale, spacing, radii, shadows, fixed Persian status/role vocabulary.
- `docs/UX/navigation-and-layout.md` — Shell anatomy, storefront header/mobile nav, panel sidebars, RTL rules, WCAG 2.1 AA targets.
- `docs/product/product-vision.md` — Contract-backed problem statement, target market, role value propositions, and business model.
- `docs/demo/script-fa.md` — Demo accounts and end-to-end 5-minute walkthrough.
- Seeded demo catalog products, SVG product thumbnails, and merchant/order data in `database/seeders/`.
- **Absences not to fabricate:** Do not invent fake customer testimonials, ratings, or press quotes. Only show real database counts, products, categories, and seeded demo records (or explicitly labelled contract/feature highlights without fake social proof).

## Product Principles

1. **Clarity over ornament:** Buyers checking prices on a phone need instant hierarchy—title, unit price in Persian Toman, stock status, and one clear primary action.
2. **One cohesive system across storefront and panels:** Public browsing, checkout, buyer orders, supplier operations, marketer tools, and admin oversight share one visual vocabulary, one storefront layout, and one panel layout.
3. **Trust through transparency:** Always show which role/price tier is active, exact integer Toman amounts, explicit stock availability, and clear Persian statuses—never hide critical context behind color alone.
4. **Mobile ergonomics first:** Phone buyers and field installers never encounter horizontal table overflow, tiny tap targets, or hidden logout/navigation controls.
5. **Preserve verified behavior:** Every UI improvement leaves authorization, pricing math, stock locking, CSRF protection, and state transitions untouched.

## Accessibility & Inclusion

- Target WCAG 2.1 AA: ≥4.5:1 contrast for body and muted text, ≥3:1 for large text and interactive boundaries, visible `:focus-visible` rings, programmatic `<label>` associations with Persian errors linked via `aria-describedby`, `44×44px` comfortable touch targets where practical, semantic landmarks and tables, `prefers-reduced-motion` support, and clear RTL/bidi isolation for technical strings.
