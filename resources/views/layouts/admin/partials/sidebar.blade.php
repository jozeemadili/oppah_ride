{{-- Oppah Ride admin menu. Items marked "soon" arrive in later phases (see PLAN.md). --}}
<header class="main-nav">
    <div class="sidebar-user text-center">
        <img class="img-50 rounded-circle" src="{{ asset('assets/images/dashboard/1.png') }}" alt="" />
        <a href="{{ route('admin.dashboard') }}"><h6 class="mt-3 f-14 f-w-600">{{ Auth::user()->name }}</h6></a>
        <p class="mb-0 font-roboto"><small>{{ ucfirst(str_replace('_', ' ', Auth::user()->role)) }}</small></p>
    </div>
    <nav>
        <div class="main-navbar">
            <div class="left-arrow" id="left-arrow"><i data-feather="arrow-left"></i></div>
            <div id="mainnav">
                <ul class="nav-menu custom-scrollbar">
                    <li class="back-btn">
                        <div class="mobile-back text-end"><span>Back</span><i class="fa fa-angle-right ps-2" aria-hidden="true"></i></div>
                    </li>
                    <li class="dropdown">
                        <a class="nav-link menu-title link-nav {{ routeActive('admin.dashboard') }}" href="{{ route('admin.dashboard') }}"><i data-feather="bar-chart"></i><span>Dashboard</span></a>
                    </li>
                    <li class="dropdown">
                        <a class="nav-link menu-title {{ request()->routeIs('admin.drivers.*') ? 'active' : '' }}" href="javascript:void(0)"><i data-feather="truck"></i><span>Drivers</span></a>
                        <ul class="nav-submenu menu-content" style="display: {{ request()->routeIs('admin.drivers.*') ? 'block' : '' }};">
                            <li><a href="{{ route('admin.drivers.index', ['status' => 'pending']) }}"> - Applications</a></li>
                            <li><a href="{{ route('admin.drivers.index', ['status' => 'approved']) }}"> - Approved drivers</a></li>
                            <li><a href="{{ route('admin.drivers.index', ['status' => 'suspended']) }}"> - Suspended</a></li>
                        </ul>
                    </li>
                    <li class="dropdown">
                        <a class="nav-link menu-title {{ request()->routeIs('admin.trips.*') ? 'active' : '' }}" href="javascript:void(0)"><i data-feather="map"></i><span>Trips</span></a>
                        <ul class="nav-submenu menu-content" style="display: {{ request()->routeIs('admin.trips.*') ? 'block' : '' }};">
                            <li><a href="{{ route('admin.trips.map') }}"> - Live map</a></li>
                            <li><a href="{{ route('admin.trips.index', ['tab' => 'live']) }}"> - Live trips</a></li>
                            <li><a href="{{ route('admin.trips.index', ['tab' => 'completed']) }}"> - All trips</a></li>
                        </ul>
                    </li>
                    @if (in_array(Auth::user()->role, ['super_admin', 'finance'], true))
                    <li class="dropdown">
                        <a class="nav-link menu-title {{ request()->routeIs('admin.finance.*') ? 'active' : '' }}" href="javascript:void(0)"><i data-feather="credit-card"></i><span>Finance</span></a>
                        <ul class="nav-submenu menu-content" style="display: {{ request()->routeIs('admin.finance.*') ? 'block' : '' }};">
                            <li><a href="{{ route('admin.finance.balances') }}"> - Driver balances</a></li>
                            <li><a href="{{ route('admin.finance.payments') }}"> - Payments received</a></li>
                        </ul>
                    </li>
                    <li class="dropdown">
                        <a class="nav-link menu-title {{ request()->routeIs('admin.reports.*') ? 'active' : '' }}" href="javascript:void(0)"><i data-feather="file-text"></i><span>Reports</span></a>
                        <ul class="nav-submenu menu-content" style="display: {{ request()->routeIs('admin.reports.*') ? 'block' : '' }};">
                            <li><a href="{{ route('admin.reports.revenue') }}"> - Revenue</a></li>
                            <li><a href="{{ route('admin.reports.drivers') }}"> - Driver earnings</a></li>
                        </ul>
                    </li>
                    @endif
                    @if (in_array(Auth::user()->role, ['super_admin', 'operations'], true))
                    <li>
                        <a class="nav-link menu-title link-nav {{ request()->routeIs('admin.places.*') ? 'active' : '' }}" href="{{ route('admin.places.index') }}"><i data-feather="map-pin"></i><span>Places</span></a>
                    </li>
                    @endif
                    <li class="dropdown">
                        <a class="nav-link menu-title {{ request()->routeIs('admin.pricing.*') ? 'active' : '' }}" href="javascript:void(0)"><i data-feather="dollar-sign"></i><span>Pricing</span></a>
                        <ul class="nav-submenu menu-content" style="display: {{ request()->routeIs('admin.pricing.*') ? 'block' : '' }};">
                            <li><a href="{{ route('admin.pricing.categories') }}"> - Vehicle types</a></li>
                            <li><a href="{{ route('admin.pricing.zones') }}"> - Cities, fares &amp; surge</a></li>
                        </ul>
                    </li>
                    @foreach ([
                        ['users', 'Riders', ['All riders']],
                        ['gift', 'Promotions', ['Promo codes', 'Referrals']],
                        ['life-buoy', 'Support', ['Tickets', 'SOS alerts']],
                    ] as [$icon, $title, $items])
                    <li class="dropdown">
                        <a class="nav-link menu-title" href="javascript:void(0)"><i data-feather="{{ $icon }}"></i><span>{{ $title }}</span></a>
                        <ul class="nav-submenu menu-content">
                            @foreach ($items as $item)
                            <li><a href="javascript:void(0)" class="text-muted"> - {{ $item }} <small>(soon)</small></a></li>
                            @endforeach
                        </ul>
                    </li>
                    @endforeach
                </ul>
            </div>
            <div class="right-arrow" id="right-arrow"><i data-feather="arrow-right"></i></div>
        </div>
    </nav>
</header>
