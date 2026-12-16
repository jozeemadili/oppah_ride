@extends('layouts.admin.master')

@section('title', $zone->name.' fares')

@section('content')
@include('admin.pricing._header', ['title' => $zone->name, 'crumb' => '<a href="'.route('admin.pricing.zones').'">Cities</a>'])
<div class="container-fluid">
  @include('admin.partials.flash')

  <div class="card">
    <div class="card-header pb-0">
      <h5>Fares in {{ $zone->name }} (TZS)</h5>
      <p class="mb-0 text-muted">Price = base + per km + per minute, at least the minimum, times surge, rounded up to {{ config('ride.fares.round_to') }}. Riders see it before they request.</p>
    </div>
    <div class="card-body">
      <form method="post" action="{{ route('admin.pricing.fares.update', $zone) }}" id="faresForm">
        @csrf
        <div class="table-responsive">
          <table class="table align-middle">
            <thead><tr><th>Type</th><th>Base</th><th>Per km</th><th>Per minute</th><th>Minimum</th><th>Cancel fee</th><th>Commission %</th><th>On</th><th class="text-end">Example trip</th></tr></thead>
            <tbody>
              @foreach ($categories as $category)
                @php($f = $fares->get($category->id))
                <tr data-row>
                  <td><strong>{{ $category->name }}</strong>@unless($category->active)<br><small class="text-muted">type is off</small>@endunless</td>
                  @foreach (['base_fare', 'per_km', 'per_minute', 'minimum_fare', 'cancellation_fee'] as $field)
                    <td><input type="number" min="0" step="1" class="form-control form-control-sm" style="min-width:90px" data-{{ $field }}
                      name="fares[{{ $category->id }}][{{ $field }}]" value="{{ old("fares.{$category->id}.{$field}", $f?->$field ?? 0) }}" required></td>
                  @endforeach
                  <td><input type="number" min="0" max="50" step="0.5" class="form-control form-control-sm" style="min-width:80px"
                    name="fares[{{ $category->id }}][commission_pct]" value="{{ old("fares.{$category->id}.commission_pct", $f?->commission_pct ?? 15) }}" required></td>
                  <td><input type="checkbox" class="form-check-input" value="1" name="fares[{{ $category->id }}][active]" @checked($f ? $f->active : false)></td>
                  <td class="text-end text-nowrap" data-example>-</td>
                </tr>
              @endforeach
            </tbody>
          </table>
        </div>
        <div class="d-flex flex-wrap align-items-center gap-2">
          <button class="btn btn-primary">Save fares</button>
          <span class="ms-auto small text-muted">Example trip:
            <input type="number" id="exKm" value="8" min="0" step="0.5" style="width:70px" class="form-control form-control-sm d-inline-block"> km,
            <input type="number" id="exMin" value="20" min="0" style="width:70px" class="form-control form-control-sm d-inline-block"> minutes
          </span>
        </div>
      </form>
    </div>
  </div>

  <div class="row">
    <div class="col-xl-7">
      <div class="card">
        <div class="card-header pb-0"><h5>Surge</h5><p class="mb-0 text-muted">Raise prices for a while when there are too few drivers (rain, events, rush hour).</p></div>
        <div class="card-body">
          <table class="table table-sm">
            <thead><tr><th>Types</th><th>Multiplier</th><th>From</th><th>Until</th><th></th></tr></thead>
            <tbody>
              @forelse ($surges as $surge)
                @php($running = $surge->starts_at->isPast() && $surge->ends_at->isFuture())
                <tr class="{{ $running ? '' : 'text-muted' }}">
                  <td>{{ $surge->vehicle_category_id ? $categories->firstWhere('id', $surge->vehicle_category_id)?->name : 'All types' }}</td>
                  <td><strong>x{{ rtrim(rtrim(number_format($surge->multiplier, 2), '0'), '.') }}</strong></td>
                  <td>{{ $surge->starts_at->format('d M H:i') }}</td>
                  <td>{{ $surge->ends_at->format('d M H:i') }}</td>
                  <td class="text-end">
                    @if ($running)
                      <form method="post" action="{{ route('admin.pricing.surge.end', $surge) }}">@csrf<button class="btn btn-xs btn-outline-danger">End now</button></form>
                    @else <small>ended</small> @endif
                  </td>
                </tr>
              @empty
                <tr><td colspan="5" class="text-muted">No surge in the last day.</td></tr>
              @endforelse
            </tbody>
          </table>
          <form method="post" action="{{ route('admin.pricing.surge.store', $zone) }}" class="row g-2 align-items-end mt-2">
            @csrf
            <div class="col-md-4"><label class="form-label small">Types</label>
              <select name="vehicle_category_id" class="form-select form-select-sm"><option value="">All types</option>
                @foreach ($categories as $c)<option value="{{ $c->id }}">{{ $c->name }}</option>@endforeach
              </select></div>
            <div class="col-md-3"><label class="form-label small">Multiplier</label><input name="multiplier" type="number" step="0.1" min="1.1" max="3" value="1.3" class="form-control form-control-sm" required></div>
            <div class="col-md-3"><label class="form-label small">For (minutes)</label><input name="minutes" type="number" min="10" max="720" value="60" class="form-control form-control-sm" required></div>
            <div class="col-md-2"><button class="btn btn-sm btn-warning w-100">Start</button></div>
          </form>
        </div>
      </div>
    </div>
    <div class="col-xl-5">
      <div class="card">
        <div class="card-header pb-0"><h5>City area</h5></div>
        <div class="card-body">
          <form method="post" action="{{ route('admin.pricing.zone.update', $zone) }}">
            @csrf
            <div class="mb-2"><label class="form-label">Name</label><input name="name" class="form-control" value="{{ $zone->name }}" required></div>
            <div class="row g-2 mb-2">
              <div class="col"><label class="form-label">Centre latitude</label><input name="center_lat" class="form-control" value="{{ $zone->center_lat }}" required></div>
              <div class="col"><label class="form-label">Centre longitude</label><input name="center_lng" class="form-control" value="{{ $zone->center_lng }}" required></div>
            </div>
            <div class="mb-2"><label class="form-label">Radius (km)</label><input name="radius_km" type="number" min="2" max="150" class="form-control" value="{{ $zone->radius_km }}" required></div>
            <div class="form-check mb-3"><input class="form-check-input" type="checkbox" name="active" value="1" id="zoneActive" @checked($zone->active)><label class="form-check-label" for="zoneActive">City is on (riders can book here)</label></div>
            <button class="btn btn-primary">Save city</button>
          </form>
        </div>
      </div>
    </div>
  </div>
</div>

@push('scripts')
<script>
  // Same formula as App\Services\FareService (without surge).
  (function () {
    var step = {{ (int) config('ride.fares.round_to') }};
    function n(el) { return parseFloat(el && el.value) || 0; }
    function update() {
      var km = n(document.getElementById('exKm')), min = n(document.getElementById('exMin'));
      document.querySelectorAll('[data-row]').forEach(function (row) {
        var q = function (f) { return n(row.querySelector('[data-' + f + ']')); };
        var fare = Math.max(q('base_fare') + q('per_km') * km + q('per_minute') * min, q('minimum_fare'));
        row.querySelector('[data-example]').textContent = 'TZS ' + (Math.ceil(fare / step) * step).toLocaleString('en');
      });
    }
    document.addEventListener('input', update);
    update();
  })();
</script>
@endpush
@endsection
