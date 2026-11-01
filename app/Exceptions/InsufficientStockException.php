<?php

namespace App\Exceptions;

use App\Models\Item;
use App\Models\ItemStock;

class InsufficientStockException extends \RuntimeException
{
    public function __construct(public readonly Item $item, public readonly string $location, public readonly int $available)
    {
        parent::__construct("Stok {$item->name} di " . ItemStock::label($location) . " tidak cukup (tersedia {$available}).");
    }
}
