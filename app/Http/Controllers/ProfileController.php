<?php

namespace App\Http\Controllers;

use App\Http\Requests\ProfileUpdateRequest;
use Illuminate\Contracts\Auth\MustVerifyEmail;
use Illuminate\Database\QueryException;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Redirect;
use Illuminate\Validation\ValidationException;
use Inertia\Inertia;
use Inertia\Response;

class ProfileController extends Controller
{
    /**
     * Display the user's profile form.
     */
    public function edit(Request $request): Response
    {
        return Inertia::render('Profile/Edit', [
            'mustVerifyEmail' => $request->user() instanceof MustVerifyEmail,
            'status' => session('status'),
        ]);
    }

    /**
     * Update the user's profile information.
     */
    public function update(ProfileUpdateRequest $request): RedirectResponse
    {
        $request->user()->fill($request->validated());

        if ($request->user()->isDirty('email')) {
            $request->user()->email_verified_at = null;
        }

        $request->user()->save();

        return Redirect::route('profile.edit');
    }

    /**
     * Delete the user's account.
     */
    public function destroy(Request $request): RedirectResponse
    {
        $request->validate([
            'password' => ['required', 'current_password'],
        ]);

        $user = $request->user();

        // Tolak hapus permanen sebelum logout agar jejak audit tidak terputus (restrictOnDelete).
        if (
            $user->stockUsages()->exists()
            || $user->reportedWasteLogs()->exists()
            || $user->approvedWasteLogs()->exists()
        ) {
            throw ValidationException::withMessages([
                'account' => 'Akun tidak dapat dihapus karena masih memiliki riwayat transaksi stok atau laporan bahan rusak untuk menjaga jejak audit.',
            ]);
        }

        Auth::logout();

        try {
            $user->delete();
        } catch (QueryException) {
            Auth::login($user);

            throw ValidationException::withMessages([
                'account' => 'Akun tidak dapat dihapus karena masih terhubung dengan catatan audit transaksi.',
            ]);
        }

        $request->session()->invalidate();
        $request->session()->regenerateToken();

        Inertia::encryptHistory(false);
        Inertia::clearHistory();

        return Redirect::to('/');
    }
}
