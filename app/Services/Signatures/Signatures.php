<?php

namespace App\Services\Signatures;

use App\Models\DocumentSignature;
use App\Models\User;
use App\Models\UserSignature;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\RateLimiter;
use Illuminate\Support\Facades\Schema;

/**
 * Electronic signatures (finance request of 2026-12-18).
 *
 * - Each person sets up their own signature once: drawn or uploaded, kept encrypted with the application key, and
 *   locked by a PIN of 4 to 6 digits that only they know (its hash is kept, never the PIN).
 * - A paper is signed in one of its boxes (prepared, approved...) only with that PIN, and only once per box. Five wrong
 *   PINs lock signing for ten minutes.
 * - Each signature gets a short code printed beside it and a digest keyed with the application key over who signed
 *   what, where and when; `verify` tells whether a code is real and its row untouched.
 */
class Signatures
{
    public const MAX_IMAGE_BYTES = 300 * 1024;

    private const TRIES = 5;

    private const LOCK_SECONDS = 600;

    /** The letters of a code: no 0/O or 1/I to mistake on paper. */
    private const CODE_LETTERS = 'ABCDEFGHJKLMNPQRSTUVWXYZ23456789';

    public function available(): bool
    {
        return Schema::hasTable('web_user_signatures') && Schema::hasTable('web_signatures');
    }

    public function hasSignature(User $user): bool
    {
        return $this->available() && UserSignature::query()->whereKey((int) $user->getAuthIdentifier())->exists();
    }

    /**
     * Sets up or replaces a person's signature. Replacing it needs the PIN in use.
     *
     * @throws SignatureException
     */
    public function setUp(User $user, string $image, string $pin, string $confirm, string $currentPin = ''): void
    {
        $existing = UserSignature::query()->find((int) $user->getAuthIdentifier());
        $problems = [];

        if ($existing !== null && ! $this->pinMatches($user, $existing, $currentPin)) {
            $problems[] = __('signatures.problem.current_pin');
        }
        if (! $this->isPng($image)) {
            $problems[] = __('signatures.problem.image');
        }
        if (preg_match('/^\d{4,6}$/', $pin) !== 1) {
            $problems[] = __('signatures.problem.pin');
        } elseif ($pin !== $confirm) {
            $problems[] = __('signatures.problem.confirm');
        }

        if ($problems !== []) {
            throw new SignatureException($problems);
        }

        UserSignature::query()->updateOrCreate(
            ['user_id' => (int) $user->getAuthIdentifier()],
            ['image' => $image, 'pin_hash' => Hash::make($pin)],
        );
    }

    /**
     * Signs a paper in one of its boxes with the person's PIN; a box already signed keeps its first signature.
     *
     * @throws SignatureException
     */
    public function sign(User $user, string $type, string $id, string $role, string $pin): DocumentSignature
    {
        $this->assertPin($user, $pin);

        $existing = DocumentSignature::query()->where(['document_type' => $type, 'document_id' => $id, 'role' => $role])->first();
        if ($existing !== null) {
            return $existing;
        }

        $at = Carbon::now()->startOfSecond();
        $userId = (int) $user->getAuthIdentifier();

        return DocumentSignature::query()->create([
            'user_id' => $userId, 'document_type' => $type, 'document_id' => $id, 'role' => $role,
            'code' => $this->newCode(), 'signed_at' => $at,
            'digest' => $this->digest($userId, $type, $id, $role, $at),
        ]);
    }

    /**
     * Checks the person's PIN before an action that signs, so a wrong PIN stops the action before anything is done.
     *
     * @throws SignatureException
     */
    public function assertPin(User $user, string $pin): void
    {
        $signature = $this->available() ? UserSignature::query()->find((int) $user->getAuthIdentifier()) : null;

        if ($signature === null) {
            throw new SignatureException([__('signatures.problem.none')]);
        }

        if (! $this->pinMatches($user, $signature, $pin)) {
            throw new SignatureException([RateLimiter::tooManyAttempts($this->limiterKey($user), self::TRIES)
                ? __('signatures.problem.locked', ['minutes' => (int) ceil(RateLimiter::availableIn($this->limiterKey($user)) / 60)])
                : __('signatures.problem.wrong_pin')]);
        }
    }

    /**
     * The signatures of a paper by box, ready to print: the name, the image, when and the code.
     *
     * @return array<string, array{name: string, image: string|null, signed_at: Carbon, code: string}>
     */
    public function forDocument(string $type, string $id): array
    {
        if (! $this->available()) {
            return [];
        }

        $rows = DocumentSignature::query()->where('document_type', $type)->where('document_id', $id)->get();
        $images = UserSignature::query()->whereIn('user_id', $rows->pluck('user_id'))->get()->keyBy('user_id');
        $names = User::query()->whereIn('ID', $rows->pluck('user_id'))->get()->keyBy(fn (User $user): int => (int) $user->getAuthIdentifier());

        $signed = [];
        foreach ($rows as $row) {
            $signed[$row->role] = [
                'name' => (string) ($names->get($row->user_id)?->name ?? '#'.$row->user_id),
                'image' => $images->get($row->user_id)?->image,
                'signed_at' => $row->signed_at,
                'code' => $row->code,
            ];
        }

        return $signed;
    }

    /**
     * What a printed code stands for, and whether its row is untouched; null for a code that was never given.
     *
     * @return array{signature: DocumentSignature, name: string, valid: bool}|null
     */
    public function verify(string $code): ?array
    {
        $row = $this->available() ? DocumentSignature::query()->where('code', strtoupper(trim($code)))->first() : null;

        if ($row === null) {
            return null;
        }

        return [
            'signature' => $row,
            'name' => (string) (User::query()->find($row->user_id)?->name ?? '#'.$row->user_id),
            'valid' => hash_equals($this->digest($row->user_id, $row->document_type, $row->document_id, $row->role, $row->signed_at), $row->digest),
        ];
    }

    private function pinMatches(User $user, UserSignature $signature, string $pin): bool
    {
        $key = $this->limiterKey($user);

        if (RateLimiter::tooManyAttempts($key, self::TRIES)) {
            return false;
        }

        if ($pin !== '' && Hash::check($pin, $signature->pin_hash)) {
            RateLimiter::clear($key);

            return true;
        }

        RateLimiter::hit($key, self::LOCK_SECONDS);

        return false;
    }

    private function limiterKey(User $user): string
    {
        return 'signature-pin:'.(int) $user->getAuthIdentifier();
    }

    /** A PNG given as a data URL, small enough to print, its bytes starting as a PNG does. */
    private function isPng(string $image): bool
    {
        if (preg_match('#^data:image/png;base64,([A-Za-z0-9+/=]+)$#', $image, $match) !== 1) {
            return false;
        }

        $bytes = base64_decode($match[1], true);

        return $bytes !== false && strlen($bytes) <= self::MAX_IMAGE_BYTES && str_starts_with($bytes, "\x89PNG\r\n\x1a\n");
    }

    private function newCode(): string
    {
        do {
            $code = '';
            for ($i = 0; $i < 10; $i++) {
                $code .= self::CODE_LETTERS[random_int(0, strlen(self::CODE_LETTERS) - 1)];
            }
        } while (DocumentSignature::query()->where('code', $code)->exists());

        return $code;
    }

    private function digest(int $userId, string $type, string $id, string $role, Carbon $at): string
    {
        return hash_hmac('sha256', implode('|', [$userId, $type, $id, $role, $at->format('Y-m-d H:i:s')]), (string) config('app.key'));
    }
}
