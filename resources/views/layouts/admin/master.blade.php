<!DOCTYPE html>
<html lang="en">
  <head>
    <meta http-equiv="Content-Type" content="text/html; charset=UTF-8">
    <meta http-equiv="X-UA-Compatible" content="IE=edge">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <meta name="csrf-token" content="{{ csrf_token() }}">
    <link rel="icon" href="{{ asset('assets/images/favicon.png') }}" type="image/x-icon">
    <title>@yield('title') | {{ config('app.name') }}</title>
    @include('layouts.admin.partials.css')
    @livewireStyles
    <link rel="stylesheet" type="text/css" href="{{ asset('assets/css/sweetalert2.css') }}">
    <style>[x-cloak] { display: none !important; }</style>
  </head>
  <body>
    <div class="loader-wrapper"><div class="theme-loader"></div></div>
    <div class="page-wrapper compact-sidebar" id="pageWrapper">
      @include('layouts.admin.partials.header')
      <div class="page-body-wrapper sidebar-icon">
        @include('layouts.admin.partials.sidebar')
        <div class="page-body">
          @yield('content')
        </div>
        <footer class="footer">
          <div class="container-fluid">
            <div class="row">
              <div class="col-md-6 footer-copyright"><p class="mb-0">{{ date('Y') }} &copy; {{ config('app.name') }}</p></div>
            </div>
          </div>
        </footer>
      </div>
    </div>
    @include('layouts.admin.partials.js')
    @livewireScripts
    <script src="{{ asset('assets/js/sweet-alert/sweetalert.min.js') }}"></script>
    <script>
      window.addEventListener('swal:modal', event => {
        swal({ title: event.detail.message, text: event.detail.text, icon: event.detail.type, buttons: false });
      });
    </script>
  </body>
</html>
