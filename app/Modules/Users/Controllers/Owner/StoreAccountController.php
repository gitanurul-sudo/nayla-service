<?php

namespace App\Modules\Users\Controllers\Owner;

use App\Http\Controllers\Controller;
use App\Modules\Users\Console\StaffPassword;
use App\Modules\Users\Enums\Role;
use App\Modules\Users\Models\User;
use App\Modules\Users\Queries\ActiveSessions;
use App\Modules\Users\Services\StoreAccountService;
use App\Support\Branches\Branch;
use Illuminate\Contracts\View\View;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Response;
use Illuminate\Validation\Rule;

/**
 * Akun toko di area Owner (Slice 10B). Password sementara ditampilkan SEKALI di respons POST itu
 * sendiri (bukan redirect + flash), dengan Cache-Control no-store.
 */
class StoreAccountController extends Controller
{
    public function index(ActiveSessions $sessions): View
    {
        $accounts = User::query()->where('role', '!=', Role::Owner->value)->orderBy('branch_id')->orderBy('role')->orderBy('name')
            ->get(['id', 'name', 'email', 'role', 'branch_id', 'is_active', 'must_change_password']);

        return view('owner.akun', [
            'branches' => Branch::query()->orderBy('code')->get(['id', 'code', 'name', 'is_active']),
            'accounts' => $accounts->groupBy('branch_id'),
            'devices' => $sessions->forUsers($accounts->modelKeys()),
            'roles' => [Role::Admin, Role::Teknisi],
            'minLength' => StaffPassword::MIN_LENGTH,
        ]);
    }

    public function store(Request $request, StoreAccountService $service): Response
    {
        $data = $request->validate([
            'name' => ['required', 'string', 'max:255'],
            'email' => ['required', 'email', 'max:255', Rule::unique('users', 'email')],
            'role' => ['required', Rule::in([Role::Admin->value, Role::Teknisi->value])],
            'branch' => ['required', 'string', Rule::exists('branches', 'code')],
        ]);
        $data['email'] = mb_strtolower(trim($data['email']));
        validator($data, ['email' => [Rule::unique('users', 'email')]])->validate();

        [$account, $password] = $service->create($data, $request->user());

        return $this->showPassword($account, $password, 'Akun dibuat');
    }

    public function resetPassword(Request $request, User $account, StoreAccountService $service): Response
    {
        $password = $service->resetPassword($account, $request->user());

        return $this->showPassword($account, $password, 'Password di-reset');
    }

    public function status(Request $request, User $account, StoreAccountService $service): RedirectResponse
    {
        $data = $request->validate(['active' => ['required', 'boolean']]);
        $service->setActive($account, (bool) $data['active'], $request->user());

        return redirect()->route('owner.akun')->with('status', $data['active']
            ? "Akun {$account->email} diaktifkan."
            : "Akun {$account->email} dinonaktifkan. Sesi yang sedang terbuka langsung berakhir.");
    }

    /** Keluarkan satu perangkat akun toko (Owner curiga). */
    public function endSession(Request $request, User $account, StoreAccountService $service, ActiveSessions $sessions): RedirectResponse
    {
        $data = $request->validate(['device' => ['required', 'string', 'size:32', 'regex:/^[0-9a-f]+$/']]);

        $ended = $service->endSession($account, $data['device'], $request->user(), $sessions);

        return redirect()->route('owner.akun')->with('status', $ended
            ? "Perangkat dikeluarkan dari {$account->email}. Perangkat toko lain akun ini perlu login sekali lagi nanti."
            : 'Perangkat itu sudah tidak login.');
    }

    private function showPassword(User $account, string $password, string $title): Response
    {
        return response()->view('owner.akun-password', [
            'account' => $account->loadMissing('branch:id,code,name'),
            'password' => $password,
            'title' => $title,
        ])->header('Cache-Control', 'no-store, private')->header('Pragma', 'no-cache');
    }
}
