<?php
declare(strict_types=1);

namespace CourseStream\AustralianRto;

final class ApiError extends \RuntimeException
{
    public function __construct(public int $status, public string $errorCode)
    {
        parent::__construct($errorCode);
    }
}
