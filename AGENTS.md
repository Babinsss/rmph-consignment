# RMPH Consignment Project Guidelines

## Stack and Environment
- PHP 8.3+, Laravel 13 (`laravel/framework: ^13.17`), Filament 5 (`filament/filament: ^5.12`) admin panel at `/admin` (`App\Providers\Filament\AdminPanelProvider`).
- PDF exports via `barryvdh/laravel-dompdf`, frontend assets via Vite (`@tailwindcss/vite`).
- Tests run on PHPUnit 12 with an in-memory SQLite database configured in `phpunit.xml`.

## Architecture and Domain Rules
- **Inventory Ledger**: All stock mutations must go through `App\Services\InventoryService` (`recordDelivery`, `recordIssuance`, `recordSupplierReturn`, `recordAdjustment`). Keep mutations inside `DB::transaction` with `lockForUpdate()` on `Item` and `StockBatch` rows.
- **FEFO Deduction**: Issuances without an explicit `stock_batch_id` must deduct using `StockBatch::available()->fefo()` (earliest `expiry_date` first, null expiry last, then oldest `received_date` and `id`).
- **Immutable Audit Trail**: `StockMovement` rows are append-only ledger entries. Do not enable update or delete actions on `Delivery`, `Issuance`, `SupplierReturn`, or `StockMovement`.
- **Filament Resources**: Keep resource creation pages thin by delegating transactional writes to `InventoryService` (as in `CreateDelivery`). Follow existing Filament v5 schema/table patterns in `app/Filament/Resources/`.
- **Enums and Policies**: Backed enums in `app/Enums/` implement Filament `HasLabel` and `HasColor`. Role checks use `App\Enums\UserRole` (`Admin`, `ConsignmentOfficer`, `Pharmacist`) enforced by policies in `app/Policies/` and `User::canAccessPanel()`.
- **Reports**: Report queries live in `App\Services\ReportService`, and PDF/CSV streaming lives in `App\Http\Controllers\ReportExportController` and `resources/views/reports/`.

## Verification Commands
- Run tests: `php artisan test`
- Check formatting on changed files: `php vendor/bin/pint --test <path>` (run `php vendor/bin/pint <path>` only on files you edited, not the whole repo unless requested)
- Build frontend assets when CSS/JS changes: `npm run build`

## Engineering and Communication Standards
- Follow the `.agents/skills/writing-code-rules/SKILL.md` skill when writing, editing, reviewing, or explaining code.
- Inspect existing code before making changes. Make targeted edits rather than unnecessary rewrites.
- Keep implementations simple, readable, and secure without duplicate logic, unused code, or overengineering.
- Never claim tests, builds, or checks passed unless you ran them after your final edit and observed the output.
- Communicate in plain, direct English. Keep responses concise, avoid canned phrases, emojis, em dashes, and unnecessary formatting.
