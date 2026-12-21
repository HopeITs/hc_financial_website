<?php

namespace App\Livewire;

use App\Models\User;
use App\Models\UserSignature;
use App\Services\Signatures\SignatureException;
use App\Services\Signatures\Signatures;
use Illuminate\Contracts\View\View;
use Livewire\Attributes\Layout;
use Livewire\Component;

/**
 * "My signature" (finance request of 2026-12-18): each person draws or uploads their own signature and locks it with a
 * PIN. It is kept encrypted, shown only to them here, and put on a paper only when they sign it with that PIN.
 */
#[Layout('components.layouts.app')]
class MySignature extends Component
{
    /** The drawn or uploaded signature, as a PNG data URL made in the browser. */
    public string $image = '';

    public string $pin = '';

    public string $confirm = '';

    public string $currentPin = '';

    public ?string $notice = null;

    /** @var list<string> */
    public array $failures = [];

    public function save(Signatures $signatures): void
    {
        $this->notice = null;
        $this->failures = [];

        try {
            $signatures->setUp($this->user(), $this->image, $this->pin, $this->confirm, $this->currentPin);
        } catch (SignatureException $e) {
            $this->failures = $e->problems;

            return;
        }

        $this->reset('image', 'pin', 'confirm', 'currentPin');
        $this->notice = __('signatures.saved');
    }

    public function render(): View
    {
        $signatures = app(Signatures::class);
        $saved = $signatures->available() ? UserSignature::query()->find((int) $this->user()->getAuthIdentifier()) : null;

        return view('livewire.my-signature', [
            'available' => $signatures->available(),
            'saved' => $saved?->image,
            'updatedAt' => $saved?->updated_at,
        ]);
    }

    private function user(): User
    {
        $user = auth()->user();
        abort_unless($user instanceof User, 403);

        return $user;
    }
}
