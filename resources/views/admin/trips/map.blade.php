@extends('layouts.admin.master')

@section('title', 'Live map')

@section('content')
<div class="container-fluid">
  <div class="page-header">
    <div class="row">
      <div class="col-sm-8">
        <h3>Live map</h3>
        <ol class="breadcrumb">
          <li class="breadcrumb-item"><a href="{{ route('admin.dashboard') }}">{{ config('app.name') }}</a></li>
          <li class="breadcrumb-item"><a href="{{ route('admin.trips.index') }}">Trips</a></li>
          <li class="breadcrumb-item active">Live map</li>
        </ol>
      </div>
    </div>
  </div>
</div>
<div class="container-fluid">
  <div class="card">
    <div class="card-header pb-0 d-flex flex-wrap gap-3 align-items-center">
      <span><span class="badge" style="background:#1E7A4C">&nbsp;</span> Free driver <strong id="n-free">0</strong></span>
      <span><span class="badge" style="background:#1d4ed8">&nbsp;</span> On a trip <strong id="n-busy">0</strong></span>
      <span><span class="badge" style="background:#f59e0b">&nbsp;</span> Rider waiting for a driver <strong id="n-wait">0</strong></span>
      <span class="ms-auto text-muted small">Updated <span id="updated">-</span> &middot; every 10 s</span>
    </div>
    <div class="card-body p-0 mt-3"><div id="live-map" style="height: 70vh"></div></div>
  </div>
</div>

@include('admin.trips._leaflet')
@push('scripts')
<script>
  document.addEventListener('DOMContentLoaded', function () {
    const map = oppahMap('live-map', [-6.7924, 39.2083]);
    const layer = L.layerGroup().addTo(map);
    const esc = s => String(s ?? '').replace(/[&<>"]/g, c => ({ '&': '&amp;', '<': '&lt;', '>': '&gt;', '"': '&quot;' }[c]));
    async function load() {
      const res = await fetch(@json(route('admin.trips.map.data')), { headers: { Accept: 'application/json' } });
      if (!res.ok) return;
      const data = await res.json();
      layer.clearLayers();
      let free = 0, busy = 0;
      data.drivers.forEach(d => {
        const isFree = d.status === 'free';
        isFree ? free++ : busy++;
        L.marker([d.lat, d.lng], { icon: oppahDot(isFree ? '#1E7A4C' : '#1d4ed8') }).addTo(layer)
          .bindTooltip(`${esc(d.name)}<br>${esc(d.type)} ${esc(d.plate)}<br>${esc(d.status.replace(/_/g, ' '))}`);
      });
      data.waiting.forEach(t => {
        L.marker([t.lat, t.lng], { icon: oppahDot('#f59e0b', 18) }).addTo(layer)
          .bindPopup(`<a href="${esc(t.url)}">${esc(t.code)}</a><br>waiting since ${esc(t.since)}`);
      });
      document.getElementById('n-free').textContent = free;
      document.getElementById('n-busy').textContent = busy;
      document.getElementById('n-wait').textContent = data.waiting.length;
      document.getElementById('updated').textContent = data.time;
    }
    load();
    setInterval(load, 10000);
  });
</script>
@endpush
@endsection
