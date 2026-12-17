<?php

namespace App\Exceptions;

use RuntimeException;

/**
 * A bug reward that cannot be paid; the message is safe to show to an admin.
 */
class BugPaymentException extends RuntimeException {}
