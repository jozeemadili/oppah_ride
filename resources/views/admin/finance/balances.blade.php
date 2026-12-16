@extends('layouts.admin.master')

@section('title', 'Driver balances')

@section('content')
@include('admin.finance._header', ['title' => 'Driver balances'])
<div class="container-fluid">
  @include('admin.partials.flash')
  <div class="row">
    @foreach ([
      ['Drivers owe Oppah', $totals['owed_to_oppah'], 'text-danger'],
      ['Oppah owes drivers', $totals['owed_to_drivers'], 'text-success'],
      ['Paid this month', $totals['paid_this_month'], 'text-primary'],
    ] as [$label, $value, $class])
      <div class="col-md-4">
        <div class="card"><div class="card-body">
          <span class="text-muted">{{ $label }}</span>
          <h4 class="mb-0 mt-1 {{ $class }}">TZS {{ number_format($value) }}</h4>
        </div></div>
      </div>
    @endforeach
  </div>

  <div class="card">
    <div class="card-header pb-0">
      <p class="text-muted mb-2">Cash only: riders pay drivers, drivers owe Oppah the commission. At TZS {{ number_format($limit) }} owed a driver gets no new trips until they pay.</p>
      <ul class="nav nav-tabs border-tab">
        @foreach (\App\Http\Controllers\Admin\FinanceController::TABS as $key => $label)
          <li class="nav-item">
            <a class="nav-link {{ $tab === $key ? 'active' : '' }}" href="{{ route('admin.finance.balances', ['tab' => $key]) }}">
              {{ $label }} <span class="badge badge-light text-dark ms-1">{{ $counts[$key] }}</span>
            </a>
          </li>
        @endforeach
      </ul>
    </div>
    <div class="card-body">
      <form method="get" class="row g-2 mb-3">
        <input type="hidden" name="tab" value="{{ $tab }}">
        <div class="col-md-4"><input type="search" name="q" value="{{ $search }}" class="form-control" placeholder="Driver name or phone"></div>
        <div class="col-auto"><button class="btn btn-primary">Search</button></div>
      </form>
      <div class="table-responsive">
        <table class="table">
          <thead><tr><th>Driver</th><th>Phone</th><th>Vehicle</th><th class="text-end">Balance (TZS)</th><th></th></tr></thead>
          <tbody>
            @forelse ($drivers as $driver)
              <tr>
                <td><strong>{{ $driver->user->name }}</strong>
                  @if ($driver->balance <= -$limit)<span class="badge badge-danger ms-1">blocked</span>@endif
                  @if ($driver->status === 'suspended')<span class="badge badge-dark ms-1">suspended</span>@endif
                </td>
                <td>{{ \App\Services\Phone::pretty($driver->user->phone) }}</td>
                <td>{{ $driver->currentVehicle?->plate_no }}</td>
                <td class="text-end">@include('admin.finance._money', ['value' => $driver->balance])</td>
                <td class="text-end"><a class="btn btn-sm btn-outline-primary" href="{{ route('admin.finance.driver', $driver) }}">Open</a></td>
              </tr>
            @empty
              <tr><td colspan="5" class="text-center text-muted py-4">Nobody here.</td></tr>
            @endforelse
          </tbody>
        </table>
      </div>
      {{ $drivers->links('pagination::bootstrap-5') }}
    </div>
  </div>
</div>
@endsection
