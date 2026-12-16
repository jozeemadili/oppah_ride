<div class="container-fluid">
  <div class="page-header">
    <div class="row">
      <div class="col-sm-8">
        <h3>{{ $title }}</h3>
        <ol class="breadcrumb">
          <li class="breadcrumb-item"><a href="{{ route('admin.dashboard') }}">{{ config('app.name') }}</a></li>
          <li class="breadcrumb-item">Pricing</li>
          @isset($crumb)<li class="breadcrumb-item">{!! $crumb !!}</li>@endisset
          <li class="breadcrumb-item active">{{ $title }}</li>
        </ol>
      </div>
    </div>
  </div>
</div>
