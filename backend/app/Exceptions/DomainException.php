<?php

namespace App\Exceptions;

use RuntimeException;

/**
 * Business-rule violation with a stable machine-readable error code
 * (rendered by the API as { success:false, error_code, message }).
 */
class DomainException extends RuntimeException
{
    public function __construct(
        string $message,
        public readonly string $errorCode = 'BUSINESS_RULE_VIOLATION',
        public readonly int $status = 422,
    ) {
        parent::__construct($message);
    }

    public static function insufficientStock(string $productName, string $available): self
    {
        return new self("Insufficient stock for {$productName}. Available: {$available}.", 'INSUFFICIENT_STOCK');
    }

    public static function invalidQuantity(string $message): self
    {
        return new self($message, 'INVALID_QUANTITY');
    }

    public static function notAllowed(string $message, string $code = 'ACTION_NOT_ALLOWED'): self
    {
        return new self($message, $code, 403);
    }
}
