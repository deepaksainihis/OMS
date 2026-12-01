<?php

namespace App\Filament\Business\Resources\InventoryTransactions\Pages;

use App\Filament\Business\Resources\InventoryTransactions\InventoryTransactionResource;
use Filament\Resources\Pages\ListRecords;

class ListInventoryTransactions extends ListRecords
{
    protected static string $resource = InventoryTransactionResource::class;
}
