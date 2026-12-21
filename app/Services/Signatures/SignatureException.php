<?php

namespace App\Services\Signatures;

use RuntimeException;

/** Why a signature could not be set up or put on a paper, in the person's language. */
class SignatureException extends RuntimeException
{
    /** @param  list<string>  $problems */
    public function __construct(public readonly array $problems)
    {
        parent::__construct(implode(' ', $problems));
    }
}
