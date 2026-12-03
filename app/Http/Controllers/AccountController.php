<?php

namespace App\Http\Controllers;

use App\Models\User;
use App\Services\Ledger;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;
use Illuminate\Validation\ValidationException;

class AccountController extends Controller
{
    public function register(Request $request)
    {
        $data = $request->validate([
            'household' => 'required|string|max:120',
            'name' => 'required|string|max:100',
            'email' => 'required|email|max:190|unique:users',
            'password' => 'required|string|min:8|max:72|confirmed',
        ]);
        $user = DB::transaction(function () use ($data) {
            $household = DB::table('households')->insertGetId(['name' => $data['household']]);

            return $this->createUser($data, $household, 'suami', false);
        });
        Auth::login($user);
        $request->session()->regenerate();

        return redirect()->route('dashboard');
    }

    public function login(Request $request)
    {
        $credentials = $request->validate(['email' => 'required|email', 'password' => 'required|string']);
        if (! Auth::attempt($credentials)) {
            throw ValidationException::withMessages(['email' => 'Email atau kata sandi tidak cocok.']);
        }
        $request->session()->regenerate();

        return redirect()->intended(route('dashboard'));
    }

    public function logout(Request $request)
    {
        Auth::logout();
        $request->session()->invalidate();
        $request->session()->regenerateToken();

        return redirect()->route('login');
    }

    public function password(Request $request)
    {
        $data = $request->validate([
            'current_password' => 'required|current_password',
            'password' => 'required|string|min:8|max:72|different:current_password|confirmed',
        ]);
        $request->user()->forceFill(['password' => Hash::make($data['password']), 'must_change_password' => false])->save();
        $request->session()->regenerate();

        return redirect()->route('dashboard')->with('status', 'Kata sandi diperbarui.');
    }

    public function profile(Request $request)
    {
        $user = $request->user();
        $household = DB::table('households')->find($user->household_id);
        $members = User::where('household_id', $user->household_id)->orderBy('id')->get();

        return view('profile', compact('household', 'members'));
    }

    public function addWife(Request $request, Ledger $ledger)
    {
        $user = $request->user();
        abort_unless($user->role === 'suami', 403);
        $data = $request->validate([
            'name' => 'required|string|max:100',
            'email' => 'required|email|max:190|unique:users',
            'password' => 'required|string|min:8|max:72',
        ]);
        $ledger->locked($user, function () use ($user, $data) {
            if (User::where('household_id', $user->household_id)->where('role', 'istri')->exists()) {
                throw ValidationException::withMessages(['email' => 'Akun istri sudah tersedia.']);
            }
            $this->createUser($data, $user->household_id, 'istri', true);
        });

        return back()->with('status', 'Akun istri dibuat. Kata sandi awal akan diganti saat masuk pertama kali.');
    }

    private function createUser(array $data, int $household, string $role, bool $temporary): User
    {
        $user = new User;
        $user->forceFill([
            'name' => $data['name'],
            'email' => $data['email'],
            'password' => Hash::make($data['password']),
            'household_id' => $household,
            'role' => $role,
            'must_change_password' => $temporary,
        ])->save();

        return $user;
    }
}
