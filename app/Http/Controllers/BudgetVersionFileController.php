<?php

namespace App\Http\Controllers;

use App\Models\BudgetVersion;
use App\Models\Contract;
use App\Models\User;
use App\Services\Projects\ProjectAccess;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Storage;
use Symfony\Component\HttpFoundation\StreamedResponse;

/**
 * The donor's written approval kept with a budget revision. The route's `access:contracts` middleware checks the
 * screen; a project manager only reaches the agreements of their own projects.
 */
class BudgetVersionFileController extends Controller
{
    public function __invoke(Request $request, Contract $contract, BudgetVersion $version, ProjectAccess $access): StreamedResponse
    {
        $user = $request->user();
        abort_unless($user instanceof User, 403);
        abort_unless(Contract::query()->whereKey($contract->id)->visibleTo($access->limitedTo($user))->exists(), 404);
        abort_unless($version->contract_id === $contract->id, 404);

        $path = $version->approval_file_path;
        abort_if($path === null || ! Storage::disk('local')->exists($path), 404);

        return Storage::disk('local')->download($path, (string) $version->approval_file_name);
    }
}
