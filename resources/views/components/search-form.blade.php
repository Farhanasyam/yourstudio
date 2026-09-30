@props(['placeholder' => 'Search...', 'filters' => [], 'showFilters' => false])

<div class="card mb-4">
    <div class="card-body">
        <form method="GET" action="{{ request()->url() }}" id="searchForm">
            <div class="row">
                <div class="col-md-6">
                    <div class="input-group">
                        <span class="input-group-text" style="height: 38px; line-height: 1;"><i class="fas fa-search"></i></span>
                        <input type="text" 
                               class="form-control" 
                               name="search" 
                               value="{{ request('search') }}" 
                               placeholder="{{ $placeholder }}"
                               autocomplete="off"
                               style="height: 38px; line-height: 1;">
                        <button class="btn btn-primary" type="submit" style="height: 38px; line-height: 1;">
                            <i class="fas fa-search"></i> Search
                        </button>
                        @if(request('search') || request()->except(['page', 'search']))
                            <a href="{{ request()->url() }}" class="btn btn-outline-secondary" style="height: 38px; line-height: 1;">
                                <i class="fas fa-times"></i> Clear
                            </a>
                        @endif
                    </div>
                </div>
                
                @if($showFilters && !empty($filters))
                    <div class="col-md-6">
                        <button class="btn btn-outline-primary" type="button" data-bs-toggle="collapse" data-bs-target="#filterCollapse" style="height: 38px; line-height: 1;">
                            <i class="fas fa-filter"></i> Filters
                        </button>
                    </div>
                @endif
            </div>
            
            @if($showFilters && !empty($filters))
                <div class="collapse mt-3" id="filterCollapse">
                    <div class="card card-body">
                        <div class="row">
                            @foreach($filters as $filter)
                                <div class="col-md-{{ $filter['width'] ?? '3' }}">
                                    <label for="{{ $filter['name'] }}" class="form-label">{{ $filter['label'] }}</label>
                                    @if($filter['type'] === 'select')
                                        <select class="form-select" name="{{ $filter['name'] }}" id="{{ $filter['name'] }}" style="height: 38px; line-height: 1;">
                                            <option value="">All {{ $filter['label'] }}</option>
                                            @foreach($filter['options'] as $value => $label)
                                                {{-- Compare as strings: option key '0' becomes int 0, and null == 0 would preselect it --}}
                                                <option value="{{ $value }}" {{ request()->filled($filter['name']) && (string) request($filter['name']) === (string) $value ? 'selected' : '' }}>
                                                    {{ $label }}
                                                </option>
                                            @endforeach
                                        </select>
                                    @elseif($filter['type'] === 'date')
                                        <input type="date" 
                                               class="form-control" 
                                               name="{{ $filter['name'] }}" 
                                               id="{{ $filter['name'] }}"
                                               value="{{ request($filter['name']) }}"
                                               style="height: 38px; line-height: 1;">
                                    @elseif($filter['type'] === 'number')
                                        <input type="number" 
                                               class="form-control" 
                                               name="{{ $filter['name'] }}" 
                                               id="{{ $filter['name'] }}"
                                               placeholder="{{ $filter['placeholder'] ?? '' }}"
                                               value="{{ request($filter['name']) }}"
                                               style="height: 38px; line-height: 1;">
                                    @endif
                                </div>
                            @endforeach
                        </div>
                        <div class="row mt-3">
                            <div class="col-12">
                                <button type="submit" class="btn btn-primary" style="height: 38px; line-height: 1;">
                                    <i class="fas fa-filter"></i> Apply Filters
                                </button>
                                <a href="{{ request()->url() }}" class="btn btn-outline-secondary" style="height: 38px; line-height: 1;">
                                    <i class="fas fa-times"></i> Clear All
                                </a>
                            </div>
                        </div>
                    </div>
                </div>
            @endif
        </form>
    </div>
</div>

<script>
document.addEventListener('DOMContentLoaded', function() {
    const searchForm = document.getElementById('searchForm');
    const tableContainer = document.getElementById('tableContainer');

    // Pages without an AJAX table (Sales, Barcodes, Stock Adjustments...) just reload with the new query
    const useAjax = !!tableContainer;

    const filterInputs = searchForm.querySelectorAll('select, input[type="date"], input[type="number"]');
    filterInputs.forEach(input => {
        input.addEventListener('change', function() {
            if (useAjax) {
                load(buildUrl());
            } else {
                searchForm.submit();
            }
        });
    });

    if (!useAjax) return;

    searchForm.addEventListener('submit', function(e) {
        e.preventDefault();
        load(buildUrl());
    });

    // Pagination links carry the current filters (withQueryString on the server)
    document.addEventListener('click', function(e) {
        const link = e.target.closest('.pagination a');
        if (!link || !link.href) return;
        e.preventDefault();
        load(link.href);
    });

    function buildUrl() {
        const params = new URLSearchParams();
        new FormData(searchForm).forEach(function(value, key) {
            if (String(value).trim() !== '') params.append(key, value);
        });
        const query = params.toString();
        return searchForm.action + (query ? '?' + query : '');
    }

    function paginationContainer() {
        let el = document.getElementById('paginationContainer') || document.getElementById('itemsPaginationFooter');
        if (!el) {
            el = document.createElement('div');
            el.className = 'card-footer d-flex justify-content-center';
            el.id = 'paginationContainer';
            tableContainer.insertAdjacentElement('afterend', el);
        }
        return el;
    }

    function load(url) {
        tableContainer.innerHTML = '<div class="text-center py-4"><i class="fas fa-spinner fa-spin fa-2x text-primary"></i><p class="mt-2">Loading...</p></div>';

        fetch(url, { headers: { 'X-Requested-With': 'XMLHttpRequest', 'Accept': 'application/json' } })
            .then(function(response) {
                if (!response.ok) throw new Error('HTTP ' + response.status);
                const contentType = response.headers.get('Content-Type') || '';
                return contentType.indexOf('application/json') !== -1 ? response.json() : response.text();
            })
            .then(function(data) {
                let tableHtml = '';
                let paginationHtml = '';
                if (data && typeof data === 'object') {
                    tableHtml = data.html || '';
                    paginationHtml = data.pagination || '';
                } else {
                    const doc = new DOMParser().parseFromString(String(data), 'text/html');
                    const newTable = doc.getElementById('tableContainer');
                    const newPagination = doc.getElementById('paginationContainer') || doc.getElementById('itemsPaginationFooter');
                    tableHtml = newTable ? newTable.innerHTML : '';
                    paginationHtml = newPagination ? newPagination.innerHTML : '';
                }
                tableContainer.innerHTML = tableHtml;
                paginationContainer().innerHTML = paginationHtml;
                window.history.pushState({}, '', url);
            })
            .catch(function(error) {
                console.error('Search error:', error);
                tableContainer.innerHTML = '<div class="text-center py-4 text-danger"><i class="fas fa-exclamation-triangle fa-2x"></i><p class="mt-2">Gagal memuat data. <a href="' + url + '">Muat ulang</a></p></div>';
            });
    }

    // Back/forward after an AJAX search: show the matching results
    window.addEventListener('popstate', function() {
        window.location.reload();
    });
});
</script>
