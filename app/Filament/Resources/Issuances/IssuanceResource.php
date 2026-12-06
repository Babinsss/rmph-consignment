<?php

namespace App\Filament\Resources\Issuances;

use App\Enums\RecipientType;
use App\Filament\Resources\Issuances\Pages\CreateIssuance;
use App\Filament\Resources\Issuances\Pages\ListIssuances;
use App\Filament\Resources\Issuances\Pages\ViewIssuance;
use App\Filament\Resources\Issuances\RelationManagers\ItemsRelationManager;
use App\Models\Issuance;
use App\Models\Item;
use App\Models\StockBatch;
use App\Models\Ward;
use BackedEnum;
use Filament\Actions\ViewAction;
use Filament\Forms\Components\DatePicker;
use Filament\Forms\Components\Radio;
use Filament\Forms\Components\Repeater;
use Filament\Forms\Components\Select;
use Filament\Forms\Components\Textarea;
use Filament\Forms\Components\TextInput;
use Filament\Infolists\Components\TextEntry;
use Filament\Resources\Resource;
use Filament\Schemas\Components\Section;
use Filament\Schemas\Components\Utilities\Get;
use Filament\Schemas\Components\Utilities\Set;
use Filament\Schemas\Schema;
use Filament\Support\Icons\Heroicon;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Filters\SelectFilter;
use Filament\Tables\Table;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\HtmlString;
use UnitEnum;

class IssuanceResource extends Resource
{
    protected static ?string $model = Issuance::class;

    protected static string|BackedEnum|null $navigationIcon = Heroicon::OutlinedArrowUpTray;

    protected static string|UnitEnum|null $navigationGroup = 'Transactions';

    protected static ?string $navigationLabel = 'Issuances';

    protected static ?int $navigationSort = 2;

    protected static ?string $recordTitleAttribute = 'reference_no';

    public static function getEloquentQuery(): Builder
    {
        return parent::getEloquentQuery()->with(['ward', 'issuer'])->withSum('items', 'quantity');
    }

    public static function form(Schema $schema): Schema
    {
        return $schema
            ->components([
                Section::make('Issuance Details')
                    ->columns(3)
                    ->columnSpanFull()
                    ->schema([
                        TextInput::make('reference_no')
                            ->label('RIS #')
                            ->required()
                            ->unique(ignoreRecord: true)
                            ->maxLength(80)
                            ->default(fn (): string => 'ISS-'.now()->format('Ymd-His')),
                        DatePicker::make('issuance_date')
                            ->label('Date')
                            ->default(now())
                            ->required(),
                        Radio::make('recipient_type')
                            ->label('Recipient')
                            ->options(RecipientType::class)
                            ->default(RecipientType::Ward->value)
                            ->inline()
                            ->live()
                            ->required(),
                        Select::make('ward_id')
                            ->label('Ward / Unit')
                            ->options(fn () => Ward::query()->where('is_active', true)->orderBy('name')->pluck('name', 'id'))
                            ->searchable()
                            ->columnSpan(['md' => 2])
                            ->visible(fn (Get $get): bool => self::recipientTypeValue($get) === RecipientType::Ward->value)
                            ->required(fn (Get $get): bool => self::recipientTypeValue($get) === RecipientType::Ward->value),
                        TextInput::make('patient_name')
                            ->label('Patient Name')
                            ->maxLength(255)
                            ->columnSpan(['md' => 2])
                            ->visible(fn (Get $get): bool => self::recipientTypeValue($get) === RecipientType::Patient->value)
                            ->required(fn (Get $get): bool => self::recipientTypeValue($get) === RecipientType::Patient->value),
                        TextInput::make('patient_hospital_no')
                            ->label('Chart #')
                            ->maxLength(60)
                            ->visible(fn (Get $get): bool => self::recipientTypeValue($get) === RecipientType::Patient->value),
                        Textarea::make('notes')
                            ->label('Notes')
                            ->rows(2)
                            ->columnSpanFull(),
                    ]),
                Section::make('Items (FEFO or Specific Batch)')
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
                                        ->filter(fn (Item $i): bool => $i->current_stock > 0)
                                        ->mapWithKeys(fn (Item $i): array => [
                                            $i->id => "{$i->description} ({$i->unit}) [{$i->current_stock}]",
                                        ]))
                                    ->searchable()
                                    ->live()
                                    ->afterStateUpdated(fn (Set $set) => $set('stock_batch_id', null))
                                    ->required()
                                    ->columnSpan(['md' => 3]),
                                Select::make('stock_batch_id')
                                    ->label('Batch')
                                    ->placeholder('Auto FEFO')
                                    ->options(function (Get $get): array {
                                        $itemId = $get('item_id');
                                        if (! $itemId) {
                                            return [];
                                        }

                                        return StockBatch::query()
                                            ->with('supplier')
                                            ->where('item_id', $itemId)
                                            ->available()
                                            ->fefo()
                                            ->get()
                                            ->mapWithKeys(fn (StockBatch $b): array => [$b->id => $b->option_label])
                                            ->toArray();
                                    })
                                    ->searchable()
                                    ->live()
                                    ->columnSpan(['md' => 2]),
                                TextInput::make('quantity')
                                    ->label('Qty')
                                    ->numeric()
                                    ->minValue(1)
                                    ->maxValue(fn (Get $get): ?int => self::maxAvailableForLine($get))
                                    ->helperText(fn (Get $get): ?string => ($max = self::maxAvailableForLine($get)) !== null
                                        ? "Avail: {$max}"
                                        : null)
                                    ->live(onBlur: true)
                                    ->required()
                                    ->columnSpan(['md' => 1]),
                            ]),
                        TextEntry::make('issuance_summary')
                            ->hiddenLabel()
                            ->html()
                            ->state(function (Get $get): HtmlString {
                                $lines = collect($get('lines') ?? []);
                                $units = $lines->sum(fn ($l): int => max(0, (int) ($l['quantity'] ?? 0)));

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
        return $table
            ->defaultSort('issuance_date', 'desc')
            ->columns([
                TextColumn::make('reference_no')
                    ->label('RIS #')
                    ->searchable()
                    ->sortable()
                    ->weight('semibold'),
                TextColumn::make('issuance_date')
                    ->label('Date')
                    ->date('M d, Y')
                    ->sortable(),
                TextColumn::make('recipient_type')
                    ->label('Type')
                    ->badge(),
                TextColumn::make('recipient_display')
                    ->label('Recipient')
                    ->searchable(['patient_name', 'patient_hospital_no']),
                TextColumn::make('items_sum_quantity')
                    ->label('Units')
                    ->numeric()
                    ->default(0)
                    ->alignEnd(),
                TextColumn::make('issuer.name')
                    ->label('Issued By')
                    ->toggleable(),
            ])
            ->filters([
                SelectFilter::make('recipient_type')->label('Type')->options(RecipientType::class),
                SelectFilter::make('ward_id')->label('Ward')->relationship('ward', 'name')->searchable(),
            ])
            ->recordActions([
                ViewAction::make(),
            ]);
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
            'index' => ListIssuances::route('/'),
            'create' => CreateIssuance::route('/create'),
            'view' => ViewIssuance::route('/{record}'),
        ];
    }

    private static function recipientTypeValue(Get $get): ?string
    {
        $type = $get('recipient_type');

        return $type instanceof RecipientType ? $type->value : $type;
    }

    private static function maxAvailableForLine(Get $get): ?int
    {
        $batchId = $get('stock_batch_id');
        if ($batchId) {
            return (int) StockBatch::query()->whereKey($batchId)->value('quantity_remaining');
        }

        $itemId = $get('item_id');
        if ($itemId) {
            return (int) StockBatch::query()->where('item_id', $itemId)->sum('quantity_remaining');
        }

        return null;
    }
}
