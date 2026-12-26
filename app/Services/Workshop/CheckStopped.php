<?php

namespace App\Services\Workshop;

use Exception;

/** Something that the author has to fix before the check can go on. */
class CheckStopped extends Exception
{
    /**
     * @param  string  $message  In English, a text of the page
     * @param  array<string, string|int>  $values  For the names in braces
     * @param  string  $detail  What a program said, or a part of a test
     */
    public function __construct(string $message, public array $values = [], public string $detail = '')
    {
        parent::__construct($message);
    }
}
