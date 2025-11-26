<?php

namespace App\Exceptions;

use Exception;

class PaymentAmountMismatchException extends Exception
{
    public int $expectedAmount;
    public int $receivedAmount;
    public float $paymentAmount;

    public function __construct(string $message, int $expectedAmount, int $receivedAmount, float $paymentAmount)
    {
        parent::__construct($message);
        $this->expectedAmount = $expectedAmount;
        $this->receivedAmount = $receivedAmount;
        $this->paymentAmount = $paymentAmount;
    }
}

