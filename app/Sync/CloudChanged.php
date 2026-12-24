<?php

namespace App\Sync;

use RuntimeException;

/** Das Objekt in der Cloud hat sich seit dem letzten Abgleich geändert. */
final class CloudChanged extends RuntimeException {}
