<?php

use App\Modules\Authentication\Console\ResetTwoFactorCommand;
use App\Modules\Authentication\Middleware\EnsureUserHasRole;
use App\Modules\Authentication\StaffHome;
use App\Modules\Users\Console\CreateStaffUserCommand;
use App\Modules\Users\Console\ResetStaffPasswordCommand;
use App\Support\Backup\Console\BackupCommand;
use App\Support\Backup\Console\BackupKeyCommand;
use App\Support\Backup\Console\BackupRestoreCommand;
use App\Support\MasterData\Console\MasterExportCommand;
use App\Support\MasterData\Console\MasterImportCommand;
use App\Support\Branches\Console\ActivateBranchCommand;
use App\Support\Branches\Console\CreateBranchCommand;
use App\Support\Branches\Console\SetBranchAddressCommand;
use App\Support\Branches\Middleware\EnsureStaffBranch;
use App\Support\Http\Middleware\SecurityHeaders;
use App\Support\Branches\Middleware\OwnerActsForBranch;
use Illuminate\Foundation\Application;
use Illuminate\Routing\Middleware\SubstituteBindings;
use Illuminate\Foundation\Configuration\Exceptions;
use Illuminate\Foundation\Configuration\Middleware;
use Illuminate\Http\Request;

return Application::configure(basePath: dirname(__DIR__))
    ->withRouting(
        web: __DIR__.'/../routes/web.php',
        commands: __DIR__.'/../routes/console.php',
        health: '/up',
    )
    ->withCommands([
        CreateStaffUserCommand::class,
        ResetStaffPasswordCommand::class,
        CreateBranchCommand::class,
        SetBranchAddressCommand::class,
        ActivateBranchCommand::class,
        ResetTwoFactorCommand::class,
        BackupCommand::class,
        BackupKeyCommand::class,
        BackupRestoreCommand::class,
        MasterExportCommand::class,
        MasterImportCommand::class,
    ])
    ->withMiddleware(function (Middleware $middleware) {
        // Slice 11A: header keamanan dasar di semua respons.
        $middleware->append(SecurityHeaders::class);

        $middleware->alias([
            'role' => EnsureUserHasRole::class,
            // Cabang staf (ADR-001 §7.3 A); dipasang setelah auth, auth.session, role:*.
            'staff.branch' => EnsureStaffBranch::class,
            // Slice 13A: Owner mengelola stok satu toko (/owner/toko/{branch}/...).
            'owner.branch' => OwnerActsForBranch::class,
        ]);
        // Konteks toko Owner harus aktif sebelum model ber-cabang di URL di-bind.
        $middleware->prependToPriorityList(SubstituteBindings::class, OwnerActsForBranch::class);

        // Guest yang membuka halaman staf diarahkan ke portal login (bawaan: route 'login').
        // Staf yang sudah login dan membuka /login diarahkan ke dashboard sesuai role.
        $middleware->redirectUsersTo(fn (Request $request) => StaffHome::url($request->user()));
    })
    ->withExceptions(function (Exceptions $exceptions) {
        // Nilai akses perangkat tidak boleh tersimpan di session flash (G1, spec 3.2 §4.6).
        $exceptions->dontFlash(['device_access_secret']);
    })->create();
