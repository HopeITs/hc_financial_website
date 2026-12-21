<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

/**
 * A person's electronic signature: the image, encrypted with the application key, and the hash of the PIN that unlocks
 * it (finance request of 2026-12-18). The image is only ever read to print a paper the person signed with their PIN.
 *
 * @property int $user_id
 * @property string $image a PNG data URL, decrypted on reading
 * @property string $pin_hash
 */
class UserSignature extends Model
{
    protected $table = 'web_user_signatures';

    protected $primaryKey = 'user_id';

    public $incrementing = false;

    protected $fillable = ['user_id', 'image', 'pin_hash'];

    protected $hidden = ['image', 'pin_hash'];

    protected function casts(): array
    {
        return [
            'image' => 'encrypted',
        ];
    }
}
