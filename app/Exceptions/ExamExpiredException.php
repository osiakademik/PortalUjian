<?php

namespace App\Exceptions;

use RuntimeException;

class ExamExpiredException extends RuntimeException
{
    public function __construct(string $message = 'Waktu ujian telah habis.')
    {
        parent::__construct($message);
    }
}
