# Product

<!-- impeccable:product-schema 1 -->

## Platform

web

## Users

- **Consignment Officers (Primary)**: Manage catalog items, suppliers, wards, incoming supplier deliveries, supplier returns, physical count adjustments, and consignment reports on desktop workstations in the Consignment Section.
- **Pharmacists (Primary)**: Dispense and issue consignment medical supplies and drugs/medicine to hospital wards or patients, and monitor batch availability, stock cards, and near-expiry alerts on desktop workstations in the Pharmacy.
- **Administrators**: Manage user accounts and roles alongside full operational access to inventory, transactions, adjustments, and audit reports.

## Product Purpose

RMPH Consignment is the consignment inventory and stock-card management system for Roxas Memorial Provincial Hospital (RMPH). It replaces paper General Form No. 18 (GF-18) Stock Cards with real-time batch tracking, automatic First-Expiry-First-Out (FEFO) deduction, an immutable stock movement audit ledger, and printable PDF and CSV reports.

## Positioning

Unlike generic inventory trackers, RMPH Consignment is built around hospital consignment accountability: append-only `StockMovement` audit entries, automatic FEFO batch allocation with optional manual batch selection, supplier-scoped returns, and General Form No. 18 Stock Card exports.

## Operating Context

- **Environment**: Desktop workstations inside the RMPH Consignment Section and Pharmacy running a Laravel 13 and Filament 5 web application at `/admin`.
- **Daily Workflows**:
  1. Receiving supplier deliveries (`DR / Invoice Number`, batch/lot numbers, expiry dates, unit costs, and quantities).
  2. Issuing/dispensing supplies and medicines (`RIS / Reference No.`) to hospital wards/units (such as CSR, ER, OR, ICU, NICU, DR, Dialysis, Wards, and Pharmacy) or individual patients.
  3. Returning near-expiry, expired, damaged, or overstock batches to their originating consignment supplier.
  4. Recording physical inventory count adjustments with mandatory reason tracking.
  5. Generating Stock on Hand, Delivery History, Utilization/Issuance, Near-Expiry/Expired Stock, and General Form No. 18 Stock Card reports in PDF and CSV formats.

## Capabilities and Constraints

- **Architecture**: Laravel 13 (`^13.17`), Filament 5 (`^5.12`), PHP 8.3+, DomPDF (`barryvdh/laravel-dompdf`), Vite (`@tailwindcss/vite`).
- **Inventory Integrity**: All stock mutations must execute transactionally inside `App\Services\InventoryService` with row-level locking (`lockForUpdate()`). `Delivery`, `Issuance`, `SupplierReturn`, and `StockMovement` records are immutable (no edit or delete actions).
- **FEFO Policy**: Automatic issuances deduct from available batches ordered by earliest `expiry_date` first (null expiry last), then oldest `received_date` and `id`.
- **Role Enforcement**: Access is gated by active user status and `App\Enums\UserRole` (`Admin`, `ConsignmentOfficer`, `Pharmacist`) policies. Pharmacists can view inventory/reports and create issuances, while only Consignment Officers and Admins can create deliveries, supplier returns, stock adjustments, or catalog records, and only Admins manage users.
- **Domain Terminology**: Uses hospital consignment terms including General Form No. 18 (GF-18), Stock No., Delivery Receipt (DR), Requisition and Issue Slip (RIS), Batch / Lot #, Reorder Point, and Philippine Peso (`PHP`).

## Brand Commitments

- **Organization Name**: Roxas Memorial Provincial Hospital (RMPH), Province of Capiz, Consignment Section (Medical Supplies & Drugs & Medicine).
- **Official Logo Asset**: `public/images/rmph-logo.jpg` (used in the Filament panel brand header, favicon, and PDF report headers).
- **Structural Commitment**: Preserve official RMPH branding, General Form No. 18 terminology, and the Filament v5 admin architecture.

## Evidence on Hand

- Seeded hospital wards/departments/pharmacies (16 units) and role accounts in `database/seeders/DatabaseSeeder.php`.
- Seeded medical supply stock card records from `database/seeders/data/medical_supplies_stock_cards.csv` via `database/seeders/StockCardCsvSeeder.php`.
- Hospital logo at `public/images/rmph-logo.jpg`.
- Print report templates in `resources/views/reports/` (`layout.blade.php`, `stock_card.blade.php`, `stock_on_hand.blade.php`, `deliveries.blade.php`, `utilization.blade.php`, `near_expiry.blade.php`).

## Product Principles

- **Audit integrity over convenience**: Every quantity change is transactional and permanently logged in the Stock Card Ledger.
- **Expiry safety by default**: Default FEFO deduction and 90-day expiry visibility prevent expired stock from sitting idle or being issued out of order.
- **Operational clarity on desktop**: Prioritize fast scanability, clear status cues, and low-friction multi-line entry for high-volume receiving and dispensing.
- **Compliance fidelity**: Keep official RMPH labels, reference numbers, and GF-18 report outputs consistent with hospital audit requirements.
