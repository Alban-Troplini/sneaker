<?php

namespace App\Exceptions;

use RuntimeException;

/**
 * Backup, ripristino o installazione non possono andare avanti. Il messaggio è
 * scritto per chi legge, non per un programmatore.
 */
class ServerProblem extends RuntimeException {}
