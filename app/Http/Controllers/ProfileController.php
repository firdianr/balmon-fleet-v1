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
use Throwable;

class ProfileController extends Controller
{
    public function edit(Request $request): View
    {
        return view('profile.edit', [
            'user' => $request->user(),
        ]);
    }

    /**
     * Menampilkan foto profil private milik pengguna (khusus user terautentikasi).
     */
    public function showPhoto(User $user)
    {
        if (!$user->profile_photo || !Storage::disk('local')->exists($user->profile_photo)) {
            abort(404);
        }

        return response()->file(Storage::disk('local')->path($user->profile_photo), [
            'Cache-Control'          => 'private, max-age=3600',
            'X-Content-Type-Options' => 'nosniff',
        ]);
    }

    public function update(ProfileUpdateRequest $request): RedirectResponse
    {
        $allowedData = Arr::only($request->validated(), ['name', 'email', 'phone']);
        $user = $request->user();

        $oldPhoto = $user->profile_photo;
        $newPhoto = null;
        $shouldDeleteOld = false;

        if ($request->hasFile('profile_photo')) {
            $newPhoto = $request->file('profile_photo')->store('profile-photos', 'local');
            $allowedData['profile_photo'] = $newPhoto;
            $shouldDeleteOld = (bool) $oldPhoto;
        } elseif ($request->boolean('remove_photo') && $oldPhoto) {
            $allowedData['profile_photo'] = null;
            $shouldDeleteOld = true;
        }

        $user->fill($allowedData);

        if ($user->isDirty('email')) {
            $user->email_verified_at = null;
        }

        try {
            $user->save();
        } catch (Throwable $e) {
            if ($newPhoto && Storage::disk('local')->exists($newPhoto)) {
                Storage::disk('local')->delete($newPhoto);
            }
            throw $e;
        }

        if ($shouldDeleteOld && $oldPhoto && Storage::disk('local')->exists($oldPhoto)) {
            Storage::disk('local')->delete($oldPhoto);
        }

        return Redirect::route('profile.edit')->with('status', 'profile-updated');
    }

    // public function destroy(Request $request): RedirectResponse
    // {
    //     $request->validateWithBag('userDeletion', [
    //         'password' => ['required', 'current_password'],
    //     ]);

    //     $user = $request->user();

    //     Auth::logout();

    //     $user->delete();

    //     $request->session()->invalidate();
    //     $request->session()->regenerateToken();

    //     return Redirect::to('/');
    // }
}