<?php

namespace App\Http\Controllers;

use App\Http\Requests\ProfileUpdateRequest;
use App\Models\User;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Arr;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Redirect;
use Illuminate\Support\Facades\Storage;
use Illuminate\View\View;

class ProfileController extends Controller
{
    /**
     * Display the user's profile form.
     */
    public function edit(Request $request): View
    {
        return view('profile.edit', [
            'user' => $request->user(),
        ]);
    }

    /**
     * Update the user's profile information.
     */
    public function update(ProfileUpdateRequest $request): RedirectResponse
    {
        $allowedData = Arr::only($request->validated(), ['name', 'email', 'phone']);
        $user = $request->user();

        // Hapus foto lama jika user memilih "Hapus Foto"
        if ($request->boolean('remove_photo') && $user->profile_photo) {
            Storage::disk('local')->delete($user->profile_photo);
            $allowedData['profile_photo'] = null;
        }

        // Simpan foto profil baru ke disk 'local' (storage/app/private/profile-photos)
        if ($request->hasFile('profile_photo')) {
            if ($user->profile_photo) {
                Storage::disk('local')->delete($user->profile_photo);
            }
            $allowedData['profile_photo'] = $request->file('profile_photo')->store('profile-photos', 'local');
        }

        $user->fill($allowedData);

        if ($user->isDirty('email')) {
            $user->email_verified_at = null;
        }

        $user->save();

        return Redirect::route('profile.edit')->with('status', 'profile-updated');
    }

    /**
     * Delete the user's account.
     */
    public function destroy(Request $request): RedirectResponse
    {
        $request->validateWithBag('userDeletion', [
            'password' => ['required', 'current_password'],
        ]);

        $user = $request->user();

        Auth::logout();

        if ($user->profile_photo && Storage::disk('local')->exists($user->profile_photo)) {
            Storage::disk('local')->delete($user->profile_photo);
        }

        $user->delete();

        $request->session()->invalidate();
        $request->session()->regenerateToken();

        return Redirect::to('/');
    }

    public function showPhoto(User $user)
    {
        if (! $user->profile_photo || ! Storage::disk('local')->exists($user->profile_photo)) {
            abort(404);
        }

        return response()->file(Storage::disk('local')->path($user->profile_photo), [
            'Cache-Control' => 'private, no-cache, must-revalidate',
        ]);
    }
}