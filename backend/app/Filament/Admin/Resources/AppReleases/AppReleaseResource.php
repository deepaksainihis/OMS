<?php

namespace App\Filament\Admin\Resources\AppReleases;

use App\Enums\RecordStatus;
use App\Filament\Admin\Resources\AppReleases\Pages\ManageAppReleases;
use App\Models\AppRelease;
use BackedEnum;
use Filament\Actions\EditAction;
use Filament\Forms\Components\FileUpload;
use Filament\Forms\Components\Select;
use Filament\Forms\Components\Textarea;
use Filament\Forms\Components\TextInput;
use Filament\Forms\Components\Toggle;
use Filament\Resources\Resource;
use Filament\Schemas\Schema;
use Filament\Support\Icons\Heroicon;
use Filament\Tables\Columns\IconColumn;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Table;
use Illuminate\Support\Number;
use UnitEnum;

/**
 * The single common Android APK, versioned. The latest active release is
 * offered for download in every Business Portal (Stage 1C) and to the app's
 * update check (API).
 */
class AppReleaseResource extends Resource
{
    protected static ?string $model = AppRelease::class;

    protected static string|BackedEnum|null $navigationIcon = Heroicon::OutlinedDevicePhoneMobile;

    protected static string|UnitEnum|null $navigationGroup = 'Platform';

    protected static ?int $navigationSort = 2;

    protected static ?string $navigationLabel = 'App releases';

    protected static ?string $modelLabel = 'app release';

    public static function form(Schema $schema): Schema
    {
        return $schema->columns(2)->components([
            TextInput::make('version_name')->label('Version name')->placeholder('1.0.0')->required()->maxLength(30)
                ->regex('/^\d+\.\d+\.\d+$/')->validationMessages(['regex' => 'Use the format 1.2.3']),
            TextInput::make('version_code')->label('Version code')->helperText('Android versionCode — must increase with every release.')
                ->numeric()->integer()->minValue(1)->required()->unique(ignoreRecord: true),
            FileUpload::make('file_path')->label('APK file')
                ->disk('local')->directory('apk')->visibility('private')
                ->acceptedFileTypes(['application/vnd.android.package-archive', 'application/octet-stream', 'application/zip'])
                ->maxSize(102400)
                ->preserveFilenames()
                ->required(fn (string $operation) => $operation === 'create')
                ->columnSpanFull(),
            Textarea::make('release_notes')->maxLength(2000)->columnSpanFull(),
            Toggle::make('is_mandatory')->label('Mandatory update')->helperText('The app will require users to update before continuing.'),
            Select::make('status')->options(RecordStatus::class)->default(RecordStatus::Active->value)->required(),
        ]);
    }

    public static function table(Table $table): Table
    {
        return $table
            ->defaultSort('version_code', 'desc')
            ->columns([
                TextColumn::make('version_name')->label('Version')->weight('medium')
                    ->description(fn (AppRelease $record) => 'code '.$record->version_code),
                TextColumn::make('file_size')->label('Size')->formatStateUsing(fn (?int $state) => $state ? Number::fileSize($state, 1) : '—'),
                IconColumn::make('is_mandatory')->label('Mandatory')->boolean(),
                TextColumn::make('status')->badge(),
                TextColumn::make('released_at')->dateTime()->placeholder('—'),
                TextColumn::make('release_notes')->limit(60)->placeholder('—')->wrap(),
            ])
            ->recordActions([EditAction::make()]);
    }

    public static function getPages(): array
    {
        return ['index' => ManageAppReleases::route('/')];
    }
}
