<?php

namespace App\Http\Controllers;

use Illuminate\Http\Request;
use Illuminate\Validation\Rule;
use Illuminate\Support\Facades\Hash;


class UserProfileController extends Controller
{
    public function show()
    {
        return view('pages.user-profile');
    }

    public function update(Request $request)
    {
        $user = auth()->user();
        
        $attributes = $request->validate([
            'name' => ['required', 'string', 'max:255'],
            'email' => ['required', 'email', 'max:255', Rule::unique('users')->ignore($user->id)],
            // Checked before anything is saved, so a wrong password changes nothing
            'current_password' => $request->filled('new_password') ? ['required', 'current_password'] : ['nullable'],
            'new_password' => ['nullable', 'string', 'min:8', 'confirmed'],
        ], ['current_password.current_password' => 'Current password is incorrect']);



        // Update basic info
        $user->update([
            'name' => $attributes['name'],
            'email' => $attributes['email'],
        ]);

        // Update password if provided
        if ($request->filled('new_password')) {
            $user->update([
                'password' => Hash::make($attributes['new_password'])
            ]);
        }



        return back()->with('success', 'Profile successfully updated');
    }
}
