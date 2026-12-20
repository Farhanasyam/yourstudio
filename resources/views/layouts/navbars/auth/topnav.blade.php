<!-- Navbar -->
<nav class="navbar navbar-main navbar-expand-lg px-0 mx-4 shadow-none border-radius-xl
        " id="navbarBlur"
        data-scroll="false">
    <div class="container-fluid py-1 px-3">
        <nav aria-label="breadcrumb">
            <ol class="breadcrumb bg-transparent mb-0 pb-0 pt-1 px-0 me-sm-6 me-5">
                <li class="breadcrumb-item text-sm"><a class="text-white" href="{{ route('dashboard') }}">YourStudio</a></li>
                <li class="breadcrumb-item text-sm text-white active" aria-current="page">{{ $title ?? 'Dashboard' }}</li>
            </ol>
            <h1 class="h6 font-weight-bolder text-white mb-0">{{ $title ?? 'Dashboard' }}</h1>
        </nav>
        <div class="collapse navbar-collapse mt-sm-0 mt-2 me-md-0 me-sm-4" id="navbar">
            <ul class="navbar-nav justify-content-end align-items-center ms-md-auto gap-1">
                <li class="nav-item d-flex align-items-center">
                    <a href="{{ route('guide.index') }}" class="topnav-btn" aria-label="Panduan">
                        <i class="fas fa-circle-question" aria-hidden="true"></i>
                        <span class="d-sm-inline d-none">Panduan</span>
                    </a>
                </li>
                <li class="nav-item d-flex align-items-center">
                    <a href="{{ route('profile') }}" class="topnav-btn" aria-label="Profil: {{ auth()->user()->name }}">
                        <i class="fas fa-user" aria-hidden="true"></i>
                        <span class="d-sm-inline d-none">{{ auth()->user()->name }}</span>
                    </a>
                </li>
                <li class="nav-item d-xl-none d-flex align-items-center">
                    <button type="button" class="topnav-btn" id="iconNavbarSidenav" aria-controls="sidenav-main" aria-expanded="false" aria-label="Buka menu">
                        <span class="sidenav-toggler-inner">
                            <i class="sidenav-toggler-line bg-white"></i>
                            <i class="sidenav-toggler-line bg-white"></i>
                            <i class="sidenav-toggler-line bg-white"></i>
                        </span>
                    </button>
                </li>

                <li class="nav-item dropdown d-flex align-items-center">
                    <button type="button" class="topnav-btn position-relative" id="dropdownMenuButton"
                        data-bs-toggle="dropdown" aria-expanded="false" aria-label="Notifikasi">
                        <i class="fas fa-bell" aria-hidden="true"></i>
                        <span class="badge badge-sm position-absolute"
                              id="notification-count" style="display: none;">0</span>
                    </button>
                    <ul class="dropdown-menu dropdown-menu-end me-sm-n4"
                        aria-labelledby="dropdownMenuButton" id="notifications-dropdown">
                        <li class="notif-head d-flex justify-content-between align-items-center">
                            <h2 class="h6 font-weight-bold mb-0">Notifikasi</h2>
                            <button type="button" class="btn btn-link p-0 mb-0" id="mark-all-read" style="display: none;">
                                Tandai Semua Dibaca
                            </button>
                        </li>
                        <li id="notifications-list">
                            <div class="notif-empty"><i class="far fa-bell-slash"></i>Tidak ada notifikasi</div>
                        </li>
                        <li class="notif-foot">
                            <a class="dropdown-item" href="{{ route('notifications.index') }}">
                                Lihat semua notifikasi
                            </a>
                        </li>
                    </ul>
                </li>
                <li class="nav-item d-flex align-items-center">
                    <form method="post" action="{{ route('logout') }}" id="logout-form" class="m-0">
                        @csrf
                        <button type="submit" class="topnav-btn" aria-label="Keluar">
                            <i class="fas fa-right-from-bracket" aria-hidden="true"></i>
                            <span class="d-sm-inline d-none">Keluar</span>
                        </button>
                    </form>
                </li>
            </ul>
        </div>
    </div>
</nav>
@include('layouts.navbars.auth.section-tabs')

<style>
    /* Notification menu. Text colors use the theme ink; coral stays a marker only (3:1 on white). */
    #notifications-dropdown { width: 360px; max-width: calc(100vw - 24px); padding: 0 !important; overflow: hidden; }
    #notifications-dropdown h2, #notifications-dropdown .notif-title { color: var(--ys-ink) !important; }
    #notifications-dropdown .notif-head { padding: 14px 16px; border-bottom: 1px solid var(--ys-line); }
    #notifications-dropdown .notif-head h2 { font-size: .95rem; }
    #notifications-dropdown .notif-head .btn-link { color: var(--ys-brand); font-size: .8rem; font-weight: 700; min-height: 32px; }
    #notifications-dropdown #notifications-list { max-height: 380px; overflow-y: auto; padding: 8px; }
    #notifications-dropdown .dropdown-item { white-space: normal; border-radius: var(--ys-radius); padding: 10px; }
    #notifications-dropdown .notif-text { color: var(--ys-muted); font-size: .8rem; line-height: 1.45; margin: 0; }
    #notifications-dropdown .notif-time { color: var(--ys-muted); font-size: .75rem; margin: 4px 0 0; }
    #notifications-dropdown .notif-empty { text-align: center; padding: 28px 12px; color: var(--ys-muted); font-size: .85rem; }
    #notifications-dropdown .notif-empty i { display: block; font-size: 1.6rem; margin-bottom: 8px; color: #cdbfae; }
    #notifications-dropdown .notif-error { color: var(--ys-danger); }
    /* Stock alert: the coral edge marks a real state (items running out), pinned above notifications */
    #notifications-dropdown .notif-stock { display: flex; gap: 12px; align-items: flex-start; background: var(--ys-warning-soft); border-left: 4px solid var(--ys-accent); }
    #notifications-dropdown .notif-stock:hover { background: #f7e7c8; }
    #notifications-dropdown .notif-stock .notif-title { font-size: .875rem; font-weight: 700; margin-bottom: 2px; }
    #notifications-dropdown .notif-stock .notif-link { color: var(--ys-brand); font-size: .8rem; font-weight: 700; margin-top: 6px; display: inline-block; text-decoration: underline; }
    #notifications-dropdown .notif-icon { width: 36px; height: 36px; flex-shrink: 0; border-radius: var(--ys-radius); display: flex; align-items: center; justify-content: center; color: #fff; }
    #notifications-dropdown .notif-icon i { color: #fff !important; }
    #notifications-dropdown .notif-foot { border-top: 1px solid var(--ys-line); }
    #notifications-dropdown .notif-foot a { color: var(--ys-brand); font-weight: 700; font-size: .85rem; padding: 12px; text-align: center; border-radius: 0; }
    #notifications-dropdown .notif-foot a:hover { background: var(--ys-paper); }
</style>

<script>
document.addEventListener('DOMContentLoaded', function () {
    const csrf = document.querySelector('meta[name="csrf-token"]').getAttribute('content');
    const list = document.getElementById('notifications-list');
    const countBadge = document.getElementById('notification-count');
    const markAllBtn = document.getElementById('mark-all-read');
    const BADGE_COLORS = ['primary', 'secondary', 'success', 'warning', 'danger', 'info', 'dark'];
    let pollTimer = null;

    // Notification text can contain names typed on the public sign-up form: never insert it as HTML.
    function esc(value) {
        return String(value ?? '').replace(/[&<>"']/g, c => ({ '&': '&amp;', '<': '&lt;', '>': '&gt;', '"': '&quot;', "'": '&#39;' }[c]));
    }
    // Only same-site paths or http(s) URLs are followed
    function safeUrl(url) {
        if (!url) return '';
        try {
            const u = new URL(url, window.location.origin);
            return (u.protocol === 'http:' || u.protocol === 'https:') ? u.href : '';
        } catch (e) { return ''; }
    }
    function safeIcon(icon) {
        return /^[a-z0-9 -]+$/i.test(icon || '') ? icon : 'fas fa-bell';
    }

    function getJson(url, options) {
        return fetch(url, Object.assign({ headers: { 'Accept': 'application/json' } }, options)).then(r => {
            // Session expired: the server answers with a login redirect or 401/419
            if (r.status === 401 || r.status === 419 || r.redirected) {
                clearInterval(pollTimer);
                throw new Error('session');
            }
            if (!r.ok) throw new Error('http ' + r.status);
            return r.json();
        });
    }

    function post(url) {
        return getJson(url, {
            method: 'POST',
            headers: { 'Accept': 'application/json', 'Content-Type': 'application/json', 'X-CSRF-TOKEN': csrf }
        });
    }

    markAllBtn.addEventListener('click', function () {
        post('{{ route("notifications.mark-all-read") }}').then(loadNotifications).catch(showError);
    });

    function showError(err) {
        list.innerHTML = err && err.message === 'session'
            ? '<div class="notif-empty notif-error"><i class="fas fa-lock"></i>Sesi berakhir. Muat ulang halaman untuk masuk lagi.</div>'
            : '<div class="notif-empty notif-error"><i class="fas fa-triangle-exclamation"></i>Notifikasi gagal dimuat. Coba lagi sebentar.</div>';
    }

    function loadNotifications() {
        getJson('{{ route("api.notifications.unread-count") }}').then(data => {
            if (data.count > 0) {
                countBadge.textContent = data.count > 99 ? '99+' : data.count;
                countBadge.style.display = 'inline-block';
                countBadge.setAttribute('aria-label', data.count + ' notifikasi belum dibaca');
            } else {
                countBadge.style.display = 'none';
            }
        }).catch(() => {});

        getJson('{{ route("api.notifications") }}').then(data => {
            // "Mark all as read" only concerns real notifications; the stock alert stays until items are restocked
            markAllBtn.style.display = data.notifications.length > 0 ? 'block' : 'none';

            const alert = data.stock_alert;
            const alertHtml = alert ? `
                <a class="dropdown-item notif-stock mb-2" href="${esc(safeUrl(alert.action_url))}">
                    <span class="notif-icon bg-gradient-${alert.out_count > 0 ? 'danger' : 'warning'}"><i class="fas fa-box-open" aria-hidden="true"></i></span>
                    <span class="d-block">
                        <span class="notif-title d-block">${esc(alert.title)}</span>
                        <span class="notif-text d-block">${esc(alert.message)}</span>
                        <span class="notif-link">Lihat barang</span>
                    </span>
                </a>` : '';

            if (data.notifications.length === 0) {
                list.innerHTML = alertHtml || '<div class="notif-empty"><i class="far fa-bell-slash" aria-hidden="true"></i>Tidak ada notifikasi baru</div>';
                return;
            }

            list.innerHTML = alertHtml + data.notifications.map(n => {
                const d = n.data || {};
                const color = BADGE_COLORS.includes(d.color) ? d.color : 'primary';
                return `
                    <button type="button" class="dropdown-item notification-item d-flex gap-3 align-items-start text-start"
                            data-notification-id="${esc(n.id)}" data-action-url="${esc(safeUrl(d.action_url))}">
                        <span class="notif-icon bg-gradient-${color}"><i class="${safeIcon(d.icon)}" aria-hidden="true"></i></span>
                        <span class="d-block">
                            <span class="notif-title d-block font-weight-bold text-sm">${esc(d.title)}</span>
                            <span class="notif-text d-block">${esc(d.message)}</span>
                            <span class="notif-time d-block">${esc(getTimeAgo(n.created_at))}</span>
                        </span>
                    </button>`;
            }).join('');

            list.querySelectorAll('.notification-item').forEach(item => {
                item.addEventListener('click', function () {
                    const id = encodeURIComponent(this.dataset.notificationId);
                    const actionUrl = this.dataset.actionUrl;
                    post(`/notifications/${id}/mark-read-ajax`).then(res => {
                        if (actionUrl) {
                            window.location.href = actionUrl;
                        } else {
                            loadNotifications();
                        }
                    }).catch(showError);
                });
            });
        }).catch(showError);
    }

    function getTimeAgo(dateString) {
        const diff = Math.floor((Date.now() - new Date(dateString)) / 1000);
        if (diff < 60) return 'Baru saja';
        if (diff < 3600) return `${Math.floor(diff / 60)} menit yang lalu`;
        if (diff < 86400) return `${Math.floor(diff / 3600)} jam yang lalu`;
        return `${Math.floor(diff / 86400)} hari yang lalu`;
    }

    loadNotifications();
    pollTimer = setInterval(function () {
        if (!document.hidden) loadNotifications();
    }, 30000);
});
</script>
<!-- End Navbar -->
