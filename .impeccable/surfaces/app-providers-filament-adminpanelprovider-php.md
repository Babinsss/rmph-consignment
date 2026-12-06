---
version: 1
slug: "app-providers-filament-adminpanelprovider-php"
primary_target: "app/Providers/Filament/AdminPanelProvider.php"
related_targets: ["resources/css/filament/admin/theme.css","app/Filament/Widgets/InventoryOverviewStats.php","app/Filament/Widgets/LowStockAlertWidget.php","app/Filament/Widgets/NearExpiryAlertWidget.php","app/Filament/Pages/ReportsPage.php","resources/views/filament/pages/reports-page.blade.php","resources/views/reports/layout.blade.php"]
---

# RMPH Consignment Admin & Reports Surface

- **Mode**: operate
- **Audience**: Consignment Officers, Pharmacists, and Administrators on bright desktop workstations in the RMPH Consignment Section and Pharmacy.
- **Job**: Track active catalog stock, act on low-stock and expiry alerts, process Deliveries/Issuances/Returns with live validation, and export General Form No. 18 PDFs and CSVs.
- **Constraints**: Light-only clinical workspace; minimal UI text (1-2 word column headers, no verbose helper prose); keep official GF-18 labels on PDFs; preserve `InventoryService`, FEFO logic, and policies.

## Direction contract

THESIS: Capiz Clinical Dispatch replaces stock blue-gray Filament defaults with a crisp, light-first RMPH navy and porcelain workspace that surfaces live stock totals and clickable expiry alerts without visual clutter.

OWN-WORLD: Deep RMPH navy (`#0B2A6B`) navigation rail and table headers, porcelain (`#F8FAFC`) ground, crisp white (`#FFFFFF`) hairline-bordered panels (`#E2E8F0`), slate ink (`#0F172A` / `#475569`), and subtle RMPH crimson (`#C81E2A`) reserved for the thin top hospital seal rule, zero-stock/expired alerts, and PDF emphasis.

STORY: Staff confirm stock posture and expiry risk in seconds from compact tabular alerts, click straight into action, and submit validated deliveries, issuances, and returns with live unit and PHP totals.

FIRST VIEWPORT: A subtle 2px navy-to-crimson hospital seal hairline tops a deep RMPH navy left rail (`rmph-logo.jpg`, tightened group labels) beside a bright top bar with quick `Delivery` and `Issue` triggers, a unified 4-cell KPI strip, and clickable Low Stock and Expiry Watch tables.

FORM: Candidate 7 (Capiz Clinical Dispatch), `seed:0905e9a48cc2823c`. Raised with strict tabular numerals across all numeric columns, zero duplicate status labels, and top-of-view filter scope.

FINISH: unreviewed and undocumented is unfinished; this build ends with the finish review, the verdict, DESIGN.md, and every shipping raster carrying its provenance
