@extends('layouts.admin.master')

@section('title', $place->exists ? "Edit {$place->name}" : 'Add a place')

@section('content')
@include('admin.places._header', ['title' => $place->exists ? $place->name : 'Add a place'])
<div class="container-fluid">
  @include('admin.partials.flash')
  <form method="post" action="{{ $place->exists ? route('admin.places.update', $place) : route('admin.places.store') }}">
    @csrf
    @if ($suggestion)
      <input type="hidden" name="suggestion_id" value="{{ $suggestion->id }}">
      <div class="alert alert-light-primary">Suggested by <b>{{ $suggestion->user?->name ?? 'someone' }}</b> ({{ $suggestion->app }}) from where they stood{{ $suggestion->accuracy_m ? ", GPS within about {$suggestion->accuracy_m} m" : '' }}. Check the pin and the name, then add it.</div>
    @endif
    <div class="row">
      <div class="col-xl-7">
        <div class="card">
          <div class="card-header pb-0"><h5>Where is it?</h5><p class="text-muted mb-0">Click on the exact spot (the entrance riders are picked up at). Drag the pin to move it. Use satellite to see buildings.</p></div>
          <div class="card-body">
            <div id="place-map" style="height:460px;border-radius:10px"></div>
            <div class="row g-2 mt-2">
              <div class="col"><input name="lat" id="lat" class="form-control form-control-sm" readonly placeholder="lat" value="{{ old('lat', $place->lat) }}"></div>
              <div class="col"><input name="lng" id="lng" class="form-control form-control-sm" readonly placeholder="lng" value="{{ old('lng', $place->lng) }}"></div>
            </div>
          </div>
        </div>
      </div>
      <div class="col-xl-5">
        <div class="card">
          <div class="card-header pb-0"><h5>Details</h5></div>
          <div class="card-body">
            <div class="mb-3"><label class="form-label">Name riders will see</label>
              <input name="name" class="form-control" required maxlength="120" value="{{ old('name', $place->name) }}" placeholder="e.g. Stendi Kuu Njombe"></div>
            <div class="mb-3"><label class="form-label">Other names people use <small class="text-muted">(comma separated)</small></label>
              <input name="aliases" class="form-control" maxlength="255" value="{{ old('aliases', $place->aliases) }}" placeholder="e.g. Stand, Stendi ya mabasi"></div>
            <div class="mb-3"><label class="form-label">Kind</label>
              <select name="category" class="form-select">
                @foreach (\App\Models\Place::CATEGORIES as $k => $c)<option value="{{ $k }}" @selected(old('category', $place->category) === $k)>{{ $c['en'] }} / {{ $c['sw'] }}</option>@endforeach
              </select></div>
            <div class="mb-3"><label class="form-label">Short description <small class="text-muted">(shown under the name; optional)</small></label>
              <input name="description" class="form-control" maxlength="255" value="{{ old('description', $place->description) }}" placeholder="e.g. Opposite the market, Njombe town"></div>
            <div class="form-check form-switch mb-3">
              <input type="hidden" name="active" value="0">
              <input class="form-check-input" type="checkbox" name="active" value="1" id="active" @checked(old('active', $place->active ?? true))>
              <label class="form-check-label" for="active">Shown in the apps</label>
            </div>
            @if ($place->exists)<p class="text-muted small mb-3">City: {{ $place->zone?->name ?? 'outside every city' }} · {{ $place->uses }} trips started or ended here.</p>@endif
            <button class="btn btn-primary">{{ $place->exists ? 'Save' : 'Add place' }}</button>
            <a class="btn btn-light" href="{{ route('admin.places.index') }}">Cancel</a>
          </div>
        </div>
      </div>
    </div>
  </form>
  @if ($place->exists)
    <form method="post" action="{{ route('admin.places.destroy', $place) }}" class="text-end mb-4">
      @csrf @method('DELETE')
      <button class="btn btn-outline-danger btn-sm" onclick="return confirm('Delete {{ addslashes($place->name) }}?')">Delete this place</button>
    </form>
  @endif
</div>
@include('admin.trips._leaflet')
@push('scripts')
<script>
  (function () {
    const lat = document.getElementById('lat'), lng = document.getElementById('lng');
    const map = oppahMap('place-map', @json($centre));
    map.setZoom(lat.value ? 17 : 14);
    const street = map._layers[Object.keys(map._layers)[0]];
    const satellite = L.tileLayer('https://server.arcgisonline.com/ArcGIS/rest/services/World_Imagery/MapServer/tile/{z}/{y}/{x}',
      { maxZoom: 19, attribution: 'Imagery &copy; Esri' });
    L.control.layers({ 'Street': street, 'Satellite': satellite }).addTo(map);
    @json($others).forEach(p => L.marker([p.lat, p.lng], { icon: oppahDot('#999', 10), title: p.name }).addTo(map));
    let pin = null;
    function put(latlng) {
      lat.value = latlng.lat.toFixed(7); lng.value = latlng.lng.toFixed(7);
      if (!pin) {
        pin = L.marker(latlng, { draggable: true }).addTo(map);
        pin.on('dragend', () => put(pin.getLatLng()));
      } else pin.setLatLng(latlng);
    }
    if (lat.value) put(L.latLng(+lat.value, +lng.value));
    map.on('click', e => put(e.latlng));
  })();
</script>
@endpush
@endsection
