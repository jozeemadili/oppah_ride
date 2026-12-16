@extends('layouts.admin.master')

@section('title', "Trip {$trip->code}")

@section('content')
<div class="container-fluid">
  <div class="page-header">
    <div class="row">
      <div class="col-sm-8">
        <h3>Trip {{ $trip->code }} @include('admin.trips._status', ['status' => $trip->status])</h3>
        <ol class="breadcrumb">
          <li class="breadcrumb-item"><a href="{{ route('admin.dashboard') }}">{{ config('app.name') }}</a></li>
          <li class="breadcrumb-item"><a href="{{ route('admin.trips.index') }}">Trips</a></li>
          <li class="breadcrumb-item active">{{ $trip->code }}</li>
        </ol>
      </div>
    </div>
  </div>
</div>

<div class="container-fluid">
  @include('admin.partials.flash')
  @if ($errors->any())<div class="alert alert-danger">{{ $errors->first() }}</div>@endif
  <div class="row">
    <div class="col-xl-7">
      <div class="card"><div class="card-body p-0"><div id="trip-map" style="height: 420px"></div></div></div>
      <div class="card">
        <div class="card-header pb-0"><h5>What happened</h5></div>
        <div class="card-body">
          <ul class="list-unstyled mb-0">
            @foreach ([
              'created_at' => 'Requested', 'assigned_at' => 'Driver accepted', 'arrived_at' => 'Driver arrived',
              'started_at' => 'Trip started', 'completed_at' => 'Completed', 'cancelled_at' => 'Cancelled',
            ] as $field => $label)
              @if ($trip->$field)
                <li class="mb-2"><strong>{{ $trip->$field->format('d M Y H:i:s') }}</strong> &middot; {{ $label }}
                  @if ($field === 'cancelled_at') by {{ $trip->cancelled_by }}{{ $trip->cancel_reason ? ": {$trip->cancel_reason}" : '' }}@endif
                </li>
              @endif
            @endforeach
          </ul>
          @if ($trip->offers->isNotEmpty())
            <h6 class="mt-4">Drivers asked</h6>
            <table class="table table-sm">
              <thead><tr><th>Driver</th><th>Distance to pickup</th><th>Answer</th><th>Sent</th></tr></thead>
              <tbody>
                @foreach ($trip->offers as $offer)
                  <tr>
                    <td>{{ $offer->driver?->name }}</td>
                    <td>{{ $offer->distance_m !== null ? number_format($offer->distance_m / 1000, 1).' km' : '-' }}</td>
                    <td>{{ $offer->status }}</td>
                    <td>{{ $offer->created_at->format('H:i:s') }}</td>
                  </tr>
                @endforeach
              </tbody>
            </table>
          @endif
        </div>
      </div>
    </div>

    <div class="col-xl-5">
      <div class="card">
        <div class="card-header pb-0"><h5>Trip</h5></div>
        <div class="card-body">
          <dl class="row mb-0">
            <dt class="col-5">From</dt><dd class="col-7">{{ $trip->pickup_address }}</dd>
            @foreach ($trip->stops as $stop)
              <dt class="col-5">Stop {{ $stop->position }}</dt><dd class="col-7">{{ $stop->address }} @if ($stop->reached_at)<small class="text-muted">({{ $stop->reached_at->format('H:i') }})</small>@endif</dd>
            @endforeach
            <dt class="col-5">To</dt><dd class="col-7">{{ $trip->dropoff_address }} @if ($trip->destination_changes)<span class="badge badge-light text-dark">changed {{ $trip->destination_changes }}&times;</span>@endif</dd>
            <dt class="col-5">City / type</dt><dd class="col-7">{{ $trip->zone?->name }} &middot; {{ $trip->category?->name }}</dd>
            <dt class="col-5">Distance</dt><dd class="col-7">{{ number_format(($trip->distance_m ?? $trip->estimated_distance_m) / 1000, 1) }} km</dd>
            <dt class="col-5">Fare</dt><dd class="col-7">TZS {{ number_format($trip->final_fare ?? $trip->estimated_fare) }} @if ($trip->surge_multiplier > 1)<span class="badge badge-warning">surge &times;{{ $trip->surge_multiplier }}</span>@endif</dd>
            <dt class="col-5">Payment</dt><dd class="col-7">{{ ucfirst($trip->payment_method) }} &middot; {{ str_replace('_', ' ', $trip->payment_status) }}</dd>
            @if ($trip->commission !== null)<dt class="col-5">Commission</dt><dd class="col-7">TZS {{ number_format($trip->commission) }}</dd>@endif
            @if ($trip->cancellation_fee)<dt class="col-5">Cancellation fee</dt><dd class="col-7">TZS {{ number_format($trip->cancellation_fee) }}</dd>@endif
          </dl>
          @if ($trip->status === 'completed')
            <a class="btn btn-outline-primary btn-sm mt-3" href="{{ route('admin.trips.receipt', $trip) }}"><i data-feather="download"></i> Receipt (PDF)</a>
          @endif
        </div>
      </div>
      <div class="card">
        <div class="card-header pb-0"><h5>People</h5></div>
        <div class="card-body">
          <p class="mb-1"><strong>Rider:</strong> {{ $trip->rider?->name }} &middot; {{ $trip->rider?->phone ? \App\Services\Phone::pretty($trip->rider->phone) : '' }}
            &middot; &#9733; {{ number_format($trip->rider?->riderProfile?->rating ?? 5, 1) }}</p>
          @if ($trip->driver)
            <p class="mb-1"><strong>Driver:</strong> <a href="{{ route('admin.drivers.show', $trip->driver->driverProfile) }}">{{ $trip->driver->name }}</a>
              &middot; {{ \App\Services\Phone::pretty($trip->driver->phone) }} &middot; &#9733; {{ number_format($trip->driver->driverProfile?->rating ?? 5, 1) }}</p>
            <p class="mb-1"><strong>Vehicle:</strong> {{ $trip->vehicle?->plate_no }} {{ $trip->vehicle?->make }} {{ $trip->vehicle?->model }} {{ $trip->vehicle?->colour }}</p>
          @endif
          @foreach ($trip->ratings as $rating)
            <p class="mb-1 text-muted">{{ $rating->from_user_id === $trip->rider_id ? 'Rider' : 'Driver' }} gave {{ str_repeat('★', $rating->stars) }}{{ $rating->comment ? " — {$rating->comment}" : '' }}</p>
          @endforeach
        </div>
      </div>
      @if ($trip->messages->isNotEmpty())
        <div class="card">
          <div class="card-header pb-0"><h5>Chat</h5></div>
          <div class="card-body">
            @foreach ($trip->messages as $m)
              <p class="mb-2"><small class="text-muted">{{ $m->created_at->format('H:i') }}</small>
                <strong>{{ $m->from_user_id === $trip->rider_id ? 'Rider' : 'Driver' }}:</strong> {{ $m->body }}</p>
            @endforeach
          </div>
        </div>
      @endif
      @if (in_array($trip->status, \App\Models\Trip::ACTIVE, true) && in_array(auth()->user()->role, ['super_admin', 'operations', 'support'], true))
        <div class="card">
          <div class="card-header pb-0"><h5>Cancel this trip</h5></div>
          <div class="card-body">
            <form method="post" action="{{ route('admin.trips.cancel', $trip) }}" onsubmit="return confirm('Cancel trip {{ $trip->code }}? The rider and driver will be told.')">
              @csrf
              <textarea name="reason" class="form-control mb-2" rows="2" required minlength="5" placeholder="Reason (kept with the trip)"></textarea>
              <button class="btn btn-danger">Cancel trip</button>
            </form>
          </div>
        </div>
      @endif
    </div>
  </div>
</div>

@include('admin.trips._leaflet')
@push('scripts')
<script>
  document.addEventListener('DOMContentLoaded', function () {
    const pickup = [{{ (float) $trip->pickup_lat }}, {{ (float) $trip->pickup_lng }}];
    const dropoff = [{{ (float) $trip->dropoff_lat }}, {{ (float) $trip->dropoff_lng }}];
    const map = oppahMap('trip-map', pickup);
    const route = @json($trip->route_polyline ?? []);
    const trail = @json($trail);
    L.marker(pickup, { icon: oppahDot('#1E7A4C', 16) }).addTo(map).bindTooltip('Pickup');
    L.marker(dropoff, { icon: oppahDot('#D64545', 16) }).addTo(map).bindTooltip('Destination');
    @json($stopPoints).forEach((p, i) => L.marker(p, { icon: oppahDot('#f59e0b', 14) }).addTo(map).bindTooltip('Stop ' + (i + 1)));
    const layers = [L.polyline(route.length ? route : [pickup, dropoff], { color: '#1E7A4C', weight: 4, opacity: .6 }).addTo(map)];
    if (trail.length) layers.push(L.polyline(trail, { color: '#1d4ed8', weight: 3, dashArray: '4 6' }).addTo(map).bindTooltip('Driver path'));
    map.fitBounds(L.featureGroup(layers).getBounds(), { padding: [30, 30] });
  });
</script>
@endpush
@endsection
