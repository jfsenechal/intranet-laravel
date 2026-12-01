<?php

declare(strict_types=1);

namespace AcMarche\Hrm\Exceptions;

use RuntimeException;

/**
 * Any failure to obtain usable data from the Guichet citoyen API: unreachable host,
 * HTTP error (a missing role answers 403 "Rôles insuffisants"), or an error payload.
 */
final class GuichetCitoyenException extends RuntimeException {}
