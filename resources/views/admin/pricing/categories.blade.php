@extends('layouts.admin.master')

@section('title', 'Vehicle types')

@section('content')
@include('admin.pricing._header', ['title' => 'Vehicle types'])
<div class="container-fluid">
  @include('admin.partials.flash')
  <div class="card">
    <div class="card-header pb-0">
      <h5>Ways to ride</h5>
      <p class="mb-0 text-muted">Riders see these in this order. A type that is off is hidden in every city.</p>
    </div>
    <div class="card-body">
      <div class="table-responsive">
        <table class="table align-middle">
          <thead><tr><th>Code</th><th>Name</th><th>Description (riders see it)</th><th style="width:90px">Seats</th><th style="width:90px">Order</th><th>On</th><th></th></tr></thead>
          <tbody>
            @foreach ($categories as $category)
              @php($f = 'cat-'.$category->id)
              <tr>
                <td><code>{{ $category->code }}</code></td>
                <td><input form="{{ $f }}" name="name" class="form-control form-control-sm" value="{{ $category->name }}" required maxlength="40"></td>
                <td><input form="{{ $f }}" name="description" class="form-control form-control-sm" value="{{ $category->description }}" maxlength="120"></td>
                <td><input form="{{ $f }}" name="seats" type="number" min="1" max="20" class="form-control form-control-sm" value="{{ $category->seats }}" required></td>
                <td><input form="{{ $f }}" name="sort" type="number" min="0" max="100" class="form-control form-control-sm" value="{{ $category->sort }}" required></td>
                <td><input form="{{ $f }}" name="active" type="checkbox" class="form-check-input" value="1" @checked($category->active)></td>
                <td class="text-end">
                  <form method="post" id="{{ $f }}" action="{{ route('admin.pricing.categories.update', $category) }}">@csrf<button class="btn btn-sm btn-primary">Save</button></form>
                </td>
              </tr>
            @endforeach
          </tbody>
        </table>
      </div>
    </div>
  </div>
</div>
@endsection
