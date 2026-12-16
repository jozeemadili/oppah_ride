@extends('layouts.admin.master')

@section('title', 'Trips')

@section('content')
<div class="container-fluid">
  <div class="page-header">
    <div class="row">
      <div class="col-sm-6">
        <h3>Trips</h3>
        <ol class="breadcrumb"><li class="breadcrumb-item"><a href="{{ route('admin.dashboard') }}">{{ config('app.name') }}</a></li><li class="breadcrumb-item active">Trips</li></ol>
      </div>
      <div class="col-sm-6 text-sm-end"><a class="btn btn-primary" href="{{ route('admin.trips.map') }}"><i data-feather="map"></i> Live map</a></div>
    </div>
  </div>
</div>

<div class="container-fluid">
  @include('admin.partials.flash')
  <div class="card">
    <div class="card-header pb-0">
      <ul class="nav nav-tabs border-tab">
        @foreach (\App\Http\Controllers\Admin\TripsController::TABS as $key => [$label])
          <li class="nav-item">
            <a class="nav-link {{ $tab === $key ? 'active' : '' }}" href="{{ route('admin.trips.index', ['tab' => $key]) }}">
              {{ $label }} <span class="badge badge-light text-dark ms-1">{{ $counts[$key] }}</span>
            </a>
          </li>
        @endforeach
      </ul>
    </div>
    <div class="card-body">
      <form method="get" class="row g-2 mb-3">
        <input type="hidden" name="tab" value="{{ $tab }}">
        <div class="col-md-4"><input type="search" name="q" value="{{ $search }}" class="form-control" placeholder="Trip code, rider or driver name / phone"></div>
        <div class="col-auto"><button class="btn btn-primary">Search</button></div>
      </form>
      <div class="table-responsive">
        <table class="table">
          <thead><tr><th>Trip</th><th>Rider</th><th>Driver</th><th>Type</th><th>From &rarr; To</th><th>Status</th><th class="text-end">Fare (TZS)</th><th>When</th></tr></thead>
          <tbody>
            @forelse ($trips as $trip)
              <tr>
                <td><a href="{{ route('admin.trips.show', $trip) }}"><strong>{{ $trip->code }}</strong></a></td>
                <td>{{ $trip->rider?->name }}<br><small class="text-muted">{{ $trip->rider?->phone ? \App\Services\Phone::pretty($trip->rider->phone) : '' }}</small></td>
                <td>{{ $trip->driver?->name ?? '-' }}<br><small class="text-muted">{{ $trip->vehicle?->plate_no }}</small></td>
                <td>{{ $trip->category?->name }}</td>
                <td><small>{{ \Illuminate\Support\Str::limit($trip->pickup_address, 30) }}<br>&rarr; {{ \Illuminate\Support\Str::limit($trip->dropoff_address, 30) }}</small></td>
                <td>@include('admin.trips._status', ['status' => $trip->status])</td>
                <td class="text-end">{{ number_format($trip->final_fare ?? $trip->estimated_fare) }}</td>
                <td><small>{{ $trip->created_at->format('d M H:i') }}</small></td>
              </tr>
            @empty
              <tr><td colspan="8" class="text-center text-muted py-4">No trips here.</td></tr>
            @endforelse
          </tbody>
        </table>
      </div>
      {{ $trips->links('pagination::bootstrap-5') }}
    </div>
  </div>
</div>
@if ($tab === 'live')
  @push('scripts')<script>setTimeout(() => location.reload(), 15000);</script>@endpush
@endif
@endsection
