<?php

namespace App\Filament\Resources;

use App\Filament\Resources\HeroBannerResource\Pages\ManageHeroBanners;
use App\Modules\CMS\HeroBanner;
use Filament\Actions\EditAction;
use Filament\Facades\Filament;
use Filament\Forms\Components\FileUpload;
use Filament\Forms\Components\Textarea;
use Filament\Forms\Components\TextInput;
use Filament\Forms\Components\Toggle;
use Filament\Resources\Resource;
use Filament\Schemas\Schema;
use Filament\Tables\Columns\IconColumn;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Table;
use Illuminate\Database\Eloquent\Builder;

class HeroBannerResource extends Resource
{
    protected static string|\UnitEnum|null $navigationGroup = 'Website';

    protected static ?string $model = HeroBanner::class;

    protected static ?string $navigationLabel = 'Hero banners';

    public static function getEloquentQuery(): Builder
    {
        return parent::getEloquentQuery()->where('brand_id', Filament::auth()->user()?->brand_id ?? 0);
    }

    public static function form(Schema $schema): Schema
    {
        return $schema->components([
            TextInput::make('title')->label('Heading')->required()->maxLength(90)->columnSpanFull(),
            Textarea::make('description')->rows(2)->maxLength(170)->columnSpanFull(),
            FileUpload::make('image_path')->label('Background image')->image()
                ->acceptedFileTypes(['image/jpeg', 'image/png', 'image/webp'])->maxSize(4096)
                ->disk('local')->visibility('private')
                ->directory(fn () => 'hero-banners/'.Filament::auth()->user()->brand_id)
                ->preventFilePathTampering()
                ->required(fn (?HeroBanner $record) => $record?->preset === null)
                ->helperText(fn (?HeroBanner $record) => $record?->preset
                    ? 'Upload a replacement or clear the upload to use the original image.'
                    : 'Use a landscape JPG, PNG or WebP up to 4 MB.')
                ->columnSpanFull(),
            TextInput::make('position')->label('Display order')->integer()->minValue(0)->maxValue(9999)->default(0)->required(),
            Toggle::make('active')->label('Published')->default(true),
        ])->columns(2);
    }

    public static function table(Table $table): Table
    {
        return $table->columns([
            \Filament\Tables\Columns\TextColumn::make('serial')->label('Sl. no.')->rowIndex(),
            TextColumn::make('title')->label('Heading')->searchable()->wrap(),
            TextColumn::make('position')->label('Display order')->sortable(),
            IconColumn::make('active')->label('Published')->boolean(),
        ])->defaultSort('position')->recordActions([EditAction::make()]);
    }

    public static function getPages(): array
    {
        return ['index' => ManageHeroBanners::route('/')];
    }
}
