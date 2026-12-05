@extends('cms.layout')
@section('title', 'Staff access')
@section('content')
    <h1>Staff access</h1>
    <section class="panel">
        <h2>Current staff</h2>
        <div class="scroll">
            <table>
                <thead><tr><th>Name</th><th>Email</th><th>Roles</th><th>Access</th></tr></thead>
                <tbody>
                    @foreach ($staff as $member)
                        <tr>
                            <td>{{ $member->name }}</td><td>{{ $member->email }}</td><td>{{ $member->roles->pluck('name')->join(', ') }}</td>
                            <td>
                                @unless ($member->roles->contains('slug', 'admin'))
                                    <form method="post" action="{{ route('cms.staff.revoke', $member) }}" onsubmit="return confirm('Revoke this account’s CMS access?')">
                                        @csrf
                                        @method('DELETE')
                                        <button class="quiet">Revoke access</button>
                                    </form>
                                @endunless
                            </td>
                        </tr>
                    @endforeach
                </tbody>
            </table>
        </div>
        @if ($staff->hasPages())
            <nav class="pagination" aria-label="Staff pages">
                @if ($staff->previousPageUrl())<a href="{{ $staff->previousPageUrl() }}">Previous</a>@endif
                <span>Page {{ $staff->currentPage() }} of {{ $staff->lastPage() }}</span>
                @if ($staff->nextPageUrl())<a href="{{ $staff->nextPageUrl() }}">Next</a>@endif
            </nav>
        @endif
    </section>
    <form class="panel save" method="post" action="{{ route('cms.staff.store') }}">
        @csrf
        <h2>Add staff account</h2>
        <div class="fields">
            <label>Name <input name="name" required maxlength="150" value="{{ old('name') }}"></label>
            <label>Email <input type="email" name="email" required maxlength="254" value="{{ old('email') }}"></label>
            <label>Password <input type="password" name="password" autocomplete="new-password" required minlength="12" maxlength="64"></label>
            <label>Confirm password <input type="password" name="password_confirmation" autocomplete="new-password" required minlength="12" maxlength="64"></label>
            <label>Role
                <select name="role" required>
                    @foreach ($roles as $slug => $name)
                        <option value="{{ $slug }}" @selected(old('role') === $slug)>{{ $name }}</option>
                    @endforeach
                </select>
            </label>
        </div>
        <button class="save">Create account</button>
    </form>
@endsection
