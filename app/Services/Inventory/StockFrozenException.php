<?php

namespace App\Services\Inventory;

class StockFrozenException extends \DomainException
{
    public function __construct(
        string $message,
        public readonly string $checkCode,
    ) {
        parent::__construct($message);
    }
}
