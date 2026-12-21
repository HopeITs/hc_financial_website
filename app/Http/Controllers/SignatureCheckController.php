<?php

namespace App\Http\Controllers;

use App\Services\Signatures\Signatures;
use Illuminate\Contracts\View\View;

/**
 * Checks the code printed beside a signature (finance request of 2026-12-18): who signed which paper, in which box and
 * when, and whether the record is untouched. For anyone signed in (the route's `screen:home` middleware).
 */
class SignatureCheckController extends Controller
{
    public function __invoke(string $code, Signatures $signatures): View
    {
        return view('signatures.check', ['code' => strtoupper(trim($code)), 'found' => $signatures->verify($code)]);
    }
}
