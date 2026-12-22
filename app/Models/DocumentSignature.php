<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Carbon;

/**
 * One signature put on a paper (finance request of 2026-12-18): who signed which paper, in which box, when, with the
 * code printed beside it and the keyed digest that proves the row was not changed.
 *
 * @property int $id
 * @property int $user_id
 * @property string $document_type
 * @property string $document_id
 * @property string $role
 * @property string $code
 * @property string $digest
 * @property Carbon $signed_at
 * @property string|null $content the fingerprint of the paper as it was signed (SignedPapers)
 * @property string|null $image the signature as it looked that day, decrypted on reading
 */
class DocumentSignature extends Model
{
    protected $table = 'web_signatures';

    protected $fillable = ['user_id', 'document_type', 'document_id', 'role', 'code', 'digest', 'signed_at', 'content', 'image'];

    protected $hidden = ['image'];

    protected function casts(): array
    {
        return [
            'user_id' => 'integer',
            'signed_at' => 'datetime',
            'image' => 'encrypted',
        ];
    }
}
