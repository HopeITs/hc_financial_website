<?php

namespace App\Http\Controllers;

use App\Models\VoucherAttachment;
use Illuminate\Support\Facades\Storage;
use Symfony\Component\HttpFoundation\StreamedResponse;

/**
 * Opens a file kept with a voucher (an invoice, a receipt, a signed form) in the browser, for a person who may view the
 * vouchers (the route's `screen` middleware). The file stays on the private disk and is only ever served from here.
 */
class VoucherAttachmentController extends Controller
{
    public function __invoke(string $voucher, VoucherAttachment $attachment): StreamedResponse
    {
        abort_unless($attachment->voucher_id === $voucher, 404);
        abort_unless(Storage::disk('local')->exists($attachment->stored_path), 404);

        return Storage::disk('local')->response($attachment->stored_path, $attachment->original_name, [
            'Content-Type' => $attachment->mime ?: 'application/octet-stream',
            'X-Content-Type-Options' => 'nosniff',
        ]);
    }
}
