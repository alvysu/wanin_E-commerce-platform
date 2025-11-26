<?php

namespace App\Exceptions;

use Exception;

class CheckMacVerificationException extends Exception
{
    public array $checkMacDetails;
    public string $correctCheckMacValue;

    public function __construct(string $message, array $checkMacDetails, string $correctCheckMacValue)
    {
        parent::__construct($message);
        $this->checkMacDetails = $checkMacDetails;
        $this->correctCheckMacValue = $correctCheckMacValue;
    }
}

