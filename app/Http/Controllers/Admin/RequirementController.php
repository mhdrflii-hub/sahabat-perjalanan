<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Models\RentalRequirement;
use App\Services\ActivityLogger;
use Illuminate\Contracts\View\View;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\Rule;

class RequirementController extends Controller
{
    public function index(): View
    {
        return view('admin.requirements.index', [
            'requirements' => RentalRequirement::query()
                ->orderBy('category')
                ->orderBy('sort_order')
                ->orderBy('id')
                ->paginate(20),
        ]);
    }

    public function create(): View
    {
        return view('admin.requirements.create', [
            'requirement' => new RentalRequirement(['is_active' => true]),
        ]);
    }

    public function store(Request $request, ActivityLogger $activity): RedirectResponse
    {
        $data = $request->validate([
            'slug' => ['required', 'string', 'alpha_dash', 'max:190', 'unique:rental_requirements,slug'],
            'category' => ['required', Rule::in(['rental', 'self_drive', 'with_driver'])],
            'title' => ['required', 'string', 'max:190'],
            'content' => ['required', 'string', 'max:5000'],
            'sort_order' => ['nullable', 'integer', 'min:0', 'max:65535'],
            'is_active' => ['required', 'boolean'],
        ]);
        $data['sort_order'] = (int) ($data['sort_order'] ?? 0);

        $requirement = DB::transaction(function () use ($data, $activity): RentalRequirement {
            $requirement = RentalRequirement::query()->create($data);
            $activity->record('requirement.created', 'Persyaratan '.$requirement->title.' ditambahkan.', $requirement, [
                'after' => $requirement->only(['slug', 'category', 'title', 'content', 'sort_order', 'is_active']),
            ]);

            return $requirement;
        });

        return redirect()
            ->route('admin.requirements.edit', $requirement)
            ->with('status', 'Persyaratan berhasil ditambahkan.');
    }

    public function edit(RentalRequirement $requirement): View
    {
        return view('admin.requirements.edit', compact('requirement'));
    }

    public function update(
        Request $request,
        RentalRequirement $requirement,
        ActivityLogger $activity,
    ): RedirectResponse {
        $data = $request->validate([
            'slug' => ['required', 'string', 'alpha_dash', 'max:190', Rule::unique('rental_requirements', 'slug')->ignore($requirement)],
            'category' => ['required', Rule::in(['rental', 'self_drive', 'with_driver'])],
            'title' => ['required', 'string', 'max:190'],
            'content' => ['required', 'string', 'max:5000'],
            'sort_order' => ['nullable', 'integer', 'min:0', 'max:65535'],
            'is_active' => ['required', 'boolean'],
        ]);
        $data['sort_order'] = (int) ($data['sort_order'] ?? 0);

        DB::transaction(function () use ($requirement, $data, $activity): void {
            $lockedRequirement = RentalRequirement::query()
                ->whereKey($requirement->id)
                ->lockForUpdate()
                ->firstOrFail();
            $before = $lockedRequirement->only(['slug', 'category', 'title', 'content', 'sort_order', 'is_active']);
            $lockedRequirement->update($data);
            $activity->record('requirement.updated', 'Persyaratan '.$lockedRequirement->title.' diperbarui.', $lockedRequirement, [
                'before' => $before,
                'after' => $lockedRequirement->fresh()->only(['slug', 'category', 'title', 'content', 'sort_order', 'is_active']),
            ]);
        });

        return redirect()
            ->route('admin.requirements.edit', $requirement)
            ->with('status', 'Persyaratan berhasil diperbarui.');
    }

    public function destroy(RentalRequirement $requirement, ActivityLogger $activity): RedirectResponse
    {
        DB::transaction(function () use ($requirement, $activity): void {
            $lockedRequirement = RentalRequirement::query()
                ->whereKey($requirement->id)
                ->lockForUpdate()
                ->firstOrFail();
            $before = $lockedRequirement->only(['slug', 'category', 'title', 'content', 'sort_order', 'is_active']);
            $lockedRequirement->delete();
            $activity->record('requirement.deleted', 'Persyaratan '.$before['title'].' dihapus.', $lockedRequirement, [
                'before' => $before,
                'after' => [],
            ]);
        });

        return redirect()->route('admin.requirements.index')->with('status', 'Persyaratan dihapus.');
    }
}
