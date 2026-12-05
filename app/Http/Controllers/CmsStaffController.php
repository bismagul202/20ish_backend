<?php

namespace App\Http\Controllers;

use App\Models\ActivityLog;
use App\Models\Role;
use App\Models\User;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\Rule;
use Illuminate\View\View;

class CmsStaffController extends Controller
{
    private const ROLES = ['content-manager', 'product-manager', 'order-manager'];

    public function index(): View
    {
        $roles = Role::query()->whereIn('slug', self::ROLES)->orderBy('name')->pluck('name', 'slug');
        $staff = User::query()->whereHas('roles', fn ($query) => $query->whereIn('slug', ['admin', ...self::ROLES]))
            ->with('roles')->orderBy('name')->paginate(25);

        return view('cms.staff', compact('staff', 'roles'));
    }

    public function store(Request $request): RedirectResponse
    {
        $request->merge(['email' => mb_strtolower($request->string('email')->trim()->toString())]);
        $data = $request->validate([
            'name' => ['required', 'string', 'max:150'],
            'email' => ['required', 'email:rfc', 'max:254', Rule::unique('users')],
            'password' => ['required', 'string', 'min:12', 'max:64', 'confirmed', function (string $attribute, string $value, \Closure $fail): void {
                if (strlen($value) > 72 || str_contains($value, chr(0))) {
                    $fail('Use a password of 12 to 72 bytes without null characters.');
                }
            }],
            'role' => ['required', Rule::in(self::ROLES), Rule::exists('roles', 'slug')],
        ]);

        DB::transaction(function () use ($request, $data): void {
            $user = User::query()->create(['name' => $data['name'], 'email' => $data['email'], 'password' => $data['password']]);
            $user->roles()->attach(Role::query()->where('slug', $data['role'])->sole());
            ActivityLog::query()->create([
                'user_id' => $request->user()->id,
                'subject_type' => $user->getMorphClass(),
                'subject_id' => $user->id,
                'event' => 'created',
                'description' => 'Created CMS staff account for '.$user->name,
            ]);
        });

        return to_route('cms.staff.index')->with('notice', 'Staff account created.');
    }

    public function revoke(Request $request, User $user): RedirectResponse
    {
        DB::transaction(function () use ($request, $user): void {
            $account = User::query()->lockForUpdate()->findOrFail($user->id);
            abort_if($account->roles()->where('slug', 'admin')->exists(), 403);
            $roles = Role::query()->whereIn('slug', self::ROLES)->pluck('id');
            abort_unless($account->roles()->whereIn('roles.id', $roles)->exists(), 404);
            $account->roles()->detach($roles);
            ActivityLog::query()->create([
                'user_id' => $request->user()->id,
                'subject_type' => $account->getMorphClass(),
                'subject_id' => $account->id,
                'event' => 'revoked',
                'description' => 'Revoked CMS access for '.$account->name,
            ]);
        });

        return to_route('cms.staff.index')->with('notice', 'CMS access revoked.');
    }
}
