---
name: RMPH Consignment
description: Light-first hospital consignment workspace anchored by RMPH navy navigation, porcelain surfaces, slate hairlines, and restrained crimson alerts.
colors:
  primary: "#0b2a6b"
  primary-deep: "#092257"
  primary-mid: "#133b8a"
  primary-soft: "#eff4ff"
  danger: "#c81e2a"
  danger-soft: "#fef2f2"
  ground: "#f8fafc"
  surface: "#ffffff"
  border: "#e2e8f0"
  ink: "#0f172a"
  muted: "#475569"
typography:
  headline:
    fontFamily: "Inter, ui-sans-serif, system-ui, sans-serif"
    fontSize: "1.5rem"
    fontWeight: 700
    lineHeight: 1.25
    letterSpacing: "-0.015em"
  title:
    fontFamily: "Inter, ui-sans-serif, system-ui, sans-serif"
    fontSize: "1rem"
    fontWeight: 600
    lineHeight: 1.4
    letterSpacing: "-0.01em"
  body:
    fontFamily: "Inter, ui-sans-serif, system-ui, sans-serif"
    fontSize: "0.875rem"
    fontWeight: 400
    lineHeight: 1.5
    letterSpacing: "0em"
  label:
    fontFamily: "Inter, ui-sans-serif, system-ui, sans-serif"
    fontSize: "0.75rem"
    fontWeight: 600
    lineHeight: 1.35
    letterSpacing: "0.02em"
rounded:
  sm: "6px"
  md: "8px"
  lg: "12px"
  full: "9999px"
spacing:
  xs: "4px"
  sm: "8px"
  md: "16px"
  lg: "24px"
components:
  button-primary:
    backgroundColor: "{colors.primary}"
    textColor: "{colors.surface}"
    rounded: "{rounded.md}"
    padding: "8px 14px"
  button-primary-hover:
    backgroundColor: "{colors.primary-deep}"
  button-danger:
    backgroundColor: "{colors.danger}"
    textColor: "{colors.surface}"
    rounded: "{rounded.md}"
    padding: "8px 14px"
  card-panel:
    backgroundColor: "{colors.surface}"
    textColor: "{colors.ink}"
    rounded: "{rounded.lg}"
    padding: "16px"
  summary-bar:
    backgroundColor: "{colors.ground}"
    textColor: "{colors.muted}"
    rounded: "{rounded.md}"
    padding: "12px 16px"
---

# Design System: RMPH Consignment

## Overview

**Creative North Star: "Capiz Clinical Dispatch"**

RMPH Consignment uses a bright, low-noise operational system built for daytime pharmacy and consignment workstations at Roxas Memorial Provincial Hospital. The palette is drawn directly from the hospital seal: deep RMPH navy anchors navigation and primary actions, cool porcelain and white carry dense inventory tables, and muted crimson appears only in the top 2px hospital seal hairline, expired or out-of-stock alerts, and PDF export actions.

Copy stays minimal and direct across forms, tables, and filters so staff scan stock levels, batch expiries, and transaction totals without reading prose. Official hospital titles and General Form No. 18 (GF-18) headings remain explicit on printable PDF reports.

**Key Characteristics:**
- Light-only clinical canvas (`#f8fafc`) with crisp `#ffffff` panels and `1px solid #e2e8f0` hairlines.
- Deep RMPH navy (`#0b2a6b`) full-height navigation rail paired with a 2px navy-to-crimson top seal hairline.
- Tabular numerals (`font-variant-numeric: tabular-nums`) enforced on all KPI metrics, table cells, PDF numeric columns, and live form summaries.
- Zero duplicate status indicators: each table row shows quantity as plain right-aligned numbers and status as a single badge.

## Colors

The palette balances clinical neutrality with disciplined navy authority and restrained crimson alerts.

### Primary
- **RMPH Navy** (`#0b2a6b`): Left sidebar background, page headings, primary CTA buttons (`Issue Stock`, `Create`, `Export CSV`), active focus rings, and PDF table headers.
- **RMPH Deep Navy** (`#092257`): Sidebar border hairlines and primary hover states.
- **RMPH Soft Navy** (`#eff4ff`): PDF summary rows and subtle selection highlights.

### Secondary
- **RMPH Crimson** (`#c81e2a`): Top 2px seal hairline accent (`16%` trailing segment), `Out` and `Expired` status indicators, PDF report titles, and `Export PDF` button.

### Neutral
- **Clinical Porcelain** (`#f8fafc`): Main application canvas, table header row tint, and live summary bar fill.
- **Pure White** (`#ffffff`): Elevated cards, topbar, form sections, and login container.
- **Slate Hairline** (`#e2e8f0`): Structural 1px borders across cards, tables, topbar, and summary bars.
- **Slate Ink** (`#0f172a`): Primary body text and numeric totals.
- **Slate Muted** (`#475569`): Table headers, field labels, and report metadata.

### Named Rules
**The Restrained Crimson Rule.** RMPH Crimson (`#c81e2a`) is reserved strictly for the 2px top seal bar, critical stockout or expiry states, and PDF export actions. Never use crimson for decorative containers or general navigation highlights.

## Typography

**Display & Body Font:** `Inter, ui-sans-serif, system-ui, sans-serif` (served locally by Filament assets).
**PDF Print Font:** `DejaVu Sans, sans-serif` in `resources/views/reports/layout.blade.php`.

**Character:** Compact, neutral workhorse sans with tight heading tracking and tabular figures for aligned financial and quantity columns.

### Hierarchy
- **Headline** (`700`, `1.5rem`, `1.25` line-height, `-0.015em` tracking): Page titles (`Overview`, `Reports`, resource headers) in `#0b2a6b`.
- **Title** (`600`, `1rem`, `1.4` line-height): Section headings (`Delivery Details`, `Filters`, widget titles).
- **Body** (`400`, `0.875rem`, `1.5` line-height): Table cell copy, form inputs, and preview tables.
- **Label** (`600`, `0.75rem`, `1.35` line-height): Table column headers, sidebar group headings (`0.6875rem` uppercase `#93c5fd`), and status badges.

### Named Rules
**The Tabular Figures Rule.** Every quantity, cost, stock balance, and summary metric must render with `font-variant-numeric: tabular-nums` and right alignment in tables.

## Layout

- **Shell**: Collapsible `15.5rem` deep navy left rail paired with a `4rem` white topbar and full-width (`Width::Full`) fluid content canvas.
- **Forms**: Top-level `Section` blocks use `columnSpanFull()` so header details stack cleanly above full-width multi-line repeaters (`Deliveries`, `Issuances`, `Returns`).
- **Tables**: Full-width responsive tables with `min-w-48` on item descriptions so mobile (`390px`) rows wrap naturally inside horizontal scroll containers without collapsing word-by-word.

## Elevation & Depth

Surfaces rely on `1px solid #e2e8f0` structural hairlines over `#f8fafc` ground rather than heavy drop shadows. Cards and tables carry only a whisper structural shadow (`0 1px 2px rgba(15, 23, 42, 0.03)`).

### Named Rules
**The Hairline Separation Rule.** Separate containers with `1px solid #e2e8f0` borders and tonal ground shifts (`#f8fafc` vs `#ffffff`) rather than decorative drop shadows or `>1px` colored side borders.

## Shapes

- **Panels & Tables**: `0.75rem` (`12px`) border radius with `1px` borders.
- **Buttons, Inputs & Summary Bars**: `0.5rem` (`8px`) border radius.
- **Hospital Seal & Status Pills**: Full pill/circle (`9999px`) for the `rmph-logo.jpg` avatar and compact status badges.

## Components

### Buttons
- **Primary**: `#0b2a6b` background, `#ffffff` text, `8px` radius, transitions smoothly (`150ms`) to `#092257` on hover.
- **Danger / PDF**: `#c81e2a` background, `#ffffff` text, reserved for `Export PDF` and destructive confirmations.
- **Secondary / Quiet**: `#ffffff` background, `1px solid #cbd5e1` border, `#0f172a` text (`Receive`, `Card`, `Return`).

### Cards / Containers
- **Corner Style**: `12px` radius (`0.75rem`).
- **Background**: `#ffffff` over `#f8fafc` canvas.
- **Border**: `1px solid #e2e8f0`.
- **Signature Component (`rmph-summary-bar`)**: `#f8fafc` fill, `1px solid #e2e8f0` border, `8px` radius, flex-between layout showing live line count, total units, and PHP cost.

### Navigation
- **Sidebar**: `#0b2a6b` rail with `#ffffff` brand lockup, `#93c5fd` uppercase group headers, `#e2e8f0` links, and active state using `rgba(255, 255, 255, 0.15)` fill with a `1px solid rgba(255, 255, 255, 0.22)` border.

## Do's and Don'ts

### Do:
- **Do** keep column headers to 1 or 2 words (`Stock #`, `Item`, `On Hand`, `Reorder`, `Expiry`, `Status`).
- **Do** stack `Section` blocks with `columnSpanFull()` on transaction forms so item repeaters get full horizontal room.
- **Do** use `->native(false)` or `appearance: none` with `::picker-icon { display: none }` on selects so dropdowns render single chevrons cleanly.
- **Do** include a live `rmph-summary-bar` and stock-cap validation on multi-line stock transactions.

### Don't:
- **Don't** enable dark mode on this clinical workspace.
- **Don't** reuse Filament's `.fi-ta-ctn` class on custom non-Filament Blade wrappers (its `flex` layout splits children sideways).
- **Don't** duplicate stock status in both the numeric `On Hand` column and a separate `Status` column.
- **Don't** add `>1px` colored `border-left` stripes or verbose helper paragraphs under routine fields.
