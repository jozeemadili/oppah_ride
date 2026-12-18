@if (session('success'))
  <div class="alert alert-success dark" role="status">{{ session('success') }}</div>
@endif
@if (session('error'))
  <div class="alert alert-warning dark" role="alert">{{ session('error') }}</div>
@endif
@if ($errors->any())
  <div class="alert alert-danger dark" role="alert">{{ $errors->first() }}</div>
@endif
