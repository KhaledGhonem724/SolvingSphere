<?php

namespace App\Services\Arena;

use RuntimeException;

/** The program that decides about answers stopped with an error, or said nothing. */
class CheckerFailed extends RuntimeException
{
    /** @param  int  $answer  The place of the answer it was asked about */
    public function __construct(public int $answer, string $message)
    {
        parent::__construct($message);
    }
}
