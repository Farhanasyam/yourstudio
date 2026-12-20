@php $groups = \App\Support\Menu::groups(auth()->user()); @endphp
<aside class="sidenav bg-white navbar navbar-vertical navbar-expand-xs border-0 border-radius-xl my-2 fixed-start ms-4"
    id="sidenav-main" aria-label="Menu utama">
    <div class="sidenav-header">
        <button type="button" class="sidenav-close d-xl-none" id="iconSidenav" aria-label="Tutup menu">
            <i class="fas fa-xmark" aria-hidden="true"></i>
        </button>
        <a class="navbar-brand m-0" href="{{ route('dashboard') }}">
            <img src="/img/yourstudio.png" class="navbar-brand-img h-100" alt="" width="32" height="32">
            <span>YourStudio</span>
        </a>
    </div>
    <hr class="horizontal dark mt-0">
    <nav class="collapse navbar-collapse w-auto h-auto" id="sidenav-collapse-main" aria-label="Navigasi">
        <ul class="navbar-nav flex-column">
            @foreach ($groups as $group)
                @if ($group['label'])
                    <li class="nav-section" role="presentation">{{ $group['label'] }}</li>
                @endif
                @foreach ($group['links'] as $link)
                    @php $isActive = request()->routeIs($link['active']); @endphp
                    <li class="nav-item">
                        <a class="nav-link {{ $isActive ? 'active' : '' }}" href="{{ route($link['route']) }}" @if ($isActive) aria-current="page" @endif>
                            <span class="icon icon-shape icon-sm border-radius-md text-center me-2 d-flex align-items-center justify-content-center">
                                <i class="fas {{ $link['icon'] }} text-sm" aria-hidden="true"></i>
                            </span>
                            <span class="nav-link-text ms-1">{{ $link['text'] }}</span>
                        </a>
                    </li>
                @endforeach
            @endforeach
        </ul>
    </nav>
</aside>
