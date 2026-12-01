@extends('layouts.app')

@section('content')
    <div class="auth-page">
        <aside class="auth-brand" aria-hidden="true">
            <img src="/img/yourstudio.png" alt="" width="340" height="340">
            <p>Kasir, stok, dan laporan toko dalam satu tempat.</p>
        </aside>

        <main class="auth-main">
            <div class="auth-form">
                <img src="/img/yourstudio.png" alt="YourStudio" class="auth-logo-sm" width="88" height="88">
                <h1>Masuk</h1>
                <p class="auth-lead">Pakai email dan password akun YourStudio Anda.</p>

                @if (session('success'))
                    <div class="alert alert-success text-sm" role="status">{{ session('success') }}</div>
                @endif
                @if (session('error'))
                    <div class="alert alert-danger text-sm" role="alert">{{ session('error') }}</div>
                @endif

                <form method="POST" action="{{ route('login.perform') }}" novalidate>
                    @csrf
                    <div class="mb-3">
                        <label class="form-label" for="email">Email</label>
                        <input type="email" name="email" id="email" class="form-control @error('email') is-invalid @enderror"
                               value="{{ old('email') }}" autocomplete="username" required autofocus
                               @error('email') aria-describedby="email-error" @enderror>
                        @error('email') <p class="invalid-msg" id="email-error">{{ $message }}</p> @enderror
                    </div>

                    <div class="mb-3">
                        <label class="form-label" for="password">Password</label>
                        <div class="password-field">
                            <input type="password" name="password" id="password" class="form-control @error('password') is-invalid @enderror"
                                   autocomplete="current-password" required
                                   @error('password') aria-describedby="password-error" @enderror>
                            <button type="button" class="password-toggle" id="togglePassword" aria-label="Tampilkan password" aria-pressed="false">
                                <i class="fas fa-eye" aria-hidden="true"></i>
                            </button>
                        </div>
                        @error('password') <p class="invalid-msg" id="password-error">{{ $message }}</p> @enderror
                    </div>

                    <div class="form-check">
                        <input class="form-check-input" name="remember" type="checkbox" id="rememberMe">
                        <label class="form-check-label" for="rememberMe">Ingat saya di perangkat ini</label>
                    </div>

                    <button type="submit" class="btn btn-primary btn-submit">Masuk</button>
                </form>

                <p class="auth-note">Lupa password? Hubungi Super Admin untuk mengatur ulang.</p>
                <p class="auth-switch">Belum punya akun? <a href="{{ route('register') }}">Daftar di sini</a></p>
            </div>
        </main>
    </div>
@endsection

@push('scripts')
    <script>
        document.getElementById('togglePassword').addEventListener('click', function () {
            const input = document.getElementById('password');
            const show = input.type === 'password';
            input.type = show ? 'text' : 'password';
            this.setAttribute('aria-pressed', show ? 'true' : 'false');
            this.setAttribute('aria-label', show ? 'Sembunyikan password' : 'Tampilkan password');
            this.querySelector('i').className = show ? 'fas fa-eye-slash' : 'fas fa-eye';
        });
    </script>
@endpush
