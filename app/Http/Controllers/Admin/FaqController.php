<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Models\Faq;
use App\Services\ActivityLogger;
use Illuminate\Contracts\View\View;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\Rule;

class FaqController extends Controller
{
    public function index(): View
    {
        return view('admin.faqs.index', [
            'faqs' => Faq::query()->orderBy('sort_order')->orderBy('id')->paginate(20),
        ]);
    }

    public function create(): View
    {
        return view('admin.faqs.create', ['faq' => new Faq(['is_active' => true])]);
    }

    public function store(Request $request, ActivityLogger $activity): RedirectResponse
    {
        $data = $request->validate([
            'slug' => ['required', 'string', 'alpha_dash', 'max:190', 'unique:faqs,slug'],
            'question' => ['required', 'string', 'max:190'],
            'answer' => ['required', 'string', 'max:5000'],
            'sort_order' => ['nullable', 'integer', 'min:0', 'max:65535'],
            'is_active' => ['required', 'boolean'],
        ]);
        $data['sort_order'] = (int) ($data['sort_order'] ?? 0);

        $faq = DB::transaction(function () use ($data, $activity): Faq {
            $faq = Faq::query()->create($data);
            $activity->record('faq.created', 'FAQ '.$faq->question.' ditambahkan.', $faq, [
                'after' => $faq->only(['slug', 'question', 'answer', 'sort_order', 'is_active']),
            ]);

            return $faq;
        });

        return redirect()->route('admin.faqs.edit', $faq)->with('status', 'FAQ berhasil ditambahkan.');
    }

    public function edit(Faq $faq): View
    {
        return view('admin.faqs.edit', compact('faq'));
    }

    public function update(Request $request, Faq $faq, ActivityLogger $activity): RedirectResponse
    {
        $data = $request->validate([
            'slug' => ['required', 'string', 'alpha_dash', 'max:190', Rule::unique('faqs', 'slug')->ignore($faq)],
            'question' => ['required', 'string', 'max:190'],
            'answer' => ['required', 'string', 'max:5000'],
            'sort_order' => ['nullable', 'integer', 'min:0', 'max:65535'],
            'is_active' => ['required', 'boolean'],
        ]);
        $data['sort_order'] = (int) ($data['sort_order'] ?? 0);

        DB::transaction(function () use ($faq, $data, $activity): void {
            $lockedFaq = Faq::query()->whereKey($faq->id)->lockForUpdate()->firstOrFail();
            $before = $lockedFaq->only(['slug', 'question', 'answer', 'sort_order', 'is_active']);
            $lockedFaq->update($data);
            $activity->record('faq.updated', 'FAQ '.$lockedFaq->question.' diperbarui.', $lockedFaq, [
                'before' => $before,
                'after' => $lockedFaq->fresh()->only(['slug', 'question', 'answer', 'sort_order', 'is_active']),
            ]);
        });

        return redirect()->route('admin.faqs.edit', $faq)->with('status', 'FAQ berhasil diperbarui.');
    }

    public function destroy(Faq $faq, ActivityLogger $activity): RedirectResponse
    {
        DB::transaction(function () use ($faq, $activity): void {
            $lockedFaq = Faq::query()->whereKey($faq->id)->lockForUpdate()->firstOrFail();
            $before = $lockedFaq->only(['slug', 'question', 'answer', 'sort_order', 'is_active']);
            $lockedFaq->delete();
            $activity->record('faq.deleted', 'FAQ '.$before['question'].' dihapus.', $lockedFaq, [
                'before' => $before,
                'after' => [],
            ]);
        });

        return redirect()->route('admin.faqs.index')->with('status', 'FAQ dihapus.');
    }
}
