<div class="page-main-header">
  <div class="main-header-right row m-0">
    <div class="main-header-left">
      <div class="logo-wrapper"><a href="{{ route('admin.dashboard') }}"><img class="img-fluid" style="max-height:52px" src="{{ asset('assets/images/logo/oppah.png') }}" alt="{{ config('app.name') }}"></a></div>
      <div class="dark-logo-wrapper"><a href="{{ route('admin.dashboard') }}"><img class="img-fluid" style="max-height:52px" src="{{ asset('assets/images/logo/oppah.png') }}" alt="{{ config('app.name') }}"></a></div>
      <div class="toggle-sidebar"><i class="status_toggle middle" data-feather="align-center" id="sidebar-toggle"></i></div>
    </div>
    <div class="left-menu-header col">
      <ul><li><h6 class="mb-0 f-w-600">{{ config('app.name') }}</h6></li></ul>
    </div>
    <div class="nav-right col pull-right right-menu p-0">
      <ul class="nav-menus">
        <li><a class="text-dark" href="#!" onclick="javascript:toggleFullScreen()"><i data-feather="maximize"></i></a></li>
        <li class="onhover-dropdown p-0">
          <form method="post" action="{{ route('logout') }}" class="mb-0">
            @csrf
            <button type="submit" class="btn btn-primary-light"><i data-feather="log-out"></i>Log out</button>
          </form>
        </li>
      </ul>
    </div>
    <div class="d-lg-none mobile-toggle pull-right w-auto"><i data-feather="more-horizontal"></i></div>
  </div>
</div>
