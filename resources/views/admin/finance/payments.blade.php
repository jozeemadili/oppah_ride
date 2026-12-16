@extends('layouts.admin.master')

@section('title', 'Payments received')

@section('content')
@include('admin.finance._header', ['title' => 'Payments received'])
<div class="container-fluid">
  <div class="card">
    <div class="card-body">
      @include('admin.finance._range')
      <div class="d-flex flex-wrap gap-3 mb-3">
        @forelse ($byMethod as $m)
          <span class="badge badge-light text-dark p-2">{{ \App\Services\Ledger::METHODS[$m->method] ?? $m->method }}: {{ $m->n }} &middot; TZS {{ number_format($m->total) }}</span>
        @empty
          <span class="text-muted">No payments in these dates.</span>
        @endforelse
      </div>
      <div class="table-responsive">
        <table class="table">
          <thead><tr><th>Date</th><th>Driver</th><th>How</th><th>Reference</th><th class="text-end">TZS</th><th>Recorded by</th></tr></thead>
          <tbody>
            @foreach ($payments as $p)
              <tr>
                <td><small>{{ $p->created_at->format('d M Y H:i') }}</small></td>
                <td><a href="{{ route('admin.finance.driver', $p->user->driverProfile) }}">{{ $p->user->name }}</a></td>
                <td>{{ \App\Services\Ledger::METHODS[$p->method] ?? $p->method }}</td>
                <td>{{ $p->reference }}</td>
                <td class="text-end">{{ number_format($p->amount) }}</td>
                <td>{{ $p->recorder?->name }}</td>
              </tr>
            @endforeach
          </tbody>
        </table>
      </div>
      {{ $payments->links('pagination::bootstrap-5') }}
    </div>
  </div>
</div>
@endsection
