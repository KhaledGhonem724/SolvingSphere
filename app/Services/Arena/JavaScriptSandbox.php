<?php

namespace App\Services\Arena;

class JavaScriptSandbox extends Sandbox
{
    protected const RUNNER = 'run-javascript.mjs';

    /** Room for programs that call themselves a few thousand times. */
    protected const OPTIONS = ['--stack-size=6000'];
}
