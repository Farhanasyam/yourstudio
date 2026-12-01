<?php

namespace App\Http\Controllers;

// use App\Http\Requests\RegisterRequest;
use App\Models\User;
use App\Notifications\NewUserRegistrationNotification;

class RegisterController extends Controller
{
    public function create()
    {
        return view('auth.register');
    }

    public function store()
    {
        $attributes = request()->validate([
            'name' => 'required|max:255|min:2',
            'email' => 'required|email|max:255|unique:users,email',
            'password' => 'required|min:8|max:255',
            'role' => 'required|in:admin,kasir',
            'terms' => 'required'
        ], [
            'name.required' => 'Nama wajib diisi.',
            'name.min' => 'Nama minimal 2 karakter.',
            'name.max' => 'Nama maksimal 255 karakter.',
            'email.required' => 'Email wajib diisi.',
            'email.email' => 'Format email tidak valid.',
            'email.unique' => 'Email ini sudah terdaftar. Silakan masuk, atau hubungi Super Admin.',
            'password.required' => 'Password wajib diisi.',
            'password.min' => 'Password minimal 8 karakter.',
            'role.required' => 'Pilih peran Anda.',
            'role.in' => 'Peran tidak valid.',
            'terms.required' => 'Centang kotak ini untuk melanjutkan.',
        ]);
        
        // Hash password
        $attributes['password'] = bcrypt($attributes['password']);
        
        // Set default approval status
        $attributes['approval_status'] = 'pending';
        $attributes['is_active'] = true;
        
        $user = User::create($attributes);

        // Let super admins know there is an account waiting for approval
        foreach (User::where('role', 'superadmin')->get() as $superAdmin) {
            $superAdmin->notify(new NewUserRegistrationNotification($user));
        }
        
        // Don't auto login, redirect to pending approval page
        return redirect('/login')->with('success', 
            'Registrasi berhasil! Akun Anda sedang menunggu persetujuan dari Super Admin. Anda akan dapat login setelah akun disetujui.'
        );
    }
}
