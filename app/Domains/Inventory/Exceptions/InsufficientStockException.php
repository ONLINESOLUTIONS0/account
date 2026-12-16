<?php

declare(strict_types=1);

namespace App\Domains\Inventory\Exceptions;

use App\Domains\Accounting\Exceptions\AccountingException;

class InsufficientStockException extends AccountingException {}
