{{-- Tabs between the pages that share one menu item (see App\Support\Menu) --}}
@php $tabs = \App\Support\Menu::currentTabs(auth()->user()); @endphp
@if($tabs)
<nav class="section-tabs mx-4 px-3" aria-label="Bagian halaman">
    @foreach($tabs as $tab)
        @php $isActive = request()->routeIs($tab['active']); @endphp
        <a href="{{ route($tab['route']) }}" class="{{ $isActive ? 'active' : '' }}" @if($isActive) aria-current="page" @endif>{{ $tab['text'] }}</a>
    @endforeach
</nav>
@endif
