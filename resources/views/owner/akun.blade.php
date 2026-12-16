{{-- Akun toko (Slice 10B). Akun dipakai bersama per toko: 1 Admin + 1 Teknisi. --}}
@extends('owner.layout')

@section('title', 'Akun Toko')
@section('heading', 'Akun Toko')

@section('content')

    <header class="owner-head">
        <div>
            <p>Tiap toko biasanya punya 1 akun Admin dan 1 akun Teknisi. Ada karyawan keluar? Klik <strong>Reset password</strong> agar password lama langsung tidak berlaku.</p>
        </div>
        <div class="owner-actions">
            <a href="#buat-akun" class="customer-btn primary"><i data-lucide="user-plus"></i><span>Buat akun</span></a>
        </div>
    </header>

    @error('account')
        <div class="owner-error" role="alert">{{ $message }}</div>
    @enderror

    <div class="owner-split">
        <div class="owner-page">
            @foreach ($branches as $branch)
                @php($list = $accounts->get($branch->id, collect()))
                <section class="owner-panel" data-account-branch="{{ $branch->code }}">
                    <div class="owner-panel-head">
                        <div class="branch-card-head">
                            <span class="branch-code">{{ $branch->code }}</span>
                            <div class="branch-card-title">
                                <strong title="{{ $branch->name }}">{{ preg_replace('/^Nayla Service\s*[–-]\s*/u', '', $branch->name) ?: $branch->name }}</strong>
                                <span>{{ $list->count() }} akun · {{ $list->where('is_active', true)->count() }} aktif</span>
                            </div>
                        </div>
                        @if ($branch->is_active)
                            <span class="pill is-success">Toko aktif</span>
                        @else
                            <span class="pill is-muted">TOKO NONAKTIF</span>
                        @endif
                    </div>

                    @if ($list->isEmpty())
                        <div class="owner-empty">
                            <i data-lucide="user-round-x"></i>
                            <p>Belum ada akun untuk toko ini.</p>
                        </div>
                    @else
                        <ul class="account-list">
                            @foreach ($list as $account)
                                @php($isAdmin = $account->role === \App\Modules\Users\Enums\Role::Admin)
                                <li @class(['account-row', 'is-inactive' => ! $account->is_active]) data-account="{{ $account->email }}">
                                    <span @class(['account-avatar', 'is-admin' => $isAdmin])>{{ $account->initials() }}</span>
                                    <div class="account-main">
                                        <strong>
                                            {{ $account->name }}
                                            <span @class(['pill', 'no-dot', 'is-gold' => $isAdmin])>{{ $account->role->label() }}</span>
                                            @if ($account->is_active)
                                                <span class="pill is-success">Aktif</span>
                                            @else
                                                <span class="pill is-muted">Nonaktif</span>
                                            @endif
                                            @if ($account->must_change_password)
                                                <span class="pill is-warning">menunggu ganti password</span>
                                            @endif
                                        </strong>
                                        <span>{{ $account->email }}</span>
                                        @php($accountDevices = $devices[$account->id] ?? [])
                                        @if ($accountDevices !== [])
                                            <ul class="account-devices" data-devices="{{ $account->email }}">
                                                @foreach ($accountDevices as $device)
                                                    <li>
                                                        <i data-lucide="{{ preg_match('/Android|iPhone|iPad/', $device['device']) ? 'smartphone' : 'laptop' }}" aria-hidden="true"></i>
                                                        <span class="account-device-text"><b>{{ $device['device'] }}</b> · {{ $device['ip'] ?? 'IP ?' }} · aktif {{ $device['last_active']->locale('id')->diffForHumans() }}</span>
                                                        <form method="POST" action="{{ route('owner.akun.perangkat', $account) }}"
                                                              data-confirm="Keluarkan {{ $device['device'] }} dari {{ $account->email }}?&#10;Perangkat toko lain akun ini perlu login sekali lagi nanti (password tetap).">
                                                            @csrf
                                                            <input type="hidden" name="device" value="{{ $device['handle'] }}">
                                                            <button type="submit" class="account-device-out">Keluarkan</button>
                                                        </form>
                                                    </li>
                                                @endforeach
                                            </ul>
                                        @else
                                            <span class="account-devices-empty">Tidak ada perangkat yang login</span>
                                        @endif
                                    </div>
                                    <div class="account-actions">
                                        <form method="POST" action="{{ route('owner.akun.reset', $account) }}"
                                              data-confirm="Reset password {{ $account->email }}?&#10;Password lama langsung tidak berlaku dan sesi yang terbuka berakhir.">
                                            @csrf
                                            <button type="submit" class="customer-btn small"><i data-lucide="key-round"></i><span>Reset password</span></button>
                                        </form>
                                        <form method="POST" action="{{ route('owner.akun.status', $account) }}"
                                              data-confirm="{{ $account->is_active ? 'Nonaktifkan' : 'Aktifkan' }} akun {{ $account->email }}?">
                                            @csrf
                                            @method('PATCH')
                                            <input type="hidden" name="active" value="{{ $account->is_active ? 0 : 1 }}">
                                            <button type="submit" @class(['customer-btn', 'small', 'danger' => $account->is_active, 'ghost' => ! $account->is_active])>
                                                {{ $account->is_active ? 'Nonaktifkan' : 'Aktifkan' }}
                                            </button>
                                        </form>
                                    </div>
                                </li>
                            @endforeach
                        </ul>
                    @endif
                </section>
            @endforeach
        </div>

        <aside class="owner-panel" id="buat-akun">
            <div class="owner-panel-head">
                <h3>Buat Akun Toko</h3>
            </div>
            <div class="owner-panel-body">
                <form method="POST" action="{{ route('owner.akun.store') }}" class="owner-form" data-account-form>
                    @csrf
                    <div class="form-field">
                        <label for="name">Nama akun</label>
                        <input type="text" id="name" name="name" maxlength="255" required value="{{ old('name') }}" placeholder="Contoh: Admin Serpong" @error('name') aria-invalid="true" @enderror>
                        @error('name') <p class="field-error">{{ $message }}</p> @enderror
                    </div>
                    <div class="form-field">
                        <label for="email">Email login</label>
                        <input type="email" id="email" name="email" maxlength="255" required value="{{ old('email') }}" placeholder="admin.serpong@nayla.id" @error('email') aria-invalid="true" @enderror>
                        @error('email') <p class="field-error">{{ $message }}</p> @enderror
                    </div>
                    <div class="form-field">
                        <label for="role">Role</label>
                        <select id="role" name="role" required>
                            @foreach ($roles as $role)
                                <option value="{{ $role->value }}" @selected(old('role') === $role->value)>{{ $role->label() }}</option>
                            @endforeach
                        </select>
                        @error('role') <p class="field-error">{{ $message }}</p> @enderror
                    </div>
                    <div class="form-field">
                        <label for="branch">Toko</label>
                        <select id="branch" name="branch" required>
                            @foreach ($branches as $branch)
                                <option value="{{ $branch->code }}" @selected(old('branch') === $branch->code)>{{ $branch->code }} · {{ $branch->name }}{{ $branch->is_active ? '' : ' (nonaktif)' }}</option>
                            @endforeach
                        </select>
                        @error('branch') <p class="field-error">{{ $message }}</p> @enderror
                    </div>
                    <div class="owner-hint">
                        <i data-lucide="shield-check"></i>
                        <span>Sistem membuat password sementara dan menampilkannya <strong>sekali</strong>. Akun wajib menggantinya saat login pertama.</span>
                    </div>
                    <button type="submit" class="customer-btn primary"><i data-lucide="user-plus"></i><span>Buat akun</span></button>
                </form>
            </div>
        </aside>
    </div>

@endsection
