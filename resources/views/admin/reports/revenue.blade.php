@extends('layouts.admin.master')

@section('title', 'Revenue report')

@section('content')
@include('admin.finance._header', ['title' => 'Revenue report'])
<div class="container-fluid">
  <div class="card"><div class="card-body pb-0">@include('admin.finance._range')</div></div>
  <div class="row">
    @foreach ([
      ['Completed trips', number_format($totals['trips']), ''],
      ['Fares (riders paid)', 'TZS '.number_format($totals['fares']), ''],
      ['Oppah commission', 'TZS '.number_format($totals['commission']), 'text-success'],
      ['Driver earnings', 'TZS '.number_format($totals['fares'] - $totals['commission']), ''],
      ['Cancelled / no driver', number_format($totals['cancelled']).' / '.number_format($totals['no_driver']), 'text-danger'],
      ['Cancellation fees', 'TZS '.number_format($totals['cancel_fees']), ''],
    ] as [$label, $value, $class])
      <div class="col-md-4 col-xl-2">
        <div class="card"><div class="card-body"><span class="text-muted small">{{ $label }}</span><h5 class="mb-0 mt-1 {{ $class }}">{{ $value }}</h5></div></div>
      </div>
    @endforeach
  </div>
  <div class="row">
    <div class="col-xl-7">
      <div class="card">
        <div class="card-header pb-0"><h5>By day</h5></div>
        <div class="card-body table-responsive">
          <table class="table table-sm">
            <thead><tr><th>Date</th><th class="text-end">Trips</th><th class="text-end">Fares</th><th class="text-end">Commission</th></tr></thead>
            <tbody>
              @forelse ($days as $d)
                <tr><td>{{ \Illuminate\Support\Carbon::parse($d->day)->format('D d M') }}</td><td class="text-end">{{ $d->trips }}</td>
                  <td class="text-end">{{ number_format($d->fares) }}</td><td class="text-end">{{ number_format($d->commission) }}</td></tr>
              @empty
                <tr><td colspan="4" class="text-center text-muted py-4">No completed trips in these dates.</td></tr>
              @endforelse
            </tbody>
          </table>
        </div>
      </div>
    </div>
    <div class="col-xl-5">
      @foreach (['By vehicle type' => $byType, 'By city' => $byCity] as $title => $rows)
        <div class="card">
          <div class="card-header pb-0"><h5>{{ $title }}</h5></div>
          <div class="card-body table-responsive">
            <table class="table table-sm">
              <thead><tr><th></th><th class="text-end">Trips</th><th class="text-end">Fares</th><th class="text-end">Commission</th></tr></thead>
              <tbody>
                @foreach ($rows as $r)
                  <tr><td>{{ $r->name }}</td><td class="text-end">{{ $r->trips }}</td><td class="text-end">{{ number_format($r->fares) }}</td><td class="text-end">{{ number_format($r->commission) }}</td></tr>
                @endforeach
              </tbody>
            </table>
          </div>
        </div>
      @endforeach
    </div>
  </div>
</div>
@endsection
