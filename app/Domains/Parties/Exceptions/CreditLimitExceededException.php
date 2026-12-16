<?php

declare(strict_types=1);

namespace App\Domains\Parties\Exceptions;

use App\Domains\Accounting\Exceptions\AccountingException;

class CreditLimitExceededException extends AccountingException {}
