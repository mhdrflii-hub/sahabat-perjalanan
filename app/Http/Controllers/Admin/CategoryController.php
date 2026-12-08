<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Models\Category;
use App\Services\ActivityLogger;
use Illuminate\Contracts\View\View;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Illuminate\Validation\Rule;

class CategoryController extends Controller
{
    public function index(): View
    {
        return view('admin.categories.index', [
            'categories' => Category::query()->withCount('cars')->orderBy('name')->get(),
        ]);
    }

    public function store(Request $request, ActivityLogger $activity): RedirectResponse
    {
        $name = $request->input('name');
        $slug = $request->input('slug');
        if ($slug === null || $slug === '') {
            $slug = is_string($name) ? Str::slug($name) : '';
        }
        $request->merge(['slug' => $slug]);

        $data = $request->validate([
            'name' => ['required', 'string', 'max:100', Rule::unique('categories', 'name')],
            'slug' => ['required', 'string', 'alpha_dash', 'max:100', Rule::unique('categories', 'slug')],
        ], [], [
            'name' => 'nama kategori',
            'slug' => 'slug kategori',
        ]);

        DB::transaction(function () use ($data, $activity): void {
            $category = Category::query()->create([
                'name' => $data['name'],
                'slug' => $data['slug'],
            ]);
            $activity->record('category.created', 'Kategori '.$category->name.' dibuat.', $category, [
                'after' => $category->fresh()->only(['name', 'slug']),
            ]);
        });

        return back()->with('status', 'Kategori berhasil ditambahkan.');
    }

    public function update(Request $request, Category $category, ActivityLogger $activity): RedirectResponse
    {
        $name = $request->input('name');
        $slug = $request->input('slug');
        if ($slug === null || $slug === '') {
            $slug = is_string($name) ? Str::slug($name) : '';
        }
        $request->merge(['slug' => $slug]);

        $data = $request->validate([
            'name' => ['required', 'string', 'max:100', Rule::unique('categories', 'name')->ignore($category)],
            'slug' => ['required', 'string', 'alpha_dash', 'max:100', Rule::unique('categories', 'slug')->ignore($category)],
        ], [], [
            'name' => 'nama kategori',
            'slug' => 'slug kategori',
        ]);

        DB::transaction(function () use ($data, $category, $activity): void {
            $lockedCategory = Category::query()->whereKey($category->id)->lockForUpdate()->firstOrFail();
            $before = $lockedCategory->only(['name', 'slug']);
            $lockedCategory->update([
                'name' => $data['name'],
                'slug' => $data['slug'],
            ]);
            $activity->record('category.updated', 'Kategori '.$lockedCategory->name.' diperbarui.', $lockedCategory, [
                'before' => $before,
                'after' => $lockedCategory->fresh()->only(['name', 'slug']),
            ]);
        });

        return back()->with('status', 'Kategori berhasil diperbarui.');
    }

    public function destroy(Category $category, ActivityLogger $activity): RedirectResponse
    {
        DB::transaction(function () use ($category, $activity): void {
            $lockedCategory = Category::query()->whereKey($category->id)->lockForUpdate()->firstOrFail();
            $before = $lockedCategory->only(['name', 'slug']);
            $name = $lockedCategory->name;
            $lockedCategory->delete();
            $activity->record('category.deleted', 'Kategori '.$name.' dihapus.', $lockedCategory, [
                'before' => $before,
                'after' => [],
            ]);
        });

        return back()->with('status', 'Kategori dihapus; kendaraan terkait tetap tersimpan.');
    }
}
