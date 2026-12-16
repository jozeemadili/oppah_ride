@extends('layouts.admin.master')

@section('title', 'Driver earnings')

@section('content')
@include('admin.finance._header', ['title' => 'Driver earnings'])
<div class="container-fluid">
  <div class="card">
    <div class="card-body">
      @include('admin.finance._range')
      <div class="table-responsive">
        <table class="table">
          <thead><tr><th>Driver</th><th class="text-end">Trips</th><th class="text-end">Fares</th><th class="text-end">Commission</th><th class="text-end">Earnings</th><th class="text-end">Balance now</th></tr></thead>
          <tbody>
            @forelse ($rows as $r)
              <tr>
                <td><a href="{{ route('admin.finance.driver', $r->profile_id) }}">{{ $r->name }}</a><br><small class="text-muted">{{ \App\Services\Phone::pretty($r->phone) }}</small></td>
                <td class="text-end">{{ $r->trips }}</td>
                <td class="text-end">{{ number_format($r->fares) }}</td>
                <td class="text-end">{{ number_format($r->commission) }}</td>
                <td class="text-end">{{ number_format($r->fares - $r->commission) }}</td>
                <td class="text-end">@include('admin.finance._money', ['value' => (int) $r->balance])</td>
              </tr>
            @empty
              <tr><td colspan="6" class="text-center text-muted py-4">No completed trips in these dates.</td></tr>
            @endforelse
          </tbody>
        </table>
      </div>
    </div>
  </div>
</div>
@endsection
