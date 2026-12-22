<?php

namespace App\Livewire;

use App\Enums\ScreenAction;
use App\Http\Controllers\FileCenterDownloadController;
use App\Models\GlProject;
use App\Models\User;
use App\Services\Files\FileCenter;
use App\Services\Projects\ProjectAccess;
use Illuminate\Contracts\View\View;
use Illuminate\Support\Facades\Auth;
use Livewire\Attributes\Layout;
use Livewire\Attributes\Url;
use Livewire\Component;
use Livewire\WithPagination;

/**
 * The file center (finance request of 2026-12-22): the papers of every operation in one place, each operation a folder
 * with its papers in the order of the work, and the ways to download them (FileCenterDownloadController).
 */
#[Layout('components.layouts.app')]
class FileCenterScreen extends Component
{
    use WithPagination;

    public const PER_PAGE = 15;

    #[Url]
    public string $kind = '';

    #[Url(except: '')]
    public string $year = '';

    #[Url(except: '')]
    public string $month = '';

    #[Url(except: '')]
    public string $project = '';

    #[Url(except: '')]
    public string $search = '';

    /** @var list<string> the ticked operations (`12`) and single files (`12:q5`) of the shown kind; they stay across pages */
    public array $picked = [];

    public ?string $problem = null;

    public function mount(FileCenter $center): void
    {
        $kinds = $center->kindsFor($this->user());
        if (! in_array($this->kind, $kinds, true)) {
            $this->kind = $kinds[0] ?? '';
        }

        $flash = session('file_center_problem');
        $this->problem = is_string($flash) ? $flash : null;
    }

    public function show(string $kind): void
    {
        $this->kind = $kind;
        $this->picked = [];
        $this->problem = null;
        $this->resetPage();
    }

    public function updated(string $name): void
    {
        if (in_array($name, ['year', 'month', 'project', 'search'], true)) {
            $this->problem = null;
            $this->resetPage();
        }
    }

    /** One download takes a set number of ticks: the ones over it are left out, and the person is told. */
    public function updatedPicked(): void
    {
        $this->problem = null;
        if (count($this->picked) > FileCenterDownloadController::MAX_PICKS) {
            $this->picked = array_slice($this->picked, 0, FileCenterDownloadController::MAX_PICKS);
            $this->problem = __('file_center.problem.too_many_picked', ['count' => FileCenterDownloadController::MAX_PICKS]);
        }
    }

    public function clearPicked(): void
    {
        $this->picked = [];
    }

    public function render(FileCenter $center): View
    {
        $user = $this->user();
        abort_unless($user->canOnScreen('filecenter', ScreenAction::View), 403);

        $kinds = $center->kindsFor($user);
        if ($this->kind !== '' && ! in_array($this->kind, $kinds, true)) {
            abort(403);
        }

        $filters = array_filter(['year' => $this->year, 'month' => $this->month, 'project' => $this->project, 'search' => trim($this->search)], fn (string $value): bool => $value !== '');
        $page = $this->kind !== '' ? $center->query($user, $this->kind, $filters)->paginate(self::PER_PAGE) : null;
        $limit = app(ProjectAccess::class)->limitedTo($user);
        $download = fn (array $query): string => route('operations.files.download', $query);

        return view('livewire.file-center', [
            'kinds' => $kinds,
            'page' => $page,
            'folders' => $page !== null ? $center->folders($user, $this->kind, $page->getCollection()) : [],
            'projects' => GlProject::query()->when($limit !== null, fn ($query) => $query->whereIn('code', $limit ?? []))->orderBy('code')->get(['code', 'name']),
            'years' => range((int) now()->format('Y'), (int) now()->format('Y') - 5),
            'pickedUrl' => $this->picked !== [] ? $download(['kind' => $this->kind, 'pick' => array_values($this->picked)]) : null,
            'filteredUrl' => $filters !== [] ? $download(['kind' => $this->kind] + $filters) : null,
            // A whole month or a whole project, of every kind of operation.
            'everythingUrl' => $this->project !== '' || ($this->year !== '' && $this->month !== '')
                ? $download(['kind' => 'all'] + array_diff_key($filters, ['search' => ''])) : null,
            'folderUrl' => fn (string $id): string => $download(['kind' => $this->kind, 'pick' => [$id]]),
        ]);
    }

    private function user(): User
    {
        $user = Auth::user();
        abort_unless($user instanceof User, 403);

        return $user;
    }
}
