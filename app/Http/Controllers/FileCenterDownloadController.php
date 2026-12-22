<?php

namespace App\Http\Controllers;

use App\Models\User;
use App\Services\Files\FileArchive;
use App\Services\Files\FileArchiveException;
use App\Services\Files\FileCenter;
use App\Services\Files\FileFolder;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\BinaryFileResponse;

/**
 * The files chosen in the file center, in one ZIP (finance request of 2026-12-22):
 *
 * - `pick[]`: the ticked ones, an operation (`12`) or one file of it (`12:q5`), of one kind;
 * - without it, every operation of the kind that the filters show;
 * - `kind=all`: every kind the person may open, for a month or a project.
 *
 * What the person may open is decided by FileCenter, the same as on the page, whatever the address says.
 */
class FileCenterDownloadController extends Controller
{
    /** The most operations one download goes through. */
    private const MAX_FOLDERS = 1000;

    /** The most ticks one download takes, so its address stays short enough. */
    public const MAX_PICKS = 100;

    public function __invoke(Request $request, FileCenter $center, FileArchive $archive): BinaryFileResponse|RedirectResponse
    {
        $user = $request->user();
        abort_unless($user instanceof User, 403);

        $input = $request->validate([
            'kind' => ['required', 'string', 'max:20'],
            'pick' => ['array', 'max:'.self::MAX_PICKS],
            'pick.*' => ['string', 'max:60'],
            'year' => ['nullable', 'string', 'max:4'],
            'month' => ['nullable', 'string', 'max:2'],
            'project' => ['nullable', 'string', 'max:50'],
            'search' => ['nullable', 'string', 'max:100'],
        ]);
        $kind = $input['kind'];
        $filters = array_map('strval', array_filter(array_intersect_key($input, array_flip(['year', 'month', 'project', 'search'])), fn (mixed $value): bool => $value !== null));

        try {
            $folders = match (true) {
                $kind === 'all' => $this->everything($center, $user, $filters),
                ($input['pick'] ?? []) !== [] => $this->picked($center, $user, $kind, $input['pick']),
                default => $this->filtered($center, $user, $kind, $filters),
            };
            $path = $archive->make($folders, app()->getLocale() === 'ar');
        } catch (FileArchiveException $refused) {
            return redirect()->route('operations.files', ($kind === 'all' ? [] : ['kind' => $kind]) + $filters)->with('file_center_problem', $refused->getMessage());
        }

        $name = implode('-', array_filter(['files', $kind, preg_replace('/[^A-Za-z0-9_-]/', '', $filters['project'] ?? ''), $filters['year'] ?? '', $filters['month'] ?? '']));

        return response()->download($path, $name.'.zip', ['Content-Type' => 'application/zip'])->deleteFileAfterSend();
    }

    /**
     * @param  array<string, string>  $filters
     * @return list<FileFolder>
     */
    private function filtered(FileCenter $center, User $user, string $kind, array $filters): array
    {
        $found = $center->query($user, $kind, $filters)->limit(self::MAX_FOLDERS + 1)->get();

        if ($found->count() > self::MAX_FOLDERS) {
            throw new FileArchiveException(__('file_center.problem.too_many', ['count' => self::MAX_FOLDERS]));
        }

        return $center->folders($user, $kind, $found);
    }

    /**
     * @param  array<string, string>  $filters
     * @return list<FileFolder>
     */
    private function everything(FileCenter $center, User $user, array $filters): array
    {
        unset($filters['search']);
        if (($filters['project'] ?? '') === '' && (($filters['year'] ?? '') === '' || ($filters['month'] ?? '') === '')) {
            throw new FileArchiveException(__('file_center.problem.choose'));
        }

        return array_merge(...array_map(fn (string $kind): array => $this->filtered($center, $user, $kind, $filters), $center->kindsFor($user)), ...[[]]);
    }

    /**
     * @param  array<int, string>  $picks
     * @return list<FileFolder>
     */
    private function picked(FileCenter $center, User $user, string $kind, array $picks): array
    {
        $whole = [];
        $files = [];
        foreach ($picks as $pick) {
            [$id, $key] = explode(':', $pick, 2) + [1 => ''];
            $key === '' ? $whole[$id] = true : $files[$id][] = $key;
        }

        $ids = array_map('strval', [...array_keys($whole), ...array_keys($files)]);
        $folders = $center->folders($user, $kind, $center->query($user, $kind)->whereIn('id', $ids)->get());

        return array_map(fn (FileFolder $folder): FileFolder => isset($whole[$folder->id]) ? $folder : $folder->only($files[$folder->id] ?? []), $folders);
    }
}
