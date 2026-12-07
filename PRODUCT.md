# Product

<!-- impeccable:product-schema 1 -->

## Platform

web

## Users

- **Consignment Officers (Primary)**: Manage catalog items, suppliers, wards, incoming supplier deliveries, supplier returns, physical count adjustments, stock request fulfillment, and consignment reports on desktop workstations in the Consignment Section.
- **Pharmacists (Primary)**: Dispense and issue consignment medical supplies and drugs/medicine to hospital wards or patients, fulfill or reject pending ward stock requests, and monitor batch availability, stock cards, and near-expiry alerts on desktop workstations in the Pharmacy.
- **Ward / Cost Center Users**: Assigned to an active hospital ward (`ward_id`), submit and cancel ward-scoped stock requests and monitor fulfillment status via the Request Tracker; active `CSR`-coded ward users also view CSR iHOMIS sales and charge slips and record daily local cash quantities.
- **Administrators**: Manage user accounts and roles alongside full operational access to inventory, transactions, stock requests, CSR sales reporting, adjustments, and audit reports.

## Product Purpose

RMPH Consignment is the consignment inventory and stock-card management system for Roxas Memorial Provincial Hospital (RMPH). It replaces paper General Form No. 18 (GF-18) Stock Cards with real-time batch tracking, automatic First-Expiry-First-Out (FEFO) deduction, an immutable stock movement audit ledger, and printable PDF and CSV reports.

## Positioning

Unlike generic inventory trackers, RMPH Consignment is built around hospital consignment accountability: append-only `StockMovement` audit entries, automatic FEFO batch allocation with optional manual batch selection, supplier-scoped returns, and General Form No. 18 Stock Card exports.

## Operating Context

- **Environment**: Desktop workstations inside the RMPH Consignment Section and Pharmacy running a Laravel 13 and Filament 5 web application at `/admin`.
- **Daily Workflows**:
  1. Receiving supplier deliveries (`DR / Invoice Number`, batch/lot numbers, expiry dates, unit costs, and quantities).
  2. Submitting ward/cost-center `StockRequest` requisitions, reviewing pending requests for fulfillment (FEFO issuance) or rejection, and tracking request activity by day, month, or year in the Request Tracker.
  3. Issuing/dispensing supplies and medicines (`RIS / Reference No.`) to hospital wards/units (such as CSR, ER, OR, ICU, NICU, DR, Dialysis, Wards, and Pharmacy) or individual patients.
  4. Returning near-expiry, expired, damaged, or overstock batches to their originating consignment supplier.
  5. Recording physical inventory count adjustments with mandatory reason tracking.
  6. Generating Stock on Hand, Delivery History, Utilization/Issuance, Near-Expiry/Expired Stock, and General Form No. 18 Stock Card reports in PDF and CSV formats.
  7. Monitoring CSR Sales & Charge Slips (`CsrSalesReportPage`) by combining read-only iHOMIS charge slips and returns (`DRUMF`, `DRUMN`, `DRUM3`) with daily local cash quantity entries and CSV exports.

## Capabilities and Constraints

- **Architecture**: Laravel 13 (`^13.17`), Filament 5 (`^5.12`), PHP 8.3+, DomPDF (`barryvdh/laravel-dompdf`), Vite (`@tailwindcss/vite`).
- **Inventory Integrity**: All stock mutations must execute transactionally inside `App\Services\InventoryService` with row-level locking (`lockForUpdate()`). `Delivery`, `Issuance`, `SupplierReturn`, and `StockMovement` records are immutable (no edit or delete actions).
- **FEFO Policy**: Automatic issuances deduct from available batches ordered by earliest `expiry_date` first (null expiry last), then oldest `received_date` and `id`.
- **Role Enforcement**: Access is gated by active user status and `App\Enums\UserRole` (`Admin`, `ConsignmentOfficer`, `Pharmacist`, `Ward`) policies. Pharmacists can view inventory/reports, create issuances, and fulfill/reject pending stock requests; Ward users require an active `ward_id` and can create, view, and cancel their own ward's pending stock requests and view their Request Tracker; active `CSR` ward users and Admins can access CSR Sales & Charge Slips (`CsrSalesReportPage`); only Consignment Officers and Admins can create deliveries, supplier returns, stock adjustments, or catalog records; and only Admins manage users.
- **iHOMIS Read-Only Integration**: CSR sales and charge-slip queries (`CsrSalesService`) connect strictly read-only to the external iHOMIS database (`hrqdissue`, `hrqdreturn`, `hclass1`, `hclass2` for `CSSR`/`CSR` locations); local cash quantity overrides/entries are stored separately in `csr_cash_entries` (`CsrCashEntry`).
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
