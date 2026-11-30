<?php

namespace App\Livewire;

use App\Enums\ScreenAction;
use App\Models\GlCity;
use App\Models\User;
use App\Services\MasterData\Cities;
use Illuminate\Contracts\View\View;
use Illuminate\Support\Facades\Auth;
use Illuminate\Validation\Rule;
use Livewire\Attributes\Layout;
use Livewire\Component;

/**
 * The cities, in the settings (finance request of 2026-11-30): the list the accounts, projects, warehouses and people
 * are linked to, each with what links it. A city is added, renamed (everywhere it is named), switched off, or deleted
 * when nothing links it.
 */
#[Layout('components.layouts.app')]
class CitiesScreen extends Component
{
    /** The city being changed, `new`, or ''. */
    public string $editing = '';

    public string $name = '';

    public string $nameAr = '';

    public ?string $notice = null;

    /** @var list<string> */
    public array $problems = [];

    public function add(): void
    {
        $this->guard(ScreenAction::Create);
        $this->editing = 'new';
        $this->name = '';
        $this->nameAr = '';
        $this->resetValidation();
    }

    public function edit(int $id): void
    {
        $this->guard(ScreenAction::Edit);
        $city = GlCity::query()->findOrFail($id);
        $this->editing = (string) $city->id;
        $this->name = $city->name;
        $this->nameAr = (string) $city->name_ar;
        $this->resetValidation();
    }

    public function cancel(): void
    {
        $this->editing = '';
        $this->resetValidation();
    }

    public function save(Cities $cities): void
    {
        $this->guard($this->editing === 'new' ? ScreenAction::Create : ScreenAction::Edit);
        $this->name = trim($this->name);
        $current = $this->editing === 'new' ? null : GlCity::query()->findOrFail((int) $this->editing);

        $data = $this->validate([
            'name' => ['required', 'string', 'max:255', Rule::unique('gl_cities', 'name')->ignore($current?->id)],
            'nameAr' => ['nullable', 'string', 'max:255'],
        ]);
        $nameAr = trim((string) $data['nameAr']) ?: null;

        if ($current === null) {
            GlCity::query()->create(['name' => $data['name'], 'name_ar' => $nameAr, 'is_active' => true]);
            $this->say(__('cities.added', ['name' => $data['name']]));
        } else {
            $cities->rename($current, $data['name'], $nameAr);
            $this->say(__('cities.saved', ['name' => $data['name']]));
        }

        $this->editing = '';
    }

    public function toggle(int $id): void
    {
        $this->guard(ScreenAction::Edit);
        $city = GlCity::query()->findOrFail($id);
        $city->update(['is_active' => ! $city->is_active]);
    }

    public function delete(Cities $cities, int $id): void
    {
        $this->guard(ScreenAction::Delete);
        $city = GlCity::query()->findOrFail($id);
        $links = $cities->delete($city);

        if ($links !== []) {
            $this->notice = null;
            $this->problems = [__('cities.linked', [
                'name' => $city->name,
                'links' => collect($links)->map(fn (int $count, string $kind): string => __('cities.kinds.'.$kind).' ('.$count.')')->implode('، '),
            ])];

            return;
        }

        $this->say(__('cities.deleted', ['name' => $city->name]));
    }

    public function render(Cities $cities): View
    {
        $this->guard(ScreenAction::View);
        $list = GlCity::query()->orderByDesc('is_active')->orderBy('name')->get();

        return view('livewire.cities', [
            'cities' => $list,
            'links' => $list->mapWithKeys(fn (GlCity $city): array => [$city->id => $cities->links($city)])->all(),
            'canCreate' => $this->user()->canOnScreen('cities', ScreenAction::Create),
            'canEdit' => $this->user()->canOnScreen('cities', ScreenAction::Edit),
            'canDelete' => $this->user()->canOnScreen('cities', ScreenAction::Delete),
        ]);
    }

    private function say(string $message): void
    {
        $this->problems = [];
        $this->notice = $message;
    }

    private function guard(ScreenAction $action): void
    {
        abort_unless($this->user()->canOnScreen('cities', $action), 403);
    }

    private function user(): User
    {
        $user = Auth::user();
        abort_unless($user instanceof User, 403);

        return $user;
    }
}
