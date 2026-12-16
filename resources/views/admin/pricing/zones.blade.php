@extends('layouts.admin.master')

@section('title', 'Cities & fares')

@section('content')
@include('admin.pricing._header', ['title' => 'Cities & fares'])
<div class="container-fluid">
  @include('admin.partials.flash')
  <div class="row">
    <div class="col-xl-8">
      <div class="card">
        <div class="card-header pb-0"><h5>Cities</h5><p class="mb-0 text-muted">Trips can start and end only inside a city that is on.</p></div>
        <div class="card-body">
          <table class="table align-middle">
            <thead><tr><th>City</th><th>Area</th><th>Fares set</th><th>Status</th><th></th></tr></thead>
            <tbody>
              @forelse ($zones as $zone)
                <tr>
                  <td><strong>{{ $zone->name }}</strong></td>
                  <td>{{ $zone->polygon ? 'Drawn area' : $zone->radius_km.' km around the centre' }}</td>
                  <td>{{ $zone->fare_rules_count }}</td>
                  <td><span class="badge {{ $zone->active ? 'badge-success' : 'badge-light text-dark' }}">{{ $zone->active ? 'On' : 'Off' }}</span></td>
                  <td class="text-end"><a class="btn btn-sm btn-outline-primary" href="{{ route('admin.pricing.zone', $zone) }}">Fares &amp; surge</a></td>
                </tr>
              @empty
                <tr><td colspan="5" class="text-center text-muted">No cities yet.</td></tr>
              @endforelse
            </tbody>
          </table>
        </div>
      </div>
    </div>
    <div class="col-xl-4">
      <div class="card">
        <div class="card-header pb-0"><h5>Add a city</h5></div>
        <div class="card-body">
          <form method="post" action="{{ route('admin.pricing.zones.store') }}">
            @csrf
            <div class="mb-2"><label class="form-label">Name</label><input name="name" class="form-control" required value="{{ old('name') }}" placeholder="e.g. Arusha"></div>
            <div class="row g-2 mb-2">
              <div class="col"><label class="form-label">Centre latitude</label><input name="center_lat" class="form-control" required value="{{ old('center_lat') }}" placeholder="-3.3869"></div>
              <div class="col"><label class="form-label">Centre longitude</label><input name="center_lng" class="form-control" required value="{{ old('center_lng') }}" placeholder="36.6830"></div>
            </div>
            <div class="mb-3"><label class="form-label">Radius (km)</label><input name="radius_km" type="number" min="2" max="150" class="form-control" required value="{{ old('radius_km', 20) }}"></div>
            <p class="small text-muted">Tip: in Google Maps, right-click the city centre to copy its latitude and longitude. The new city starts switched off.</p>
            <button class="btn btn-primary w-100">Add city</button>
          </form>
        </div>
      </div>
    </div>
  </div>
</div>
@endsection
