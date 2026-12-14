<?php

namespace App\Filament\Resources\OrderResource\Pages;

use App\Domain\Ordering\OrderStatus;
use App\Filament\Resources\OrderResource;
use Filament\Resources\Pages\ListRecords;
use Filament\Schemas\Components\Tabs\Tab;
use Illuminate\Database\Eloquent\Builder;

class ListOrders extends ListRecords
{
    protected static string $resource = OrderResource::class;

    public function getTabs(): array
    {
        $tabs = ['all' => Tab::make('All')];
        foreach ([OrderStatus::PendingApproval, OrderStatus::Confirmed, OrderStatus::Picking, OrderStatus::Shipped] as $s) {
            $tabs[$s->value] = Tab::make($s->label())->modifyQueryUsing(fn (Builder $query) => $query->where('status', $s->value));
        }

        return $tabs;
    }
}
