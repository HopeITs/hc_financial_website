<?php

namespace App\Livewire;

use App\Services\MasterData\ReferenceData;
use Illuminate\Contracts\View\View;
use Livewire\Attributes\Layout;
use Livewire\Attributes\Url;
use Livewire\Component;
use Livewire\WithPagination;

/**
 * One screen for the master data that stays a read-only reference from the Windows program (see ReferenceData), told
 * apart by the route's screen slug: a searchable list.
 */
#[Layout('components.layouts.app')]
class ReferenceList extends Component
{
    use WithPagination;

    public string $screen = '';

    #[Url(as: 'q')]
    public string $search = '';

    public function mount(ReferenceData $data, string $screen): void
    {
        abort_unless($data->has($screen), 404);
        $this->screen = $screen;
    }

    public function updated(string $name): void
    {
        if ($name === 'search') {
            $this->resetPage();
        }
    }

    public function render(ReferenceData $data): View
    {
        return view('livewire.reference-list', [
            'columns' => $data->columns($this->screen),
            'page' => $data->page($this->screen, $this->search),
        ]);
    }
}
