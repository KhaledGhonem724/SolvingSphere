<?php

namespace App\Services\Sources;

use RuntimeException;

/** The other site has no user with this name. */
class UnknownAccount extends RuntimeException {}
