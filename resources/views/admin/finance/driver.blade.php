@extends('layouts.admin.master')

@section('title', "Balance: {$driver->user->name}")

@section('content')
@include('admin.finance._header', ['title' => $driver->user->name])
@php $canPay = in_array(auth()->user()->role, ['super_admin', 'finance'], true); @endphp
<div class="container-fluid">
  @include('admin.partials.flash')
  @if ($errors->any())<div class="alert alert-danger">{{ $errors->first() }}</div>@endif
  <div class="row">
    <div class="col-xl-4">
      <div class="card">
        <div class="card-body">
          <span class="text-muted">Balance</span>
          <h3 class="mt-1 mb-1">TZS @include('admin.finance._money', ['value' => $driver->balance])</h3>
          <p class="mb-2 text-muted">
            @if ($driver->balance < 0) Owes Oppah. @elseif ($driver->balance > 0) Oppah owes this driver. @else Settled. @endif
            @if ($driver->balance <= -$limit)<br><span class="badge badge-danger">Blocked: no trips until the debt is below TZS {{ number_format($limit) }}</span>@endif
          </p>
          <p class="mb-0">{{ \App\Services\Phone::pretty($driver->user->phone) }} &middot; {{ $driver->currentVehicle?->category?->name }} {{ $driver->currentVehicle?->plate_no }}
            &middot; <a href="{{ route('admin.drivers.show', $driver) }}">Driver profile</a></p>
        </div>
      </div>

      @if ($canPay)
        <div class="card">
          <div class="card-header pb-0"><h5>Record a payment from the driver</h5></div>
          <div class="card-body">
            <form method="post" action="{{ route('admin.finance.payment', $driver) }}">
              @csrf
              <div class="mb-2"><label class="form-label">Amount (TZS)</label>
                <input type="number" name="amount" class="form-control" min="100" step="1" required value="{{ old('amount', max(0, -$driver->balance) ?: '') }}"></div>
              <div class="mb-2"><label class="form-label">How</label>
                <select name="method" class="form-select">@foreach ($methods as $k => $label)<option value="{{ $k }}" @selected(old('method') === $k)>{{ $label }}</option>@endforeach</select></div>
              <div class="mb-2"><label class="form-label">Reference (transaction ID)</label>
                <input name="reference" class="form-control" maxlength="60" value="{{ old('reference') }}" placeholder="Required except for cash at the office"></div>
              <div class="mb-3"><label class="form-label">Note</label><input name="note" class="form-control" maxlength="250"></div>
              <button class="btn btn-primary">Record payment</button>
            </form>
          </div>
        </div>

        @if ($driver->balance > 0)
          <div class="card">
            <div class="card-header pb-0"><h5>Pay the driver</h5></div>
            <div class="card-body">
              <form method="post" action="{{ route('admin.finance.payout', $driver) }}" class="row g-2">
                @csrf
                <div class="col-6"><input type="number" name="amount" class="form-control" min="100" max="{{ $driver->balance }}" value="{{ $driver->balance }}" required></div>
                <div class="col-6"><select name="method" class="form-select">@foreach ($methods as $k => $label)<option value="{{ $k }}">{{ $label }}</option>@endforeach</select></div>
                <div class="col-12"><input name="reference" class="form-control" maxlength="60" placeholder="Reference (optional)"></div>
                <div class="col-12"><button class="btn btn-outline-success">Record payout</button></div>
              </form>
            </div>
          </div>
        @endif

        @if (auth()->user()->role === 'super_admin')
          <div class="card">
            <div class="card-header pb-0"><h5>Correction</h5></div>
            <div class="card-body">
              <form method="post" action="{{ route('admin.finance.adjustment', $driver) }}" onsubmit="return confirm('Record this correction?')">
                @csrf
                <input type="number" name="amount" class="form-control mb-2" required placeholder="+ gives to the driver, − takes from them">
                <input name="note" class="form-control mb-2" required minlength="5" maxlength="250" placeholder="Reason (kept with the record)">
                <button class="btn btn-outline-danger">Record correction</button>
              </form>
            </div>
          </div>
        @endif
      @endif
    </div>

    <div class="col-xl-8">
      <div class="card">
        <div class="card-header pb-0"><h5>History</h5></div>
        <div class="card-body">
          <div class="table-responsive">
            <table class="table table-sm">
              <thead><tr><th>Date</th><th>What</th><th>Trip / reference</th><th class="text-end">Amount</th><th class="text-end">Balance</th></tr></thead>
              <tbody>
                @forelse ($entries as $e)
                  <tr>
                    <td><small>{{ $e->created_at->format('d M Y H:i') }}</small></td>
                    <td>{{ $types[$e->type] ?? $e->type }}
                      @if ($e->method)<br><small class="text-muted">{{ $methods[$e->method] ?? $e->method }}</small>@endif
                      @if ($e->note)<br><small class="text-muted">{{ $e->note }}</small>@endif
                      @if ($e->recorder)<br><small class="text-muted">by {{ $e->recorder->name }}</small>@endif
                    </td>
                    <td>@if ($e->trip)<a href="{{ route('admin.trips.show', $e->trip_id) }}">{{ $e->trip->code }}</a>@endif {{ $e->reference }}</td>
                    <td class="text-end">@include('admin.finance._money', ['value' => $e->amount])</td>
                    <td class="text-end">@include('admin.finance._money', ['value' => $e->balance_after])</td>
                  </tr>
                @empty
                  <tr><td colspan="5" class="text-center text-muted py-4">Nothing yet.</td></tr>
                @endforelse
              </tbody>
            </table>
          </div>
          {{ $entries->links('pagination::bootstrap-5') }}
        </div>
      </div>
    </div>
  </div>
</div>
@endsection
