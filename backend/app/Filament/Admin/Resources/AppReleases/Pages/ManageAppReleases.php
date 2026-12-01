<?php

namespace App\Filament\Admin\Resources\AppReleases\Pages;

use App\Filament\Admin\Resources\AppReleases\AppReleaseResource;
use Filament\Actions\CreateAction;
use Filament\Resources\Pages\ManageRecords;
use Illuminate\Support\Facades\Storage;

class ManageAppReleases extends ManageRecords
{
    protected static string $resource = AppReleaseResource::class;

    protected function getHeaderActions(): array
    {
        return [
            CreateAction::make()->label('Upload release')
                ->mutateDataUsing(function (array $data): array {
                    $data['file_size'] = Storage::disk('local')->exists($data['file_path']) ? Storage::disk('local')->size($data['file_path']) : null;
                    $data['released_at'] = now();

                    return $data;
                }),
        ];
    }
}
