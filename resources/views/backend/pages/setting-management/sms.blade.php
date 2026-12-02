@extends('backend.index')
@section('page_title', 'SMS')

@section('content')
  @if (session('status'))
    <div class="alert alert-success">{{ session('status') }}</div>
  @endif
  @if (session('error'))
    <div class="alert alert-danger">{{ session('error') }}</div>
  @endif

  <div class="row g-3 mb-3">
    <div class="col-md-3">
      <div class="card h-100"><div class="card-body">
        <div class="text-muted small">Gateway</div>
        <div class="fs-5 fw-semibold">
          @if ($live)<span class="text-success">Kapu (key set)</span>@else<span class="text-warning">Log only (no key)</span>@endif
        </div>
        <div class="small text-muted">Sender name: {{ $senderId }}</div>
      </div></div>
    </div>
    <div class="col-md-3">
      <div class="card h-100"><div class="card-body">
        <div class="text-muted small">SMS balance</div>
        @if ($balance === null)
          <div class="fs-5 fw-semibold text-muted">Not available</div>
          <div class="small text-muted">{{ $live ? 'The gateway could not be reached.' : 'Set the API key to read it.' }}</div>
        @else
          <div class="fs-5 fw-semibold {{ $balance < $lowBalance ? 'text-danger' : '' }}">{{ number_format($balance) }}</div>
          @if ($balance < $lowBalance)<div class="small text-danger">Low: top it up so codes keep arriving.</div>@endif
        @endif
      </div></div>
    </div>
    <div class="col-md-3">
      <div class="card h-100"><div class="card-body">
        <div class="text-muted small">Waiting in the queue</div>
        <div class="fs-5 fw-semibold {{ $waiting ? 'text-warning' : '' }}">{{ $waiting ?? 'n/a' }}</div>
        <div class="small text-muted">
          @if ($waiting) Jobs not yet picked up: the queue worker may not be running. @else Queue: {{ $queue }}. @endif
        </div>
      </div></div>
    </div>
    <div class="col-md-3">
      <div class="card h-100"><div class="card-body">
        <div class="text-muted small">Failed jobs</div>
        <div class="fs-5 fw-semibold {{ $failed ? 'text-danger' : '' }}">{{ $failed ?? 'n/a' }}</div>
        <div class="small text-muted">See them with <code>php artisan queue:failed</code>.</div>
      </div></div>
    </div>
  </div>

  <div class="card mb-3">
    <div class="card-header"><h3 class="card-title mb-0">Send a test message</h3></div>
    <div class="card-body">
      <p class="text-muted small mb-3">
        Sends one <strong>real</strong> SMS straight through the gateway, without the queue, and shows what the gateway answered. It costs one SMS.
        If this works but verification codes do not arrive, the queue worker is not running.
      </p>
      <form method="POST" action="{{ route('sms.test') }}" class="row g-3">
        @csrf
        <div class="col-md-3">
          <label class="form-label" for="phone_number">Phone number <span class="text-danger" title="Required">*</span></label>
          <input id="phone_number" name="phone_number" type="tel" value="{{ old('phone_number') }}" class="form-control @error('phone_number') is-invalid @enderror" placeholder="0712345678" required>
          @error('phone_number')<div class="invalid-feedback">{{ $message }}</div>@enderror
        </div>
        <div class="col-md-7">
          <label class="form-label" for="message">Message <span class="text-danger" title="Required">*</span></label>
          <input id="message" name="message" type="text" maxlength="160" value="{{ old('message', 'Test message from '.config('app.name').'. Your SMS gateway works.') }}" class="form-control @error('message') is-invalid @enderror" required>
          @error('message')<div class="invalid-feedback">{{ $message }}</div>@enderror
        </div>
        <div class="col-md-2 d-flex align-items-end">
          <button type="submit" class="btn btn-primary w-100"><i class="bi bi-send"></i> Send test</button>
        </div>
      </form>
    </div>
  </div>

  <div class="card">
    <div class="card-header d-flex justify-content-between align-items-center">
      <h3 class="card-title mb-0">Latest messages</h3>
      <form method="POST" action="{{ route('sms.refresh') }}">
        @csrf
        <button type="submit" class="btn btn-outline-secondary btn-sm"><i class="bi bi-arrow-repeat"></i> Refresh delivery status</button>
      </form>
    </div>
    <div class="table-responsive">
      <table class="table table-hover align-middle mb-0">
        <thead>
          <tr><th>Sent</th><th>To</th><th>Purpose</th><th>Status</th><th>Gateway ID</th><th>Problem</th></tr>
        </thead>
        <tbody>
          @forelse ($messages as $message)
            <tr>
              <td>{{ $message->created_at->format('d M H:i') }}</td>
              <td>{{ $message->recipient }}</td>
              <td>{{ str_replace('_', ' ', $message->purpose) }}</td>
              <td>
                <span class="badge text-bg-{{ ['delivered' => 'success', 'failed' => 'danger'][$message->status] ?? 'secondary' }}">{{ $message->status }}</span>
                @if ($message->status === 'queued' && $message->provider_message_id === null)
                  <div class="small text-warning">not sent yet</div>
                @endif
              </td>
              <td class="small">{{ $message->provider_message_id ?? '–' }}</td>
              <td class="small">{{ $message->failure_code ? $message->failure_code.': '.$message->failure_reason : '' }}</td>
            </tr>
          @empty
            <tr><td colspan="6" class="text-center text-muted py-4">No messages yet.</td></tr>
          @endforelse
        </tbody>
      </table>
    </div>
  </div>
@endsection
