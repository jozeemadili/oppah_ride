@extends('layouts.admin.master')

@section('title', 'Drivers')

@section('content')
<div class="container-fluid">
  <div class="page-header">
    <div class="row">
      <div class="col-sm-6">
        <h3>Drivers</h3>
        <ol class="breadcrumb"><li class="breadcrumb-item"><a href="{{ route('admin.dashboard') }}">{{ config('app.name') }}</a></li><li class="breadcrumb-item active">Drivers</li></ol>
      </div>
    </div>
  </div>
</div>

<div class="container-fluid">
  @include('admin.partials.flash')
  <div class="card">
    <div class="card-header pb-0">
      <ul class="nav nav-tabs border-tab">
        @foreach ([
          'pending' => 'Waiting review', 'incomplete' => 'Still filling in', 'approved' => 'Approved',
          'rejected' => 'Sent back', 'suspended' => 'Suspended',
        ] as $key => $label)
          <li class="nav-item">
            <a class="nav-link {{ $status === $key ? 'active' : '' }}" href="{{ route('admin.drivers.index', ['status' => $key]) }}">
              {{ $label }} <span class="badge badge-light text-dark ms-1">{{ $counts[$key] ?? 0 }}</span>
            </a>
          </li>
        @endforeach
      </ul>
    </div>
    <div class="card-body">
      <form method="get" class="row g-2 mb-3">
        <input type="hidden" name="status" value="{{ $status }}">
        <div class="col-md-4"><input type="search" name="q" value="{{ $search }}" class="form-control" placeholder="Name, phone or plate number"></div>
        <div class="col-auto"><button class="btn btn-primary">Search</button></div>
      </form>
      <div class="table-responsive">
        <table class="table">
          <thead><tr><th>Driver</th><th>Phone</th><th>City</th><th>Vehicle</th><th>Status</th><th>{{ $status === 'pending' ? 'Sent' : 'Updated' }}</th><th></th></tr></thead>
          <tbody>
            @forelse ($drivers as $driver)
              <tr>
                <td><strong>{{ $driver->user->name ?: '(no name yet)' }}</strong></td>
                <td>{{ $driver->user->phone ? \App\Services\Phone::pretty($driver->user->phone) : '' }}</td>
                <td>{{ $driver->zone?->name ?? '-' }}</td>
                <td>
                  @if ($driver->currentVehicle)
                    {{ $driver->currentVehicle->category?->name }} &middot; {{ $driver->currentVehicle->plate_no }}
                  @else - @endif
                </td>
                <td>@include('admin.drivers._status', ['status' => $driver->status])</td>
                <td>{{ $driver->updated_at->diffForHumans() }}</td>
                <td class="text-end"><a class="btn btn-sm btn-outline-primary" href="{{ route('admin.drivers.show', $driver) }}">Open</a></td>
              </tr>
            @empty
              <tr><td colspan="7" class="text-center text-muted py-4">No drivers here.</td></tr>
            @endforelse
          </tbody>
        </table>
      </div>
      {{ $drivers->links('pagination::bootstrap-5') }}
    </div>
  </div>
</div>
@endsection
