<?php

namespace App\Services\Projects;

use RuntimeException;

/** A project money has passed through cannot be deleted: what points at it, by kind => how many. */
class ProjectRemovalException extends RuntimeException
{
    /** @param  array<string, int>  $history */
    public function __construct(public readonly array $history)
    {
        parent::__construct('The project has entries and cannot be deleted.');
    }
}
