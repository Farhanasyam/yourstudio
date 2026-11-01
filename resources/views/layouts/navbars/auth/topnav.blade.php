<!-- Navbar -->
<nav class="navbar navbar-main navbar-expand-lg px-0 mx-4 shadow-none border-radius-xl
        " id="navbarBlur"
        data-scroll="false">
    <div class="container-fluid py-1 px-3">
        <nav aria-label="breadcrumb">
            <ol class="breadcrumb bg-transparent mb-0 pb-0 pt-1 px-0 me-sm-6 me-5">
                <li class="breadcrumb-item text-sm"><a class="opacity-5 text-white" href="{{ route('dashboard') }}">Pages</a></li>
                <li class="breadcrumb-item text-sm text-white active" aria-current="page">{{ $title ?? 'Dashboard' }}</li>
            </ol>
            <h6 class="font-weight-bolder text-white mb-0">{{ $title ?? 'Dashboard' }}</h6>
        </nav>
        <div class="collapse navbar-collapse mt-sm-0 mt-2 me-md-0 me-sm-4" id="navbar">
            <ul class="navbar-nav justify-content-end ms-md-auto">
                <li class="nav-item d-flex align-items-center me-3">
                    <a href="{{ route('profile') }}" class="nav-link text-white font-weight-bold px-0">
                        <i class="fas fa-user me-sm-1"></i>
                        <span class="d-sm-inline d-none">{{ auth()->user()->name }}</span>
                    </a>
                </li>
                <li class="nav-item d-xl-none ps-3 d-flex align-items-center">
                    <a href="javascript:;" class="nav-link text-white p-0" id="iconNavbarSidenav">
                        <div class="sidenav-toggler-inner">
                            <i class="sidenav-toggler-line bg-white"></i>
                            <i class="sidenav-toggler-line bg-white"></i>
                            <i class="sidenav-toggler-line bg-white"></i>
                        </div>
                    </a>
                </li>

                <li class="nav-item dropdown pe-2 d-flex align-items-center mx-3">
                    <a href="javascript:;" class="nav-link text-white p-0 position-relative" id="dropdownMenuButton"
                        data-bs-toggle="dropdown" aria-expanded="false">
                        <i class="fas fa-bell cursor-pointer"></i>
                        <span class="badge badge-sm bg-gradient-danger position-absolute top-0 start-100 translate-middle rounded-pill" 
                              id="notification-count" style="display: none;">0</span>
                    </a>
                    <ul class="dropdown-menu dropdown-menu-end me-sm-n4"
                        aria-labelledby="dropdownMenuButton" id="notifications-dropdown">
                        <li class="notif-head d-flex justify-content-between align-items-center">
                            <h6 class="font-weight-bold mb-0"><i class="fas fa-bell me-2" style="color:#f4645f"></i>Notifikasi</h6>
                            <button class="btn btn-link p-0 mb-0" id="mark-all-read" style="display: none;">
                                Tandai Semua Dibaca
                            </button>
                        </li>
                        <li id="notifications-list">
                            <div class="notif-empty"><i class="far fa-bell-slash"></i>Tidak ada notifikasi</div>
                        </li>
                        <li class="notif-foot">
                            <a class="dropdown-item" href="{{ route('notifications.index') }}">
                                Lihat Semua Notifikasi <i class="fas fa-arrow-right ms-1"></i>
                            </a>
                        </li>
                    </ul>
                </li>
                <li class="nav-item d-flex align-items-center ms-3">
                    <form role="form" method="post" action="{{ route('logout') }}" id="logout-form">
                        @csrf
                        <a href="{{ route('logout') }}"
                            onclick="event.preventDefault(); var f = document.getElementById('logout-form'); f.requestSubmit ? f.requestSubmit() : f.submit();"
                            class="nav-link text-white font-weight-bold px-0">
                            <i class="fas fa-sign-out-alt me-sm-1"></i>
                            <span class="d-sm-inline d-none">Logout</span>
                        </a>
                    </form>
                </li>
            </ul>
        </div>
    </div>
</nav>

<style>
    /* The navbar theme turns headings white; inside the white dropdown they must be dark */
    #notifications-dropdown { width: 360px; max-width: calc(100vw - 24px); padding: 0 !important; overflow: hidden; border-radius: 1rem; box-shadow: 0 12px 32px rgba(0,0,0,.14); }
    #notifications-dropdown h6, #notifications-dropdown .notif-title { color: #344767 !important; }
    #notifications-dropdown .notif-head { padding: 14px 16px; border-bottom: 1px solid #eef0f3; }
    #notifications-dropdown .notif-head h6 { font-size: .95rem; }
    #notifications-dropdown .notif-head .btn-link { color: #f4645f; font-size: .78rem; font-weight: 600; }
    #notifications-dropdown #notifications-list { max-height: 380px; overflow-y: auto; padding: 8px; }
    #notifications-dropdown .dropdown-item { white-space: normal; border-radius: .75rem; padding: 10px; }
    #notifications-dropdown .dropdown-item:hover { background: #f6f7f9; }
    #notifications-dropdown .notif-text { color: #67748e; font-size: .8rem; line-height: 1.45; margin: 0; }
    #notifications-dropdown .notif-time { color: #a0a8b8; font-size: .72rem; margin: 4px 0 0; }
    #notifications-dropdown .notif-empty { text-align: center; padding: 28px 12px; color: #a0a8b8; font-size: .85rem; }
    #notifications-dropdown .notif-empty i { display: block; font-size: 1.6rem; margin-bottom: 8px; color: #d2d6de; }
    #notifications-dropdown .notif-stock { display: flex; gap: 12px; align-items: flex-start; background: #fff4ec; border: 1px solid #ffe0cc; border-left: 4px solid #f4645f; }
    #notifications-dropdown .notif-stock:hover { background: #ffede0; }
    #notifications-dropdown .notif-stock .notif-title { font-size: .875rem; font-weight: 700; margin-bottom: 2px; }
    #notifications-dropdown .notif-stock .notif-link { color: #f4645f; font-size: .78rem; font-weight: 700; margin-top: 6px; display: inline-block; }
    #notifications-dropdown .notif-icon { width: 36px; height: 36px; flex-shrink: 0; border-radius: 10px; display: flex; align-items: center; justify-content: center; color: #fff; }
    #notifications-dropdown .notif-icon i { color: #fff !important; }
    #notifications-dropdown .notif-foot { border-top: 1px solid #eef0f3; }
    #notifications-dropdown .notif-foot a { color: #344767; font-weight: 600; font-size: .85rem; padding: 12px; text-align: center; border-radius: 0; }
    #notifications-dropdown .notif-foot a:hover { background: #f6f7f9; color: #f4645f; }
</style>

<script>
document.addEventListener('DOMContentLoaded', function() {
    // Load notifications on page load
    loadNotifications();
    
    // Reload notifications every 30 seconds
    setInterval(loadNotifications, 30000);
    
    // Mark all as read functionality
    document.getElementById('mark-all-read').addEventListener('click', function() {
        fetch('{{ route("notifications.mark-all-read") }}', {
            method: 'POST',
            headers: {
                'Content-Type': 'application/json',
                'X-CSRF-TOKEN': document.querySelector('meta[name="csrf-token"]').getAttribute('content')
            }
        })
        .then(response => response.json())
        .then(data => {
            if (data.success) {
                loadNotifications();
            }
        });
    });
    
    function loadNotifications() {
        // Get unread count
        fetch('{{ route("api.notifications.unread-count") }}')
        .then(response => response.json())
        .then(data => {
            const countBadge = document.getElementById('notification-count');
            const markAllBtn = document.getElementById('mark-all-read');
            
            if (data.count > 0) {
                countBadge.textContent = data.count;
                countBadge.style.display = 'block';
            } else {
                countBadge.style.display = 'none';
            }
        });

        // Get notifications
        fetch('{{ route("api.notifications") }}')
        .then(response => response.json())
        .then(data => {
            const notificationsList = document.getElementById('notifications-list');
            // "Mark all as read" only concerns real notifications; the stock alert stays until items are restocked
            document.getElementById('mark-all-read').style.display = data.notifications.length > 0 ? 'block' : 'none';

            // Current stock state, pinned on top
            const alert = data.stock_alert;
            const alertHtml = alert ? `
                <a class="dropdown-item notif-stock mb-2" href="${alert.action_url}">
                    <span class="notif-icon bg-gradient-${alert.out_count > 0 ? 'danger' : 'warning'}"><i class="fas fa-box-open"></i></span>
                    <span class="d-block">
                        <span class="notif-title d-block">${alert.title}</span>
                        <span class="notif-text d-block">${alert.message}</span>
                        <span class="notif-link">Lihat barang <i class="fas fa-arrow-right ms-1"></i></span>
                    </span>
                </a>` : '';

            if (data.notifications.length === 0) {
                notificationsList.innerHTML = alertHtml || `
                    <div class="notif-empty"><i class="far fa-bell-slash"></i>Tidak ada notifikasi baru</div>
                `;
            } else {
                notificationsList.innerHTML = alertHtml + data.notifications.map(notification => {
                    const notificationData = notification.data;
                    const timeAgo = getTimeAgo(notification.created_at);

                    return `
                        <a class="dropdown-item notification-item d-flex gap-3 align-items-start"
                           href="javascript:;"
                           data-notification-id="${notification.id}"
                           data-action-url="${notificationData.action_url || ''}">
                            <span class="notif-icon bg-gradient-${notificationData.color || 'primary'}">
                                <i class="${notificationData.icon || 'fa fa-bell'}"></i>
                            </span>
                            <span class="d-block">
                                <span class="notif-title d-block font-weight-bold text-sm">${notificationData.title}</span>
                                <span class="notif-text d-block">${notificationData.message}</span>
                                <span class="notif-time d-block"><i class="far fa-clock me-1"></i>${timeAgo}</span>
                            </span>
                        </a>
                    `;
                }).join('');
                
                // Add click handlers to notification items
                document.querySelectorAll('.notification-item').forEach(item => {
                    item.addEventListener('click', function() {
                        const notificationId = this.getAttribute('data-notification-id');
                        const actionUrl = this.getAttribute('data-action-url');
                        
                        // Mark as read
                        fetch(`/notifications/${notificationId}/mark-read-ajax`, {
                            method: 'POST',
                            headers: {
                                'Content-Type': 'application/json',
                                'X-CSRF-TOKEN': document.querySelector('meta[name="csrf-token"]').getAttribute('content')
                            }
                        })
                        .then(response => response.json())
                        .then(data => {
                            if (data.success && actionUrl) {
                                window.location.href = actionUrl;
                            }
                        });
                    });
                });
            }
        });
    }
    
    function getTimeAgo(dateString) {
        const now = new Date();
        const date = new Date(dateString);
        const diffInSeconds = Math.floor((now - date) / 1000);
        
        if (diffInSeconds < 60) {
            return 'Baru saja';
        } else if (diffInSeconds < 3600) {
            const minutes = Math.floor(diffInSeconds / 60);
            return `${minutes} menit yang lalu`;
        } else if (diffInSeconds < 86400) {
            const hours = Math.floor(diffInSeconds / 3600);
            return `${hours} jam yang lalu`;
        } else {
            const days = Math.floor(diffInSeconds / 86400);
            return `${days} hari yang lalu`;
        }
    }
});
</script>
<!-- End Navbar -->
