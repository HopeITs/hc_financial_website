<?php

namespace App\Livewire;

use App\Enums\ProgramStatus;
use App\Enums\ScreenAction;
use App\Models\GlProgram;
use App\Models\User;
use App\Services\MasterData\Programs;
use Illuminate\Contracts\View\View;
use Illuminate\Support\Facades\Auth;
use Illuminate\Validation\Rule;
use Livewire\Attributes\Layout;
use Livewire\Component;

/**
 * The programs, in the settings (finance request of 2026-11-30, like the cities): each program's names, description,
 * state and the projects filed under it. A program is added, changed, switched off, or deleted when no project is
 * linked to it. Projects are filed under a program on their agreement's page.
 */
#[Layout('components.layouts.app')]
class ProgramsScreen extends Component
{
    /** The program being changed, `new`, or ''. */
    public string $editing = '';

    public string $nameEn = '';

    public string $nameAr = '';

    public string $description = '';

    public ?string $notice = null;

    /** @var list<string> */
    public array $problems = [];

    public function add(): void
    {
        $this->guard(ScreenAction::Create);
        $this->editing = 'new';
        $this->reset('nameEn', 'nameAr', 'description');
        $this->resetValidation();
    }

    public function edit(int $id): void
    {
        $this->guard(ScreenAction::Edit);
        $program = GlProgram::query()->findOrFail($id);
        $this->editing = (string) $program->id;
        $this->nameEn = $program->name_en;
        $this->nameAr = $program->name_ar;
        $this->description = (string) $program->description;
        $this->resetValidation();
    }

    public function cancel(): void
    {
        $this->editing = '';
        $this->resetValidation();
    }

    public function save(): void
    {
        $this->guard($this->editing === 'new' ? ScreenAction::Create : ScreenAction::Edit);
        $this->nameEn = trim($this->nameEn);
        $this->nameAr = trim($this->nameAr);
        $current = $this->editing === 'new' ? null : GlProgram::query()->findOrFail((int) $this->editing);

        $data = $this->validate([
            'nameAr' => ['required', 'string', 'max:255', Rule::unique('gl_programs', 'name_ar')->ignore($current?->id)],
            'nameEn' => ['nullable', 'string', 'max:255', Rule::unique('gl_programs', 'name_en')->ignore($current?->id)],
            'description' => ['nullable', 'string', 'max:2000'],
        ], [], ['nameAr' => __('programs.name_ar'), 'nameEn' => __('programs.name_en'), 'description' => __('programs.description')]);

        $values = [
            'name_ar' => $data['nameAr'],
            'name_en' => $data['nameEn'] !== null && $data['nameEn'] !== '' ? $data['nameEn'] : $data['nameAr'],
            'description' => trim((string) $data['description']) ?: null,
        ];

        if ($current === null) {
            GlProgram::query()->create([...$values, 'status' => ProgramStatus::Active->value, 'created_by' => (int) $this->user()->getKey()]);
            $this->say(__('programs.added', ['name' => $values['name_ar']]));
        } else {
            $current->update($values);
            $this->say(__('programs.changed', ['name' => $values['name_ar']]));
        }

        $this->editing = '';
    }

    public function toggle(int $id): void
    {
        $this->guard(ScreenAction::Edit);
        $program = GlProgram::query()->findOrFail($id);
        $program->update(['status' => $program->status === ProgramStatus::Active ? ProgramStatus::Inactive->value : ProgramStatus::Active->value]);
    }

    public function delete(Programs $programs, int $id): void
    {
        $this->guard(ScreenAction::Delete);
        $program = GlProgram::query()->findOrFail($id);
        $count = $programs->delete($program);

        if ($count > 0) {
            $this->notice = null;
            $this->problems = [trans_choice('programs.linked_cannot_delete', $count, ['name' => $program->name_ar, 'count' => $count])];

            return;
        }

        $this->say(__('programs.deleted', ['name' => $program->name_ar]));
    }

    public function render(Programs $programs): View
    {
        $this->guard(ScreenAction::View);
        $list = GlProgram::query()->orderBy('status')->orderBy('name_ar')->get();

        return view('livewire.programs', [
            'programs' => $list,
            'projects' => $programs->projects(),
            'counts' => $list->mapWithKeys(fn (GlProgram $program): array => [$program->id => $programs->linkCount($program)])->all(),
            'canCreate' => $this->user()->canOnScreen('programs', ScreenAction::Create),
            'canEdit' => $this->user()->canOnScreen('programs', ScreenAction::Edit),
            'canDelete' => $this->user()->canOnScreen('programs', ScreenAction::Delete),
        ]);
    }

    private function say(string $message): void
    {
        $this->problems = [];
        $this->notice = $message;
    }

    private function guard(ScreenAction $action): void
    {
        abort_unless($this->user()->canOnScreen('programs', $action), 403);
    }

    private function user(): User
    {
        $user = Auth::user();
        abort_unless($user instanceof User, 403);

        return $user;
    }
}
