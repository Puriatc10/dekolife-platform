---
name: Dekolife (دکولایف)
description: Persian RTL B2B/B2C building-materials and decoration marketplace design system.
colors:
  brand-50: "#eff8f5"
  brand-100: "#d7eee7"
  brand-200: "#afddcf"
  brand-300: "#7fc4b1"
  brand-500: "#2a8a74"
  brand-600: "#1b715e"
  brand-700: "#175a4c"
  brand-800: "#14483e"
  brand-900: "#0f332c"
  accent-50: "#fdf6ec"
  accent-100: "#f9e7c9"
  accent-200: "#f1ce95"
  accent-400: "#d4922c"
  accent-500: "#b87a17"
  accent-700: "#774c0d"
  accent-800: "#5b3a0c"
  accent-900: "#3e2808"
  neutral-0: "#ffffff"
  neutral-25: "#fcfcfd"
  neutral-50: "#f7f8fa"
  neutral-100: "#f1f2f5"
  neutral-200: "#e4e6eb"
  neutral-300: "#d0d3da"
  neutral-400: "#a8adb8"
  neutral-600: "#5a616e"
  neutral-700: "#3f4550"
  neutral-800: "#2a2f38"
  neutral-900: "#171b21"
  border-control: "#888e99"
  success-bg: "#e8f6ee"
  success-text: "#146b45"
  warning-bg: "#fff4e0"
  warning-text: "#8c6510"
  danger-bg: "#fdecea"
  danger-text: "#b02a18"
  info-bg: "#eaf3fb"
  info-text: "#1f6fb2"
typography:
  display:
    fontFamily: "Vazirmatn, system-ui, sans-serif"
    fontSize: "2.25rem"
    fontWeight: 900
    lineHeight: 1.33
    letterSpacing: "0em"
  page-title:
    fontFamily: "Vazirmatn, system-ui, sans-serif"
    fontSize: "1.5rem"
    fontWeight: 700
    lineHeight: 1.45
    letterSpacing: "0em"
  section-title:
    fontFamily: "Vazirmatn, system-ui, sans-serif"
    fontSize: "1.25rem"
    fontWeight: 700
    lineHeight: 1.5
    letterSpacing: "0em"
  body:
    fontFamily: "Vazirmatn, system-ui, sans-serif"
    fontSize: "0.875rem"
    fontWeight: 400
    lineHeight: 1.75
    letterSpacing: "0em"
  label:
    fontFamily: "Vazirmatn, system-ui, sans-serif"
    fontSize: "0.8125rem"
    fontWeight: 600
    lineHeight: 1.5
    letterSpacing: "0em"
  caption:
    fontFamily: "Vazirmatn, system-ui, sans-serif"
    fontSize: "0.75rem"
    fontWeight: 500
    lineHeight: 1.6
    letterSpacing: "0em"
rounded:
  xs: "4px"
  sm: "8px"
  md: "12px"
  lg: "16px"
  full: "999px"
spacing:
  space-1: "4px"
  space-2: "8px"
  space-3: "12px"
  space-4: "16px"
  space-5: "20px"
  space-6: "24px"
  space-8: "32px"
  space-10: "40px"
components:
  button-primary:
    backgroundColor: "{colors.brand-600}"
    textColor: "{colors.neutral-0}"
    rounded: "{rounded.sm}"
    padding: "8px 16px"
    height: "44px"
  button-primary-hover:
    backgroundColor: "{colors.brand-700}"
    textColor: "{colors.neutral-0}"
  button-secondary:
    backgroundColor: "{colors.neutral-0}"
    textColor: "{colors.neutral-800}"
    rounded: "{rounded.sm}"
    padding: "8px 16px"
    height: "44px"
  button-danger:
    backgroundColor: "{colors.danger-bg}"
    textColor: "{colors.danger-text}"
    rounded: "{rounded.sm}"
    padding: "8px 16px"
    height: "44px"
  card:
    backgroundColor: "{colors.neutral-0}"
    textColor: "{colors.neutral-700}"
    rounded: "{rounded.md}"
    padding: "24px"
  input:
    backgroundColor: "{colors.neutral-0}"
    textColor: "{colors.neutral-900}"
    rounded: "{rounded.sm}"
    padding: "8px 12px"
    height: "44px"
---

# Design System: Dekolife (دکولایف)

## Overview

**Creative North Star: "The Architectural Material Counter"**

Dekolife translates the calm, dependable atmosphere of a modern building-materials showroom into a fast Persian RTL web marketplace. Instead of loud marketplace clutter, high-contrast green-teal anchors every action and trust signal, warm wood-amber highlights offers and loyalty rewards, and generous neutral surfaces let exact integer Toman pricing, stock availability, and waybill tracking read cleanly on a phone screen.

The system governs both the public storefront and all five authenticated panels (consumer, store, supplier, marketer, and admin) through one token file (`resources/css/tokens.css`), one set of anonymous Blade UI components (`resources/views/components/ui/`), one storefront shell (`<x-layouts.storefront>`), one panel shell (`<x-layouts.panel>`), and one auth shell (`<x-layouts.auth>`).

**Key Characteristics:**
- **Bespoke RTL-first architecture:** `<html lang="fa" dir="rtl">` with CSS logical properties throughout and explicit `.numeric-ltr` isolation for SKUs, mobile numbers, postal codes, order references, and waybills.
- **Self-hosted Vazirmatn typography:** Zero external CDN dependencies; variable WOFF2 subsets (`arabic`, `latin-ext`, `latin`) stored in `public/fonts/vazirmatn/`.
- **Trustworthy commerce hierarchy:** Persian digits with U+066C thousands separator and «تومان» via `<x-ui.price>`, fixed Persian status vocabulary with leading SVG icons via `<x-ui.badge>`, and Jalali timestamps in `Asia/Tehran`.
- **Phone-first ergonomics:** Minimum 44px touch targets on primary controls, overflow-safe tables (`<x-ui.table>`), stacked mobile cards for cart and orders, collapsible mobile filters, fixed 5-slot storefront bottom navigation, and a visible logout button on every authenticated view.

## Colors

Dekolife balances architectural green-teal (`#1b715e`) for core actions and navigation with warm wood-amber (`#b87a17` / `#f9e7c9`) strictly reserved for promotions, discounts, and loyalty rewards.

### Primary
- **Showroom Teal** (`#1b715e`): Primary buttons, links, active navigation accents, and focus rings (5.88:1 against white).
- **Deep Teal** (`#175a4c`): Hover/pressed states for primary buttons and active text on pale brand tints.
- **Architectural Pine** (`#14483e`): Structural dark surface for the storefront hero banner and auth side panel, paired with subtle white architectural gridlines.
- **Mint Tint** (`#eff8f5`): Active sidebar items, subtle hover rows, and brand status badges.

### Secondary (Promotional & Loyalty Accent)
- **Warm Amber** (`#b87a17`) / **Highlight Gold** (`#d4922c`): Promotional context accents only—never used for generic submit actions.
- **Amber Wash** (`#fdf6ec`) & **Points Pill** (`#f9e7c9`): Special-offer section background, discount badges, and loyalty point summaries paired with deep walnut ink (`#5b3a0c` / `#3e2808`).

### Neutral & Borders
- **Paper White** (`#ffffff`): Primary cards, sticky headers, sidebars, inputs, and footer.
- **Sunken Slate** (`#f7f8fa`): Page canvas and table headers.
- **Divider Mist** (`#e4e6eb`): Subtle non-interactive structural dividers.
- **Control Slate** (`#888e99`): Interactive borders on inputs, selects, and secondary buttons (≥3:1 non-text contrast).
- **Muted Ink** (`#5a616e`): Secondary metadata, hints, timestamps, and captions (≥5.8:1 on `#f7f8fa` and `#ffffff`).
- **Body Ink** (`#3f4550`) & **Heading Charcoal** (`#171b21`): High-legibility reading inks.

### Semantic Status
- **Success** (`#146b45` on `#e8f6ee`): Delivered, approved, published, active, in stock.
- **Warning** (`#8c6510` on `#fff4e0`): Awaiting payment, awaiting confirmation, pending approval, local debug OTP notice.
- **Danger** (`#b02a18` on `#fdecea`): Cancelled, rejected, archived, out of stock, validation errors, logout/destructive actions.
- **Info** (`#1f6fb2` on `#eaf3fb`): Paid, shipped, processing, informational notes.

### Named Rules
**The Two-Voice Palette Rule.** Green-teal signals action and navigation; warm amber signals offers, discounts, and loyalty rewards. Never use amber as the default form submit color.

**The Text-Plus-Icon Status Rule.** Never convey state by color alone; every `<x-ui.badge>` ships a fixed Persian label and a crisp inline SVG icon.

## Typography

**Primary & Numeric Font:** Self-hosted **Vazirmatn** variable WOFF2 (`100–900`, `font-display: swap`), falling back to `system-ui, -apple-system, sans-serif`. Technical identifiers inside `.numeric-ltr` use `tabular-nums` with `direction: ltr; unicode-bidi: isolate`.

### Hierarchy
- **Display** (900, 36px / 48px, tracking `0`): Hero headlines on desktop storefront banners.
- **Page Title** (700–800, 20–24px / 32–36px, tracking `0`): One `<h1>` per page in storefront and panels.
- **Section Title** (700–800, 18–20px / 30px, tracking `0`): Home rails, card titles, and panel subsections.
- **Body** (400, 14px / 24.5px, tracking `0`): Default UI text, forms, and descriptions with `text-wrap: pretty` and max prose measure `68ch`.
- **Label** (600, 13px / 20px, tracking `0`): Form labels, buttons, table headers, and nav items.
- **Caption** (500, 12px / 19px, tracking `0`): Helper text, timestamps, metadata, and status badges.

### Named Rules
**The Zero-Tracking Persian Rule.** `letter-spacing` is always `0` and `font-style: normal` applies everywhere (`em`/`i` reset to upright) so Persian character joins never fracture.

**The Honest Digits Rule.** Prices, counts, and Jalali dates render with Persian digits (`۰۱۲۳۴۵۶۷۸۹`), U+066C thousands separator, and non-breaking space before «تومان». Technical codes (SKU, OTP, waybill, mobile, email) remain Latin inside `.numeric-ltr`.

## Layout

- **Container:** Centered `max-width: 1440px` (`--container-max`) with responsive inline padding (`16px` mobile, `24px` tablet, `32px` desktop).
- **Spacing Scale:** 4px base (`4, 8, 12, 16, 20, 24, 32, 40px`).
- **Storefront Grids:** Product grids render 2 columns on mobile, 3 on `sm`, 4 on `lg`, and 5 on `xl` (newest rail on home). Horizontal scrollers (`.dk-rail`) use CSS scroll-snap with `padding: 4px 4px 10px` so card edges never clip.
- **Panel Shell:** Single-column drawer layout below `1024px` (`lg`), switching to a `264px` sticky right-side sidebar + flexible main column on `lg+`.
- **Breakpoints:** `sm 640px`, `md 768px`, `lg 1024px`, `xl 1280px`.

## Elevation & Depth

Surfaces sit mostly flat with crisp `1px solid #e4e6eb` hairline borders on a sunken `#f7f8fa` canvas. Elevation relies strictly on soft offset shadows:
- `--shadow-1`: `0 1px 2px rgba(23, 27, 33, 0.06), 0 1px 3px rgba(23, 27, 33, 0.04)` (cards and sticky header).
- `--shadow-2`: `0 4px 12px rgba(23, 27, 33, 0.08)` (product card hover, promo hover).
- `--shadow-3`: `0 8px 24px rgba(23, 27, 33, 0.12)` (floating popovers).
- `--shadow-4`: `0 16px 40px rgba(23, 27, 33, 0.16)` (mobile slide-over drawers).

## Shapes

- **Badges & inline tags:** Full pill (`999px`) or tight corner (`4px`).
- **Buttons, inputs, selects, alerts, nav items:** `8px` (`--radius-sm`).
- **Cards, panels, product cards, table containers:** `12px` (`--radius-md`).
- **Hero banner, featured offer strip, error card:** `16px` (`--radius-lg`).

## Components

All shared primitives live in `resources/views/components/ui/`:
- **`<x-ui.button>`**: `primary`, `secondary`, `ghost`, `danger`, `accent`, `link` variants (`sm 36px / md 44px / lg 48px`), inline SVG icon slot, focus-visible ring, disabled state.
- **`<x-ui.card>`**: Clean bordered white surface with optional header, subtitle, and actions slot; never nested inside another card.
- **`<x-ui.input>`**: Programmatic `<label>`, red asterisk for required fields, hint tied via `aria-describedby`, inline Persian `@error` message with icon and `aria-invalid="true"`, supports `textarea`, `select`, and password reveal toggle.
- **`<x-ui.badge>`**: Fixed Persian status label dictionary (`App\Shared\PersianFormat::statusMeta`) with tone + icon.
- **`<x-ui.table>`**: Responsive horizontal scroll container (`.dk-table-wrap`), tinted sticky-friendly header, zebra striping, tabular numerals, `white-space: nowrap` on `.numeric-ltr` codes and prices.
- **`<x-ui.alert>`**: Inline feedback banner (`success`, `warning`, `danger`, `info`) with appropriate ARIA role (`status` / `alert`).
- **`<x-ui.empty-state>`**: Icon medallion, concise Persian heading, helpful next-step sentence, and primary CTA slot.
- **`<x-ui.pagination>`**: RTL-ordered pagination with Persian range summary («نمایش ۱ تا ۱۲ از ۱۵ کالا»).
- **`<x-ui.price>`**: Integer Toman in Persian digits with U+066C separator, optional strikethrough original + discount pill, preserving `data-amount` for automated verification.
- **`<x-ui.stat>`**: Real-counter KPI block with tonal icon medallion, label, and optional navigation link.
- **`<x-ui.product-card>`**: Square 1:1 thumbnail, discount pill, brand & rating, configurable heading level (`titleTag` `h2`/`h3`), Persian price, stock badge, and compare link.
- **`<x-ui.icon>` / `<x-ui.logo>`**: Single-family inline SVG icon library (1.75px stroke) and geometric Dekolife brand mark.

## Do's and Don'ts

### Do:
- **Do** use CSS logical properties (`ms-*`, `me-*`, `ps-*`, `pe-*`, `border-inline-end`, `text-start`, `text-end`) across all layouts and components.
- **Do** wrap SKUs, tracking/waybill numbers, mobile numbers, emails, OTP codes, and URLs in `.numeric-ltr` (`dir="ltr"`, `unicode-bidi: isolate`).
- **Do** keep the logout button visibly accessible on every authenticated page (both in panel header and drawer/sidebar).
- **Do** load Vazirmatn strictly from `/fonts/vazirmatn/*.woff2` with zero CDN font requests.
- **Do** wrap every data table in `<x-ui.table>` and provide stacked cards on mobile for high-frequency buyer/cart/supplier lists.
- **Do** run `npm run build` and keep `app/` included in `docker/php/Dockerfile`'s assets stage so Tailwind v4 scans module views.

### Don't:
- **Don't** reference arbitrary external marketplace templates, CDN fonts, or new CSS/JS frameworks.
- **Don't** apply negative `letter-spacing`, italics, or uppercase styling to Persian copy.
- **Don't** use one-sided colored border bars inside rounded boxes, gradient text, or decorative emoji icons.
- **Don't** fabricate reviews, testimonials, discounts, or counter numbers; render only real database data.
- **Don't** alter money math, authorization checks, stock locking, CSRF protection, or order state transitions inside UI changes.
