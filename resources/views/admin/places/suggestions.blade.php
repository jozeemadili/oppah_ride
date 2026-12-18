@extends('layouts.admin.master')

@section('title', 'Place suggestions')

@section('content')
@include('admin.places._header', ['title' => 'Suggestions from the apps'])
<div class="container-fluid">
  @include('admin.partials.flash')
  <div class="card">
    <div class="card-header pb-0">
      <h5>Places riders and drivers sent</h5>
      <p class="text-muted mb-2">They stood at the place and sent its name with their phone's location. Open one to check the pin on the map, fix the name if needed, and add it. It then shows to everyone in the apps.</p>
      <ul class="nav nav-tabs border-tab">
        @foreach (['pending' => "Waiting ({$pending})", 'approved' => 'Added', 'rejected' => 'Turned down'] as $k => $label)
          <li class="nav-item"><a class="nav-link {{ $status === $k ? 'active' : '' }}" href="{{ route('admin.places.suggestions', ['status' => $k]) }}">{{ $label }}</a></li>
        @endforeach
      </ul>
    </div>
    <div class="card-body">
      <div class="table-responsive">
        <table class="table align-middle">
          <thead><tr><th>Name</th><th>Kind</th><th>Sent by</th><th>City</th><th>Already near</th><th>When</th><th></th></tr></thead>
          <tbody>
            @forelse ($items as $s)
              <tr>
                <td><b>{{ $s->name }}</b>@if ($s->note)<div class="text-muted small">{{ $s->note }}</div>@endif
                  <div class="small"><a href="https://www.google.com/maps?q={{ $s->lat }},{{ $s->lng }}" target="_blank" rel="noopener">{{ number_format($s->lat, 5) }}, {{ number_format($s->lng, 5) }}</a>@if ($s->accuracy_m) · ±{{ $s->accuracy_m }} m @endif</div></td>
                <td>{{ \App\Models\Place::CATEGORIES[$s->category]['en'] ?? $s->category }}</td>
                <td>{{ $s->user?->name ?? '—' }}<div class="text-muted small">{{ ucfirst($s->app) }} · {{ $s->user?->phone }}</div></td>
                <td>{{ $s->zone?->name ?? 'Outside every city' }}</td>
                <td>
                  @forelse ($near[$s->id] ?? [] as $p)
                    <div class="small"><a href="{{ route('admin.places.edit', $p) }}">{{ $p->name }}</a></div>
                  @empty <span class="text-muted small">—</span> @endforelse
                </td>
                <td class="small">{{ $s->created_at->format('d M H:i') }}</td>
                <td class="text-end text-nowrap">
                  @if ($s->status === 'pending')
                    <a class="btn btn-sm btn-primary" href="{{ route('admin.places.create', ['suggestion' => $s->id]) }}">Check &amp; add</a>
                    <form method="post" action="{{ route('admin.places.suggestions.reject', $s) }}" class="d-inline-flex gap-1 mt-1">
                      @csrf
                      <input name="review_note" class="form-control form-control-sm" style="width:150px" placeholder="Reason (optional)">
                      <button class="btn btn-sm btn-outline-danger">Turn down</button>
                    </form>
                  @elseif ($s->status === 'approved')
                    @if ($s->place)<a href="{{ route('admin.places.edit', $s->place) }}">{{ $s->place->name }}</a>@endif
                    <div class="text-muted small">by {{ $s->reviewer?->name }}</div>
                  @else
                    <span class="text-muted small">{{ $s->review_note ?: 'Turned down' }} · {{ $s->reviewer?->name }}</span>
                  @endif
                </td>
              </tr>
            @empty
              <tr><td colspan="7" class="text-center text-muted py-4">Nothing here.</td></tr>
            @endforelse
          </tbody>
        </table>
      </div>
      {{ $items->links() }}
    </div>
  </div>
</div>
@endsection
