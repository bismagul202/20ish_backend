<?php

namespace App\Http\Controllers;

use App\Models\ActivityLog;
use App\Models\Faq;
use App\Models\Testimonial;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use Illuminate\Validation\ValidationException;
use Illuminate\View\View;
use Throwable;

class CmsEditorialController extends Controller
{
    public function index(Request $request, string $module): View
    {
        $faq = $module === 'faqs';
        $search = $request->string('q')->trim()->limit(100)->toString();
        $title = $faq ? 'question' : 'name';
        $items = ($faq ? Faq::query() : Testimonial::query())
            ->when($search !== '', fn ($query) => $query->whereLike($title, '%'.$search.'%'))
            ->orderBy('sort_order')->orderBy('id')->paginate(25)->withQueryString();

        return view('cms.editorial-index', compact('module', 'faq', 'items', 'search', 'title'));
    }

    public function edit(string $module, ?int $id = null): View
    {
        $faq = $module === 'faqs';
        $item = $this->item($faq, $id);
        $categories = $faq ? Faq::query()->distinct()->orderBy('category')->pluck('category') : collect();

        return view('cms.editorial-edit', compact('module', 'faq', 'item', 'categories'));
    }

    public function save(Request $request, string $module, ?int $id = null): RedirectResponse
    {
        $faq = $module === 'faqs';
        $item = $this->item($faq, $id);
        $data = $request->validate([
            'sort_order' => ['required', 'integer', 'between:0,65535'],
            'is_active' => ['required', 'boolean'],
            ...($faq ? [
                'category' => ['required', 'string', 'max:100'],
                'question' => ['required', 'string', 'max:200'],
                'answer' => ['required', 'string', 'max:8000'],
            ] : [
                'name' => ['required', 'string', 'max:100'],
                'content' => ['required', 'string', 'max:4000'],
                'rating' => ['required', 'integer', 'between:1,5'],
                'image' => ['nullable', 'image', 'mimes:jpeg,png,webp', 'max:2048'],
                'remove_image' => ['sometimes', 'boolean'],
            ]),
        ]);
        $path = null;
        try {
            if (isset($data['image'])) {
                $path = $data['image']->store('cms', 'public');
                if (! $path) {
                    throw ValidationException::withMessages(['image' => 'The image upload failed. Try again.']);
                }
                $data['image_path'] = $path;
            } elseif ($data['remove_image'] ?? false) {
                $data['image_path'] = null;
            }
            unset($data['image'], $data['remove_image']);

            DB::transaction(function () use ($request, $item, $data, $faq): void {
                $item->fill($data)->save();
                $this->log($request, $item, 'saved', $faq ? 'Saved FAQ' : 'Saved testimonial');
            });
        } catch (Throwable $error) {
            if ($path) {
                Storage::disk('public')->delete($path);
            }
            throw $error;
        }

        return to_route('cms.editorial.index', $module)->with('notice', 'Changes saved.');
    }

    public function destroy(Request $request, string $module, int $id): RedirectResponse
    {
        $faq = $module === 'faqs';
        $item = $this->item($faq, $id);
        DB::transaction(function () use ($request, $item, $faq): void {
            $item->delete();
            $this->log($request, $item, 'deleted', $faq ? 'Deleted FAQ' : 'Deleted testimonial');
        });

        return to_route('cms.editorial.index', $module)->with('notice', 'Entry deleted.');
    }

    private function item(bool $faq, ?int $id): Faq|Testimonial
    {
        $item = $faq ? new Faq : new Testimonial;

        return $id === null ? $item : $item->newQuery()->findOrFail($id);
    }

    private function log(Request $request, Faq|Testimonial $item, string $event, string $description): void
    {
        ActivityLog::query()->create([
            'user_id' => $request->user()->id,
            'subject_type' => $item->getMorphClass(),
            'subject_id' => $item->id,
            'event' => $event,
            'description' => $description,
        ]);
    }
}
