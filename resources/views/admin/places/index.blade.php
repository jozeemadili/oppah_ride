@extends('layouts.admin.master')

@section('title', 'Places')

@section('content')
@include('admin.places._header', ['title' => 'Oppah places'])
<div class="container-fluid">
  @include('admin.partials.flash')
  <div class="row">
    <div class="col-xl-7">
      <div class="card">
        <div class="card-header pb-0 d-flex justify-content-between align-items-start flex-wrap gap-2">
          <div>
            <h5>Places riders can search</h5>
            <p class="text-muted mb-0">Stands, markets, offices... that the public map does not know. They come first in the apps' search, and a pin dropped on one shows its name.</p>
          </div>
          <div class="d-flex gap-2">
            <a class="btn btn-outline-primary" href="{{ route('admin.places.suggestions') }}"><i data-feather="inbox"></i> Suggestions @if ($suggested)<span class="badge bg-danger ms-1">{{ $suggested }}</span>@endif</a>
            <a class="btn btn-primary" href="{{ route('admin.places.create', ['zone' => $zoneId]) }}"><i data-feather="plus"></i> Add a place</a>
          </div>
        </div>
        <div class="card-body">
          <form method="get" class="row g-2 mb-3">
            <div class="col-md-4"><input type="search" name="q" value="{{ $search }}" class="form-control" placeholder="Name or other name"></div>
            <div class="col-md-3">
              <select name="zone" class="form-select"><option value="">All cities</option>
                @foreach ($zones as $z)<option value="{{ $z->id }}" @selected($zoneId === $z->id)>{{ $z->name }}</option>@endforeach
              </select>
            </div>
            <div class="col-md-3">
              <select name="category" class="form-select"><option value="">All kinds</option>
                @foreach (\App\Models\Place::CATEGORIES as $k => $c)<option value="{{ $k }}" @selected($category === $k)>{{ $c['en'] }}</option>@endforeach
              </select>
            </div>
            <div class="col-auto"><button class="btn btn-outline-primary">Filter</button></div>
          </form>
          <div class="table-responsive">
            <table class="table align-middle">
              <thead><tr><th>Name</th><th>Kind</th><th>City</th><th class="text-end">Trips</th><th></th></tr></thead>
              <tbody>
                @forelse ($places as $p)
                  <tr @class(['text-muted' => ! $p->active])>
                    <td><strong>{{ $p->name }}</strong> @unless ($p->active)<span class="badge badge-light text-dark">off</span>@endunless
                      @if ($p->aliases)<br><small class="text-muted">also: {{ $p->aliases }}</small>@endif</td>
                    <td>{{ \App\Models\Place::CATEGORIES[$p->category]['en'] ?? $p->category }}</td>
                    <td>{!! $p->zone?->name ?? '<span class="text-danger">outside every city</span>' !!}</td>
                    <td class="text-end">{{ $p->uses }}</td>
                    <td class="text-end"><a class="btn btn-sm btn-outline-primary" href="{{ route('admin.places.edit', $p) }}">Edit</a></td>
                  </tr>
                @empty
                  <tr><td colspan="5" class="text-center text-muted py-4">No places yet. Add one on the map, or import a spreadsheet.</td></tr>
                @endforelse
              </tbody>
            </table>
          </div>
          {{ $places->links('pagination::bootstrap-5') }}
        </div>
      </div>
    </div>
    <div class="col-xl-5">
      <div class="card">
        <div class="card-header pb-0"><h5>Map</h5><p class="text-muted mb-0">Click anywhere to add a place there.</p></div>
        <div class="card-body"><div id="places-map" style="height:420px;border-radius:10px"></div></div>
      </div>
      <div class="card">
        <div class="card-header pb-0"><h5>Many places at once</h5></div>
        <div class="card-body">
          <p class="text-muted">A CSV file (Excel → Save as CSV) with these headings in the first row:<br>
            <code>name, lat, lng, category, aliases, description</code><br>
            Kinds: {{ implode(', ', array_keys(\App\Models\Place::CATEGORIES)) }}. Other names in one cell, separated by commas (put the cell in quotes).
            A place with the same name in the same city is updated.</p>
          <form method="post" action="{{ route('admin.places.import') }}" enctype="multipart/form-data" class="d-flex gap-2 flex-wrap">
            @csrf
            <input type="file" name="file" accept=".csv,text/csv" class="form-control" required style="max-width:260px">
            <button class="btn btn-outline-primary">Import</button>
            <a class="btn btn-outline-secondary" href="{{ request()->fullUrlWithQuery(['export' => 'csv']) }}">Download all (CSV)</a>
          </form>
        </div>
      </div>
    </div>
  </div>
</div>
@include('admin.trips._leaflet')
@push('scripts')
<script>
  (function () {
    const map = oppahMap('places-map', @json($centre));
    const pins = @json($pins);
    const bounds = [];
    pins.forEach(p => {
      L.marker([p.lat, p.lng], { icon: oppahDot(p.active ? '#1f8a4c' : '#999', 16) }).addTo(map)
        .bindPopup(`<strong>${p.name.replace(/</g, '&lt;')}</strong><br><a href="{{ url('admin/places') }}/${p.id}/edit">Edit</a>`);
      bounds.push([p.lat, p.lng]);
    });
    if (bounds.length > 1 && {{ $zoneId ? 'true' : 'false' }}) map.fitBounds(bounds, { padding: [30, 30], maxZoom: 15 });
    map.on('click', e => {
      L.popup().setLatLng(e.latlng).setContent(
        `<a class="btn btn-sm btn-primary text-white" href="{{ route('admin.places.create') }}?lat=${e.latlng.lat.toFixed(6)}&lng=${e.latlng.lng.toFixed(6)}">Add a place here</a>`
      ).openOn(map);
    });
  })();
</script>
@endpush
@endsection
