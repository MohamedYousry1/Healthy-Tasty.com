<?php

namespace App\Shared\Http;

use RuntimeException;

final class BusinessException extends RuntimeException
{
    /**
     * @param  array{ar: string, en: string}  $message
     */
    public function __construct(
        public readonly string $errorCode,
        public readonly array $messages,
        public readonly int $status = 422,
        public readonly ?string $field = null,
    ) {
        parent::__construct($messages['en']);
    }
}
