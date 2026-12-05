<?php

namespace App\Http\Controllers;

use App\Models\ContactSubmission;
use App\Models\WebsiteProfile;
use App\Services\BusinessEmailService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\Rule;
use Illuminate\View\View;

class ContactSubmissionController extends Controller
{
    public function store(Request $request, BusinessEmailService $email): JsonResponse
    {
        $data = $request->validate([
            'name' => ['required', 'string', 'max:120'],
            'email' => ['required', 'string', 'email', 'max:254'],
            'topic' => ['required', Rule::in(array_keys(ContactSubmission::TOPICS))],
            'message' => ['required', 'string', 'min:5', 'max:4000'],
            'website' => ['prohibited'],
            'submission_token' => ['nullable', 'uuid'],
        ]);

        WebsiteProfile::assertStorefrontAvailable();
        DB::transaction(function () use ($data, $email): void {
            $token = $data['submission_token'] ?? null;
            $fingerprint = hash('sha256', json_encode($data, JSON_THROW_ON_ERROR));
            $submission = $token
                ? ContactSubmission::query()->firstOrCreate(['submission_token' => $token], [...$data, 'submission_fingerprint' => $fingerprint])
                : ContactSubmission::query()->create($data);
            abort_if($token && ! hash_equals($submission->submission_fingerprint, $fingerprint), 409);
            if ($submission->wasRecentlyCreated) {
                $email->enquiry($submission);
            }
        });

        return response()->json(['received' => true], 201);
    }

    public function index(): View
    {
        $submissions = ContactSubmission::query()->latest()->orderByDesc('id')
            ->paginate(25, ['id', 'name', 'email', 'topic', 'created_at']);

        return view('cms.contact-inbox', compact('submissions'));
    }

    public function show(ContactSubmission $submission): View
    {
        return view('cms.contact-message', compact('submission'));
    }
}
