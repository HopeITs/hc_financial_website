<?php

namespace App\Services\Files;

use RuntimeException;

/** Why the chosen files cannot be put in one ZIP, in the person's language. */
class FileArchiveException extends RuntimeException {}
