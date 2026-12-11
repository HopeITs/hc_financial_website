<?php

namespace App\Livewire;

use App\Enums\ScreenAction;
use App\Models\ContractProject;
use App\Models\GlProgram;
use App\Models\GlProject;
use App\Models\User;
use App\Services\Projects\ProjectRemoval;
use App\Services\Projects\ProjectRemovalException;
use Illuminate\Contracts\View\View;
use Illuminate\Database\QueryException;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Livewire\Attributes\Layout;
use Livewire\Attributes\Url;
use Livewire\Component;

/**
 * The projects, in the settings (finance request of 2026-12-03): each with its city, program and agreements, whether it
 * is in use or stopped, and what points at it. A project money has never passed through can be deleted with what was
 * set up for it; any project can be stopped, which takes it out of every list a person chooses a project from and keeps
 * its entries in the reports, and can be put back in use.
 */
#[Layout('components.layouts.app')]
class ProjectsScreen extends Component
{
    #[Url(as: 'q', except: '')]
    public string $search = '';

    /** `use` (in use), `stopped`, or '' for both. */
    #[Url(as: 'state', except: 'use')]
    public string $state = 'use';

    /** The project whose deletion is being looked at, or ''. */
    public string $removing = '';

    public ?string $notice = null;

    /** @var list<string> */
    public array $problems = [];

    public function askDelete(string $code): void
    {
        $this->guard(ScreenAction::Delete);
        $this->removing = GlProject::query()->findOrFail($code)->code;
        $this->clearFeedback();
        // The preview is at the top of the page: brought into view, not left above a long list (2026-12-11).
        $this->js("requestAnimationFrame(() => document.querySelector('[data-test=delete-preview]')?.scrollIntoView({ behavior: 'smooth', block: 'center' }))");
    }

    public function cancelDelete(): void
    {
        $this->removing = '';
    }

    public function delete(ProjectRemoval $removal): void
    {
        $this->guard(ScreenAction::Delete);
        $project = GlProject::query()->findOrFail($this->removing);

        try {
            $removal->delete($project, $this->user());
        } catch (ProjectRemovalException $kept) {
            $this->problems = [__('projects_admin.cannot_delete', ['project' => $project->code])];

            return;
        } catch (QueryException $refused) {
            // Something else still points at the project: nothing was deleted (one transaction). Said, not a silent failure.
            report($refused);
            $this->problems = [__('projects_admin.delete_failed', ['project' => $project->code])];

            return;
        }

        $this->removing = '';
        $this->clearFeedback();
        $this->notice = __('projects_admin.deleted', ['project' => $project->code.' · '.$project->name]);
    }

    public function stop(string $code, ProjectRemoval $removal): void
    {
        $this->guard(ScreenAction::Edit);
        abort_unless(GlProject::canStop(), 404);
        $project = GlProject::query()->findOrFail($code);
        $removal->stop($project, $this->user());
        $this->removing = '';
        $this->clearFeedback();
        $this->notice = __('projects_admin.stopped', ['project' => $project->code.' · '.$project->name]);
    }

    public function reactivate(string $code, ProjectRemoval $removal): void
    {
        $this->guard(ScreenAction::Edit);
        abort_unless(GlProject::canStop(), 404);
        $project = GlProject::query()->findOrFail($code);
        $removal->reactivate($project);
        $this->clearFeedback();
        $this->notice = __('projects_admin.reactivated', ['project' => $project->code.' · '.$project->name]);
    }

    public function render(ProjectRemoval $removal): View
    {
        $user = $this->user();
        abort_unless($user->canOnScreen('projects', ScreenAction::View), 403);
        $term = trim($this->search);
        $canStop = GlProject::canStop();

        $projects = GlProject::query()
            ->when($term !== '', fn ($query) => $query->where(fn ($inner) => $inner->where('code', 'like', '%'.$term.'%')->orWhere('name', 'like', '%'.$term.'%')->orWhere('city', 'like', '%'.$term.'%')))
            ->when($canStop && $this->state === 'use', fn ($query) => $query->whereNull('stopped_at'))
            ->when($canStop && $this->state === 'stopped', fn ($query) => $query->whereNotNull('stopped_at'))
            ->orderBy('is_general_account')->orderBy('code')
            ->get();

        $codes = $projects->pluck('code')->all();
        $removing = $this->removing !== '' ? GlProject::query()->find($this->removing) : null;

        return view('livewire.projects-screen', [
            'projects' => $projects,
            'canStop' => $canStop,
            'agreements' => ContractProject::query()->whereIn('project_code', $codes)->selectRaw('project_code, count(*) as total')->groupBy('project_code')->pluck('total', 'project_code'),
            'entries' => Schema::hasTable('gl_voucher_lines') ? DB::table('gl_voucher_lines')->whereIn('project_code', $codes)->selectRaw('project_code, count(*) as total')->groupBy('project_code')->pluck('total', 'project_code') : collect(),
            'programs' => Schema::hasTable('gl_programs') ? GlProgram::query()->get()->mapWithKeys(fn (GlProgram $program): array => [$program->id => $program->localizedName()]) : collect(),
            'removingProject' => $removing,
            'usage' => $removing !== null ? $removal->usage($removing->code) : null,
            'canEdit' => $user->canOnScreen('projects', ScreenAction::Edit),
            'canDelete' => $user->canOnScreen('projects', ScreenAction::Delete),
            'total' => GlProject::query()->count(),
        ]);
    }

    private function guard(ScreenAction $action): void
    {
        abort_unless($this->user()->canOnScreen('projects', $action), 403);
    }

    private function user(): User
    {
        $user = Auth::user();
        abort_unless($user instanceof User, 403);

        return $user;
    }

    private function clearFeedback(): void
    {
        $this->notice = null;
        $this->problems = [];
    }
}
