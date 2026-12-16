@extends('layouts.admin.master')

@section('title', $driver->user->name ?: 'Driver')

@section('content')
@php($vehicle = $driver->currentVehicle)
<div class="container-fluid">
  <div class="page-header">
    <div class="row">
      <div class="col-sm-8">
        <h3>{{ $driver->user->name ?: '(no name yet)' }} @include('admin.drivers._status', ['status' => $driver->status])</h3>
        <ol class="breadcrumb">
          <li class="breadcrumb-item"><a href="{{ route('admin.drivers.index', ['status' => $driver->status]) }}">Drivers</a></li>
          <li class="breadcrumb-item active">{{ $driver->user->phone ? \App\Services\Phone::pretty($driver->user->phone) : '' }}</li>
        </ol>
      </div>
    </div>
  </div>
</div>

<div class="container-fluid">
  @include('admin.partials.flash')
  @if ($driver->rejection_reason && in_array($driver->status, ['rejected', 'suspended']))
    <div class="alert alert-light-danger text-dark">Reason given to the driver: <strong>{{ $driver->rejection_reason }}</strong></div>
  @endif

  <div class="row">
    <div class="col-xl-4">
      <div class="card">
        <div class="card-header pb-0"><h5>Driver</h5></div>
        <div class="card-body">
          <dl class="row mb-0">
            <dt class="col-5">Phone</dt><dd class="col-7">{{ $driver->user->phone ? \App\Services\Phone::pretty($driver->user->phone) : '-' }}</dd>
            <dt class="col-5">Licence no.</dt><dd class="col-7">{{ $driver->licence_no ?? '-' }}</dd>
            <dt class="col-5">NIDA no.</dt><dd class="col-7">{{ $driver->nida_no ?? '-' }}</dd>
            <dt class="col-5">City</dt><dd class="col-7">{{ $driver->zone?->name ?? '-' }}</dd>
            <dt class="col-5">Joined</dt><dd class="col-7">{{ $driver->created_at->format('d M Y') }}</dd>
            @if ($driver->approved_at)
              <dt class="col-5">Approved</dt><dd class="col-7">{{ $driver->approved_at->format('d M Y H:i') }}</dd>
              <dt class="col-5">Trips / rating</dt><dd class="col-7">{{ $driver->trips_count }} &middot; &#9733; {{ number_format($driver->rating, 1) }} &middot; {{ round($driver->acceptance_rate) }}% accepted</dd>
              <dt class="col-5">Balance</dt><dd class="col-7">TZS @include('admin.finance._money', ['value' => $driver->balance])
                @if (in_array(auth()->user()->role, ['super_admin', 'finance'], true)) &middot; <a href="{{ route('admin.finance.driver', $driver) }}">Finance</a>@endif</dd>
            @endif
          </dl>
        </div>
      </div>
      <div class="card">
        <div class="card-header pb-0"><h5>Vehicle</h5></div>
        <div class="card-body">
          @if ($vehicle)
            <dl class="row mb-0">
              <dt class="col-5">Type</dt><dd class="col-7">{{ $vehicle->category?->name }}</dd>
              <dt class="col-5">Plate</dt><dd class="col-7"><strong>{{ $vehicle->plate_no }}</strong></dd>
              <dt class="col-5">Make / model</dt><dd class="col-7">{{ $vehicle->make }} {{ $vehicle->model }}</dd>
              <dt class="col-5">Colour</dt><dd class="col-7">{{ $vehicle->colour }}</dd>
              <dt class="col-5">Year</dt><dd class="col-7">{{ $vehicle->year ?? '-' }}</dd>
              <dt class="col-5">LATRA no.</dt><dd class="col-7">{{ $vehicle->latra_no ?? '-' }}</dd>
            </dl>
          @else
            <p class="text-muted mb-0">No vehicle added yet.</p>
          @endif
        </div>
      </div>
    </div>

    <div class="col-xl-8">
      <div class="card">
        <div class="card-header pb-0"><h5>Documents</h5></div>
        <div class="card-body">
          <div class="row g-3">
            @foreach ($documentTypes as $type => $info)
              @php($doc = $documents->get($type))
              <div class="col-md-6">
                <div class="border rounded p-3 h-100">
                  <div class="d-flex justify-content-between align-items-start mb-2">
                    <div><strong>{{ $info['en'] }}</strong>@unless($info['required']) <small class="text-muted">(optional)</small>@endunless</div>
                    @if ($doc) @include('admin.drivers._status', ['status' => $doc->status]) @else <span class="badge badge-light text-dark">Missing</span> @endif
                  </div>
                  @if ($doc)
                    @if (str_ends_with(strtolower($doc->file_path), '.pdf'))
                      <a class="btn btn-sm btn-outline-primary" href="{{ route('admin.drivers.document', $doc) }}" target="_blank" rel="noopener">Open PDF</a>
                    @else
                      <a href="{{ route('admin.drivers.document', $doc) }}" target="_blank" rel="noopener">
                        <img src="{{ route('admin.drivers.document', $doc) }}" alt="{{ $info['en'] }}" class="img-fluid rounded border" style="max-height:220px;object-fit:contain;width:100%;background:#f7f8fa">
                      </a>
                    @endif
                    @if ($doc->expires_on)<p class="mb-0 mt-2 small">Expires {{ $doc->expires_on->format('d M Y') }}</p>@endif
                    @if ($doc->notes)<p class="mb-0 mt-2 small text-danger">{{ $doc->notes }}</p>@endif
                  @endif
                </div>
              </div>
            @endforeach
          </div>
        </div>
      </div>

      @if ($driver->status === 'pending')
        <div class="card">
          <div class="card-header pb-0"><h5>Decision</h5></div>
          <div class="card-body">
            <form method="post" action="{{ route('admin.drivers.approve', $driver) }}" class="mb-4" onsubmit="return confirm('Approve this driver? They can start taking trips.')">
              @csrf
              <button class="btn btn-success"><i data-feather="check"></i> Approve driver</button>
            </form>
            <form method="post" action="{{ route('admin.drivers.reject', $driver) }}">
              @csrf
              <h6>Send back for changes</h6>
              <div class="mb-2">
                <label class="form-label">What the driver must fix (sent by SMS)</label>
                <input name="reason" class="form-control" required minlength="5" maxlength="255" value="{{ old('reason') }}" placeholder="e.g. Picha ya leseni haisomeki, piga picha upya">
              </div>
              <details class="mb-3">
                <summary class="mb-2">Mark specific documents to redo</summary>
                @foreach ($documents as $type => $doc)
                  <div class="mb-2">
                    <label class="form-label small mb-1">{{ $documentTypes[$type]['en'] ?? $type }}</label>
                    <input name="notes[{{ $type }}]" class="form-control form-control-sm" maxlength="255" placeholder="Leave empty if it is fine">
                  </div>
                @endforeach
              </details>
              <button class="btn btn-outline-danger">Send back</button>
            </form>
          </div>
        </div>
      @elseif ($driver->status === 'approved')
        <div class="card">
          <div class="card-body">
            <form method="post" action="{{ route('admin.drivers.suspend', $driver) }}" class="row g-2 align-items-end" onsubmit="return confirm('Suspend this driver? They go offline at once.')">
              @csrf
              <div class="col-md-8"><label class="form-label">Reason</label><input name="reason" class="form-control" required minlength="5" maxlength="255"></div>
              <div class="col-md-4"><button class="btn btn-outline-danger w-100">Suspend driver</button></div>
            </form>
          </div>
        </div>
      @elseif ($driver->status === 'suspended')
        <div class="card">
          <div class="card-body">
            <form method="post" action="{{ route('admin.drivers.reinstate', $driver) }}">
              @csrf
              <button class="btn btn-success">Allow driver to work again</button>
            </form>
          </div>
        </div>
      @endif
    </div>
  </div>
</div>
@endsection
