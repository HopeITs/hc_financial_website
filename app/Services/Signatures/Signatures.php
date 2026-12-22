<?php

namespace App\Services\Signatures;

use App\Models\DocumentSignature;
use App\Models\User;
use App\Models\UserSignature;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\RateLimiter;
use Illuminate\Support\Facades\Schema;

/**
 * Electronic signatures (finance request of 2026-12-18).
 *
 * - Each person sets up their own signature once: drawn or uploaded, kept encrypted with the application key, and
 *   locked by a PIN of 4 to 6 digits that only they know (its hash is kept, never the PIN).
 * - A paper is signed only with that PIN, and only in the boxes that are the person's own (SignedPapers): the one who
 *   prepared it, and those who approved it. Five wrong PINs lock signing for ten minutes.
 * - A signature stands only on the paper as it was signed (2026-12-22): when the paper changes, or is sent back and
 *   approved again, its box is signed anew. The signature's image is kept as it was that day.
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

    public function __construct(private readonly SignedPapers $papers) {}

    /** Whether IT has run both of the signatures' migrations. */
    public function available(): bool
    {
        return Schema::hasTable('web_user_signatures') && Schema::hasColumn('web_signatures', 'content');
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
     * Signs the person's own boxes of a paper with their PIN.
     *
     * @return list<DocumentSignature>
     *
     * @throws SignatureException
     */
    public function sign(User $user, string $type, string $id, string $pin): array
    {
        $this->assertPin($user, $pin);
        $signed = $this->signOwn($user, $type, $id);

        if ($signed === []) {
            throw new SignatureException([__('signatures.problem.nothing')]);
        }

        return $signed;
    }

    /**
     * Signs every box of the paper that belongs to the person and does not carry their signature as the paper stands.
     * The caller has checked the PIN (`assertPin`) in the same action.
     *
     * @return list<DocumentSignature>
     */
    public function signOwn(User $user, string $type, string $id): array
    {
        $paper = $this->papers->find($type, $id);
        $own = $paper !== null ? UserSignature::query()->find((int) $user->getAuthIdentifier()) : null;

        if ($paper === null || $own === null) {
            return [];
        }

        $signed = [];
        foreach ($this->unsignedBoxes($user, $type, $id) as $role) {
            $row = new DocumentSignature([
                'user_id' => (int) $user->getAuthIdentifier(), 'document_type' => $type, 'document_id' => $id, 'role' => $role,
                'code' => $this->newCode(), 'signed_at' => Carbon::now()->startOfSecond(),
                'content' => $this->papers->fingerprint($paper, $role), 'image' => $own->image,
            ]);
            $row->digest = $this->digest($row);
            $row->save();
            $signed[] = $row;
        }

        return $signed;
    }

    /** @return list<string> the person's own boxes of the paper that are not signed as it stands */
    public function unsignedBoxes(User $user, string $type, string $id): array
    {
        $paper = $this->available() ? $this->papers->find($type, $id) : null;
        if ($paper === null) {
            return [];
        }

        $mine = array_filter($this->papers->boxes($paper), fn (array $box): bool => $box['user'] === (int) $user->getAuthIdentifier());

        return array_values(array_diff(array_map('strval', array_keys($mine)), array_keys($this->standing($paper, $type, $id))));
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
     * The signatures that stand on a paper by box, ready to print: the name, the image, when and the code. One given
     * before the paper changed, or whose row was altered, is not among them.
     *
     * @return array<string, array{name: string, image: string|null, signed_at: Carbon, code: string}>
     */
    public function forDocument(string $type, string $id): array
    {
        $paper = $this->available() ? $this->papers->find($type, $id) : null;
        $rows = $paper !== null ? $this->standing($paper, $type, $id) : [];
        if ($rows === []) {
            return [];
        }

        $people = array_map(fn (DocumentSignature $row): int => $row->user_id, array_values($rows));
        $images = UserSignature::query()->whereIn('user_id', $people)->get()->keyBy('user_id');
        $names = User::query()->whereIn('ID', $people)->get()->keyBy(fn (User $user): int => (int) $user->getAuthIdentifier());

        return array_map(fn (DocumentSignature $row): array => [
            'name' => (string) ($names->get($row->user_id)?->name ?? '#'.$row->user_id),
            'image' => $row->image ?? $images->get($row->user_id)?->image,
            'signed_at' => $row->signed_at,
            'code' => $row->code,
        ], $rows);
    }

    /**
     * What a printed code stands for; null for a code that was never given. Its state:
     * `tampered` (the signature's own row was altered), `changed` (the paper is no longer what was signed, was sent back
     * or cancelled), `unbound` (made before signatures were bound to their papers' content) or `valid`.
     *
     * @return array{signature: DocumentSignature, name: string, state: string}|null
     */
    public function verify(string $code): ?array
    {
        $row = $this->available() ? DocumentSignature::query()->where('code', strtoupper(trim($code)))->first() : null;

        if ($row === null) {
            return null;
        }

        $paper = $this->papers->find($row->document_type, $row->document_id);

        return [
            'signature' => $row,
            'name' => (string) (User::query()->find($row->user_id)?->name ?? '#'.$row->user_id),
            'state' => match (true) {
                ! $this->untouched($row) => 'tampered',
                $paper === null || ! $this->stands($row, $paper) => 'changed',
                $row->content === null => 'unbound',
                default => 'valid',
            },
        ];
    }

    /** @return array<string, DocumentSignature> the latest signature that stands in each box */
    private function standing(Model $paper, string $type, string $id): array
    {
        $rows = [];
        foreach (DocumentSignature::query()->where('document_type', $type)->where('document_id', $id)->orderBy('id')->get() as $row) {
            if ($this->untouched($row) && $this->stands($row, $paper)) {
                $rows[$row->role] = $row;
            }
        }

        return $rows;
    }

    /** Whether the paper still says what was signed, in a box that is still this person's. */
    private function stands(DocumentSignature $row, Model $paper): bool
    {
        if (($this->papers->boxes($paper)[$row->role]['user'] ?? null) !== $row->user_id) {
            return false;
        }

        return $row->content === null || hash_equals($row->content, (string) $this->papers->fingerprint($paper, $row->role));
    }

    private function untouched(DocumentSignature $row): bool
    {
        return hash_equals($this->digest($row), $row->digest);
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

    /** Signatures made before 2026-12-22 have no content, and keep the digest they were given. */
    private function digest(DocumentSignature $row): string
    {
        $parts = [$row->user_id, $row->document_type, $row->document_id, $row->role, $row->signed_at->format('Y-m-d H:i:s')];

        if ($row->content !== null) {
            array_push($parts, $row->code, $row->content, hash('sha256', (string) $row->image));
        }

        return hash_hmac('sha256', implode('|', $parts), (string) config('app.key'));
    }
}
