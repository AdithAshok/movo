<?php

namespace App\Domain\Telemetry\Providers;

use RuntimeException;

/** The vendor's rate limit: nothing is wrong with the tracker, ask again on the next round. */
class TooSoon extends RuntimeException {}
