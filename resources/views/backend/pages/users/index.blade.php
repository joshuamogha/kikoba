@extends('backend.index')
@section('page_title', 'Users')

@section('content')
  @if (session('status'))
    <div class="alert alert-success">{{ session('status') }}</div>
  @endif
  @if (session('error'))
    <div class="alert alert-danger">{{ session('error') }}</div>
  @endif
  <div class="card">
    <div class="card-header d-flex flex-wrap align-items-center justify-content-between gap-2">
      <h3 class="card-title mb-0">All users <span class="badge text-bg-secondary">{{ $users->total() }}</span></h3>
      <form method="GET" action="{{ route('users.index') }}" class="d-flex gap-2">
        <input type="search" name="q" value="{{ $search }}" class="form-control form-control-sm" placeholder="Search name, phone or email">
        <button class="btn btn-primary" type="submit"><i class="bi bi-search"></i></button>
        @if ($search !== '')
          <a href="{{ route('users.index') }}" class="btn btn-outline-secondary">Clear</a>
        @endif
      </form>
    </div>
    <div class="card-body p-0">
      <div class="table-responsive">
        <table class="table table-hover align-middle mb-0">
          <thead>
            <tr>
              <th>Name</th>
              <th>Phone</th>
              <th>Email</th>
              <th class="text-center">Groups</th>
              <th>Status</th>
              <th>Last sign in</th>
              <th>Action</th>
            </tr>
          </thead>
          <tbody>
            @forelse ($users as $user)
              <tr>
                <td>
                  <span class="d-inline-flex align-items-center justify-content-center rounded-circle text-bg-primary fw-semibold me-2" style="width: 32px; height: 32px; font-size: 12px;">{{ $user->initials() }}</span>
                  {{ $user->name }}
                </td>
                <td>{{ $user->phone_number }}</td>
                <td>
                  {{ $user->email }}
                  @if ($user->email_verified_at)
                    <i class="bi bi-patch-check-fill text-success" title="Email verified"></i>
                  @else
                    <i class="bi bi-exclamation-circle text-warning" title="Email not verified"></i>
                  @endif
                </td>
                <td class="text-center">{{ $user->group_members_count }}</td>
                <td>
                  <span class="badge text-bg-{{ $user->canSignIn() ? 'success' : 'secondary' }}">{{ $user->canSignIn() ? 'Active' : 'Inactive' }}</span>
                </td>
                <td>{{ $user->last_login_at?->diffForHumans() ?? 'Never' }}</td>
                <td>
                  @if ($user->email !== null && ! $user->hasVerifiedEmail())
                    <div class="d-flex flex-wrap gap-1">
                    <form method="POST" action="{{ route('users.resend-verification', $user) }}">
                      @csrf
                      <button type="submit" class="btn btn-outline-secondary btn-sm"><i class="bi bi-envelope-arrow-up"></i> Resend link</button>
                    </form>
                    <form method="POST" action="{{ route('users.verify-email', $user) }}" onsubmit="return confirm('Mark the email of {{ e($user->name) }} as verified? Only do this once you have confirmed it belongs to them: password reset links are sent to a verified email.')">
                      @csrf
                      @method('PATCH')
                      <button type="submit" class="btn btn-outline-success btn-sm"><i class="bi bi-patch-check"></i> Verify email</button>
                    </form>
                    </div>
                  @endif
                </td>
              </tr>
            @empty
              <tr><td colspan="7" class="text-center text-muted py-4">No users found.</td></tr>
            @endforelse
          </tbody>
        </table>
      </div>
    </div>
    @if ($users->hasPages())
      <div class="card-footer">{{ $users->links() }}</div>
    @endif
  </div>
@endsection
