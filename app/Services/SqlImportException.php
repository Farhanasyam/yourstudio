<?php

namespace App\Services;

use RuntimeException;

/** An SQL import that was refused or failed; nothing was changed. */
class SqlImportException extends RuntimeException
{
    public function __construct(string $message, public readonly ?int $statementNumber = null, public readonly ?string $statement = null)
    {
        parent::__construct($message);
    }
}
