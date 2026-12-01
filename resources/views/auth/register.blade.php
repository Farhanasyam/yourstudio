@extends('layouts.app')

@section('content')
    <div class="auth-page">
        <aside class="auth-brand" aria-hidden="true">
            <img src="/img/yourstudio.png" alt="" width="340" height="340">
            <p>Akun baru bisa dipakai setelah disetujui Super Admin.</p>
        </aside>

        <main class="auth-main">
            <div class="auth-form">
                <img src="/img/yourstudio.png" alt="YourStudio" class="auth-logo-sm" width="88" height="88">
                <h1>Daftar akun</h1>
                <p class="auth-lead">Untuk staf YourStudio. Setelah mendaftar, tunggu persetujuan Super Admin sebelum masuk.</p>

                <form method="POST" action="{{ route('register.perform') }}" novalidate>
                    @csrf
                    <div class="mb-3">
                        <label class="form-label" for="name">Nama lengkap</label>
                        <input type="text" name="name" id="name" class="form-control @error('name') is-invalid @enderror"
                               value="{{ old('name') }}" autocomplete="name" required autofocus
                               @error('name') aria-describedby="name-error" @enderror>
                        @error('name') <p class="invalid-msg" id="name-error">{{ $message }}</p> @enderror
                    </div>

                    <div class="mb-3">
                        <label class="form-label" for="email">Email</label>
                        <input type="email" name="email" id="email" class="form-control @error('email') is-invalid @enderror"
                               value="{{ old('email') }}" autocomplete="email" required
                               @error('email') aria-describedby="email-error" @enderror>
                        @error('email') <p class="invalid-msg" id="email-error">{{ $message }}</p> @enderror
                    </div>

                    <div class="mb-3">
                        <label class="form-label" for="password">Password <span class="text-muted fw-normal">(min. 8 karakter)</span></label>
                        <div class="password-field">
                            <input type="password" name="password" id="password" class="form-control @error('password') is-invalid @enderror"
                                   autocomplete="new-password" minlength="8" required
                                   @error('password') aria-describedby="password-error" @enderror>
                            <button type="button" class="password-toggle" id="togglePassword" aria-label="Tampilkan password" aria-pressed="false">
                                <i class="fas fa-eye" aria-hidden="true"></i>
                            </button>
                        </div>
                        @error('password') <p class="invalid-msg" id="password-error">{{ $message }}</p> @enderror
                    </div>

                    <div class="mb-3">
                        <label class="form-label" for="role">Peran</label>
                        <select name="role" id="role" class="form-select @error('role') is-invalid @enderror" required
                                @error('role') aria-describedby="role-error" @enderror>
                            <option value="">Pilih peran</option>
                            <option value="kasir" {{ old('role') == 'kasir' ? 'selected' : '' }}>Kasir</option>
                            <option value="admin" {{ old('role') == 'admin' ? 'selected' : '' }}>Admin</option>
                        </select>
                        @error('role') <p class="invalid-msg" id="role-error">{{ $message }}</p> @enderror
                    </div>

                    <div class="form-check">
                        <input class="form-check-input @error('terms') is-invalid @enderror" type="checkbox" name="terms" id="terms" value="1"
                               {{ old('terms') ? 'checked' : '' }} @error('terms') aria-describedby="terms-error" @enderror>
                        <label class="form-check-label" for="terms">
                            Saya mengerti akun ini baru bisa dipakai setelah disetujui Super Admin.
                        </label>
                        @error('terms') <p class="invalid-msg" id="terms-error">{{ $message }}</p> @enderror
                    </div>

                    <button type="submit" class="btn btn-primary btn-submit">Daftar</button>
                </form>

                <p class="auth-switch">Sudah punya akun? <a href="{{ route('login') }}">Masuk</a></p>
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
