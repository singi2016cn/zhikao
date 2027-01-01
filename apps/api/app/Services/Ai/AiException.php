<?php

namespace App\Services\Ai;

class AiException extends \Exception
{
    public function __construct(public string $errorCode, string $message, public int $status = 0)
    {
        parent::__construct($message);
    }
}
