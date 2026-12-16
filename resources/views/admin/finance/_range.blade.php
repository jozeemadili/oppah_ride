<form method="get" class="row g-2 align-items-end mb-3">
  <div class="col-auto"><label class="form-label">From</label><input type="date" name="from" value="{{ $from->toDateString() }}" class="form-control"></div>
  <div class="col-auto"><label class="form-label">To</label><input type="date" name="to" value="{{ $to->toDateString() }}" class="form-control"></div>
  @foreach ($keep ?? [] as $k => $v)<input type="hidden" name="{{ $k }}" value="{{ $v }}">@endforeach
  <div class="col-auto"><button class="btn btn-primary">Show</button></div>
  <div class="col-auto"><a class="btn btn-outline-secondary" href="{{ request()->fullUrlWithQuery(['export' => 'csv', 'from' => $from->toDateString(), 'to' => $to->toDateString()]) }}"><i data-feather="download"></i> Excel (CSV)</a></div>
</form>
