<?php

namespace App\Exceptions;

class DocumentConflictException extends \DomainException
{
    public const DEFAULT_MESSAGE = 'Phiếu đã được người khác thay đổi. Vui lòng tải bản mới trước khi thao tác tiếp.';

    public function __construct(string $message = self::DEFAULT_MESSAGE, int $code = 409, ?\Throwable $previous = null)
    {
        parent::__construct($message, $code, $previous);
    }
}
