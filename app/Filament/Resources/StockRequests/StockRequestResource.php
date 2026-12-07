<?php

namespace App\Filament\Resources\StockRequests;

use App\Enums\StockRequestStatus;
use App\Filament\Resources\StockRequests\Pages\CreateStockRequest;
use App\Filament\Resources\StockRequests\Pages\ListStockRequests;
use App\Filament\Resources\StockRequests\Pages\ViewStockRequest;
use App\Filament\Resources\StockRequests\RelationManagers\ItemsRelationManager;
use App\Models\Item;
use App\Models\StockRequest;
use App\Models\Ward;
use App\Services\StockRequestService;
use BackedEnum;
use Filament\Actions\Action;
use Filament\Actions\ViewAction;
use Filament\Forms\Components\DatePicker;
use Filament\Forms\Components\Repeater;
use Filament\Forms\Components\Select;
use Filament\Forms\Components\Textarea;
use Filament\Forms\Components\TextInput;
use Filament\Infolists\Components\TextEntry;
use Filament\Notifications\Notification;
use Filament\Resources\Resource;
use Filament\Schemas\Components\Section;
use Filament\Schemas\Components\Utilities\Get;
use Filament\Schemas\Schema;
use Filament\Support\Icons\Heroicon;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Filters\Filter;
use Filament\Tables\Filters\SelectFilter;
use Filament\Tables\Table;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\HtmlString;
use Illuminate\Support\Js;
use UnitEnum;

class StockRequestResource extends Resource
{
    protected static ?string $model = StockRequest::class;

    protected static string|BackedEnum|null $navigationIcon = Heroicon::OutlinedClipboardDocumentCheck;

    protected static string|UnitEnum|null $navigationGroup = 'Transactions';

    protected static ?string $navigationLabel = 'Requests';

    protected static ?string $modelLabel = 'Stock Request';

    protected static ?int $navigationSort = 0;

    protected static ?string $recordTitleAttribute = 'reference_no';

    public static function getNavigationBadge(): ?string
    {
        $user = auth()->user();
        if (! $user?->is_active) {
            return null;
        }

        $query = StockRequest::query()->where('status', StockRequestStatus::Pending->value);
        if ($user->isWard()) {
            $query->where('ward_id', $user->ward_id);
        }

        $count = $query->count();

        return $count > 0 ? (string) $count : null;
    }

    public static function getNavigationBadgeColor(): ?string
    {
        return 'warning';
    }

    public static function getEloquentQuery(): Builder
    {
        $query = parent::getEloquentQuery()
            ->with(['ward', 'requester', 'processor', 'issuance'])
            ->withSum('items', 'quantity_requested')
            ->withSum('items', 'quantity_issued');

        $user = auth()->user();
        if ($user?->isWard()) {
            $query->where('ward_id', $user->ward_id);
        }

        return $query;
    }

    public static function form(Schema $schema): Schema
    {
        $isWard = auth()->user()?->isWard() ?? false;

        return $schema
            ->components([
                Section::make('Request Details')
                    ->columns(3)
                    ->columnSpanFull()
                    ->schema([
                        TextInput::make('reference_no')
                            ->label('Req #')
                            ->required()
                            ->unique(ignoreRecord: true)
                            ->maxLength(80)
                            ->default(fn (): string => 'REQ-'.now()->format('Ymd-His')),
                        Select::make('ward_id')
                            ->label('Ward / Unit')
                            ->options(fn () => Ward::query()->where('is_active', true)->orderBy('name')->pluck('name', 'id'))
                            ->default(fn (): ?int => auth()->user()?->ward_id)
                            ->disabled($isWard)
                            ->dehydrated()
                            ->searchable()
                            ->required(),
                        DatePicker::make('request_date')
                            ->label('Date')
                            ->default(now())
                            ->required(),
                        TextEntry::make('status')
                            ->label('Status')
                            ->badge()
                            ->visibleOn('view'),
                        TextEntry::make('rejection_reason')
                            ->label('Rejection Reason')
                            ->columnSpan(2)
                            ->visible(fn (?StockRequest $record): bool => filled($record?->rejection_reason)),
                        Textarea::make('notes')
                            ->label('Notes')
                            ->rows(2)
                            ->columnSpanFull(),
                    ]),
                Section::make('Requested Items')
                    ->columnSpanFull()
                    ->visibleOn('create')
                    ->schema([
                        Repeater::make('lines')
                            ->hiddenLabel()
                            ->minItems(1)
                            ->defaultItems(1)
                            ->columns(['default' => 1, 'md' => 6])
                            ->live(onBlur: true)
                            ->schema([
                                Select::make('item_id')
                                    ->label('Item')
                                    ->options(fn () => Item::query()
                                        ->withCurrentStock()
                                        ->where('is_active', true)
                                        ->orderBy('description')
                                        ->get()
                                        ->mapWithKeys(function (Item $item): array {
                                            $status = match (true) {
                                                $item->current_stock === 0 => 'Out',
                                                $item->isLowStock() => 'Low',
                                                default => 'In Stock',
                                            };

                                            return [$item->id => "{$item->description} ({$item->unit}) [{$status}]"];
                                        }))
                                    ->searchable()
                                    ->required()
                                    ->columnSpan(['md' => 4]),
                                TextInput::make('quantity_requested')
                                    ->label('Qty')
                                    ->numeric()
                                    ->minValue(1)
                                    ->live(onBlur: true)
                                    ->required()
                                    ->columnSpan(['md' => 1]),
                                TextInput::make('notes')
                                    ->label('Note')
                                    ->maxLength(255)
                                    ->columnSpan(['md' => 1]),
                            ]),
                        TextEntry::make('request_summary')
                            ->hiddenLabel()
                            ->html()
                            ->state(function (Get $get): HtmlString {
                                $lines = collect($get('lines') ?? []);
                                $units = $lines->sum(fn ($l): int => max(0, (int) ($l['quantity_requested'] ?? 0)));

                                return new HtmlString(view('filament.components.transaction-summary', [
                                    'lines' => $lines->count(),
                                    'units' => $units,
                                ])->render());
                            }),
                    ]),
            ]);
    }

    public static function table(Table $table): Table
    {
        $isWard = auth()->user()?->isWard() ?? false;

        return $table
            ->defaultSort('id', 'desc')
            ->columns([
                TextColumn::make('reference_no')
                    ->label('Req #')
                    ->searchable()
                    ->sortable()
                    ->weight('semibold'),
                TextColumn::make('request_date')
                    ->label('Date')
                    ->date('M d, Y')
                    ->sortable(),
                TextColumn::make('ward.name')
                    ->label('Ward')
                    ->searchable()
                    ->sortable()
                    ->hidden($isWard),
                TextColumn::make('items_sum_quantity_requested')
                    ->label('Requested')
                    ->numeric()
                    ->default(0)
                    ->alignEnd(),
                TextColumn::make('items_sum_quantity_issued')
                    ->label('Issued')
                    ->numeric()
                    ->default(0)
                    ->alignEnd(),
                TextColumn::make('status')
                    ->label('Status')
                    ->badge(),
                TextColumn::make('requester.name')
                    ->label('Requested By')
                    ->toggleable(isToggledHiddenByDefault: true),
            ])
            ->filters([
                SelectFilter::make('status')
                    ->label('Status')
                    ->options(StockRequestStatus::class),
                SelectFilter::make('ward_id')
                    ->label('Ward')
                    ->relationship('ward', 'name')
                    ->searchable()
                    ->hidden($isWard),
                Filter::make('request_date')
                    ->form([
                        DatePicker::make('from')->label('From'),
                        DatePicker::make('until')->label('To'),
                    ])
                    ->query(function (Builder $query, array $data): Builder {
                        return $query
                            ->when($data['from'], fn (Builder $q, $date) => $q->whereDate('request_date', '>=', $date))
                            ->when($data['until'], fn (Builder $q, $date) => $q->whereDate('request_date', '<=', $date));
                    }),
            ])
            ->recordActions([
                ViewAction::make(),
                self::makePrintAction(),
                Action::make('cancel')
                    ->label('Cancel')
                    ->icon(Heroicon::OutlinedXCircle)
                    ->color('gray')
                    ->requiresConfirmation()
                    ->visible(fn (StockRequest $record): bool => auth()->user()?->can('cancel', $record) ?? false)
                    ->action(function (StockRequest $record): void {
                        try {
                            app(StockRequestService::class)->cancelRequest($record->id, auth()->user());
                            Notification::make()->success()->title('Request cancelled')->send();
                        } catch (\Throwable $e) {
                            Notification::make()->danger()->title('Could not cancel')->body($e->getMessage())->send();
                        }
                    }),
            ]);
    }

    /**
     * Build a print action that triggers the browser print modal directly via hidden iframe.
     */
    public static function makePrintAction(string $name = 'print', string $label = 'Print'): Action
    {
        return Action::make($name)
            ->label($label)
            ->icon(Heroicon::OutlinedPrinter)
            ->color('gray')
            ->alpineClickHandler(fn (StockRequest $record): string => 'window.printStockRequestForm('.Js::from(route('stock-requests.print', $record)).')');
    }

    public static function getRelations(): array
    {
        return [
            ItemsRelationManager::class,
        ];
    }

    public static function getPages(): array
    {
        return [
            'index' => ListStockRequests::route('/'),
            'create' => CreateStockRequest::route('/create'),
            'view' => ViewStockRequest::route('/{record}'),
        ];
    }
}
