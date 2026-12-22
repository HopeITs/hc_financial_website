<?php

namespace App\Livewire\Concerns;

use App\Models\User;
use App\Services\Signatures\SignatureException;
use App\Services\Signatures\Signatures;

/**
 * Signing a paper with one's PIN on the screens that approve it (finance request of 2026-12-22). A person who has set up
 * a signature approves only with their PIN, and the approval signs the paper; a person without one approves as before.
 */
trait SignsPapers
{
    /** The signing PIN typed to approve or sign; cleared after each use, never kept. */
    public string $signPin = '';

    /**
     * Checks the PIN before an approval, so a wrong one stops it before anything is done.
     *
     * @return list<string> why the approval may not go on; empty when it may
     */
    protected function pinProblems(): array
    {
        $signatures = app(Signatures::class);

        if (! $signatures->hasSignature($this->signer())) {
            return [];
        }

        try {
            $signatures->assertPin($this->signer(), $this->signPin);
        } catch (SignatureException $refused) {
            return $refused->problems;
        } finally {
            $this->reset('signPin');
        }

        return [];
    }

    /** Signs the person's boxes of a paper they have just approved; `pinProblems` was empty in the same action. */
    protected function signApproved(string $type, string $id): void
    {
        $signatures = app(Signatures::class);

        if ($signatures->hasSignature($this->signer())) {
            $signatures->signOwn($this->signer(), $type, $id);
        }
    }

    /** @return list<string> why the person's boxes of the paper could not be signed; empty when they were */
    protected function signWithPin(string $type, string $id): array
    {
        try {
            app(Signatures::class)->sign($this->signer(), $type, $id, $this->signPin);
        } catch (SignatureException $refused) {
            return $refused->problems;
        } finally {
            $this->reset('signPin');
        }

        return [];
    }

    /** @return array{hasSignature: bool, signed: array<string, array<string, mixed>>, maySign: bool} for the open paper */
    protected function signingState(string $type, ?string $id): array
    {
        $signatures = app(Signatures::class);
        $has = $signatures->hasSignature($this->signer());

        return [
            'hasSignature' => $has,
            'signed' => $id !== null ? $signatures->forDocument($type, $id) : [],
            'maySign' => $has && $id !== null && $signatures->unsignedBoxes($this->signer(), $type, $id) !== [],
        ];
    }

    private function signer(): User
    {
        $user = auth()->user();
        abort_unless($user instanceof User, 403);

        return $user;
    }
}
