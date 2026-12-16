@extends('layouts.admin.master')

@section('title', 'Dashboard')

@section('content')
<div class="container-fluid">
  <div class="page-header">
    <div class="row">
      <div class="col-sm-6">
        <h3>Dashboard</h3>
        <ol class="breadcrumb"><li class="breadcrumb-item">{{ config('app.name') }}</li><li class="breadcrumb-item active">Today</li></ol>
      </div>
    </div>
  </div>
</div>

<div class="container-fluid">
  <div class="row">
    @foreach ([
      ['Trips today', number_format($stats['trips_today']), 'map', 'primary'],
      ['Completed today', number_format($stats['completed_today']), 'check-circle', 'success'],
      ['Fares today (TZS)', number_format($stats['revenue_today']), 'dollar-sign', 'secondary'],
      ['Commission today (TZS)', number_format($stats['commission_today']), 'percent', 'success'],
      ['Trips in progress', number_format($stats['active_trips']), 'navigation', 'info'],
      ['Drivers online', number_format($stats['drivers_online']), 'truck', 'success'],
      ['Drivers waiting approval', number_format($stats['drivers_pending']), 'user-check', 'warning', route('admin.drivers.index', ['status' => 'pending'])],
      ['Riders', number_format($stats['riders']), 'users', 'primary'],
      ['Commission owed by drivers (TZS)', number_format($stats['owed']), 'credit-card', 'danger', in_array(auth()->user()->role, ['super_admin', 'finance'], true) ? route('admin.finance.balances') : null],
    ] as $tile)
    @php
      [$label, $value, $icon, $tone] = $tile;
      $link = $tile[4] ?? null;
    @endphp
    <div class="col-sm-6 col-xl-3">
      <div class="card" @if($link) onclick="location.href='{{ $link }}'" style="cursor:pointer" @endif>
        <div class="card-body">
          <div class="media align-items-center">
            <div class="media-body">
              <p class="mb-1 text-muted">{{ $label }}</p>
              <h4 class="mb-0 f-w-700">{{ $value }}</h4>
            </div>
            <span class="font-{{ $tone }}"><i data-feather="{{ $icon }}"></i></span>
          </div>
        </div>
      </div>
    </div>
    @endforeach
  </div>

  <div class="row">
    <div class="col-xl-8">
      <div class="card">
        <div class="card-header pb-0"><h5>Latest trips</h5></div>
        <div class="card-body">
          <div class="table-responsive">
            <table class="table table-sm">
              <thead><tr><th>Code</th><th>Rider</th><th>Driver</th><th>Type</th><th>Status</th><th class="text-end">Fare (TZS)</th></tr></thead>
              <tbody>
                @forelse ($recentTrips as $trip)
                  <tr>
                    <td><a href="{{ route('admin.trips.show', $trip) }}">{{ $trip->code }}</a></td>
                    <td>{{ $trip->rider?->name }}</td>
                    <td>{{ $trip->driver?->name ?? '-' }}</td>
                    <td>{{ $trip->category?->name }}</td>
                    <td>@include('admin.trips._status', ['status' => $trip->status])</td>
                    <td class="text-end">{{ number_format($trip->final_fare ?? $trip->estimated_fare) }}</td>
                  </tr>
                @empty
                  <tr><td colspan="6" class="text-center text-muted py-4">No trips yet.</td></tr>
                @endforelse
              </tbody>
            </table>
          </div>
        </div>
      </div>
    </div>
    <div class="col-xl-4">
      <div class="card">
        <div class="card-header pb-0"><h5>Vehicle types</h5></div>
        <div class="card-body">
          <ul class="list-group">
            @foreach ($categories as $category)
              <li class="list-group-item d-flex justify-content-between align-items-center">
                <span><strong>{{ $category->name }}</strong><br><small class="text-muted">{{ $category->description }}</small></span>
                <span class="badge {{ $category->active ? 'badge-success' : 'badge-light' }}">{{ $category->seats }} seats</span>
              </li>
            @endforeach
          </ul>
        </div>
      </div>
    </div>
  </div>
</div>
@endsection
