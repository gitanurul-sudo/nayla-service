<?php

namespace App\Http\Controllers;

use App\Support\Http\Workspace;
use Illuminate\Http\RedirectResponse;

abstract class Controller
{
    /**
     * Redirect ke route halaman stok sesuai jalur yang sedang dibuka (Admin, atau Owner per toko —
     * Slice 13A). $name tanpa awalan area, mis. 'sparepart.show'.
     */
    protected function toWorkspace(string $name, mixed $parameters = []): RedirectResponse
    {
        return redirect()->to(app(Workspace::class)->route($name, $parameters));
    }
}
