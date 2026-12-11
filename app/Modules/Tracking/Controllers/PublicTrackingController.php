<?php

namespace App\Modules\Tracking\Controllers;

use App\Http\Controllers\Controller;
use App\Modules\Tracking\Queries\PublicTracking;
use Illuminate\Contracts\View\View;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Validator;
use Symfony\Component\HttpFoundation\Response;

/**
 * Cek status publik tanpa login (Slice 4; FR-PUB-07..09).
 *
 * - POST cek: nomor nota + 4 digit WA (throttle `tracking`). Gagal → pesan sama untuk semua kasus
 *   (nota tidak ada / WA salah / cabang nonaktif) agar keberadaan nota tidak bocor.
 * - Berhasil → id pesanan disimpan di session (bukan di URL), lalu redirect ke halaman hasil.
 *   4 digit WA tidak disimpan di session, tidak dikembalikan ke form, dan tidak dicatat.
 */
class PublicTrackingController extends Controller
{
    public const SESSION_KEY = 'tracking.order_id';

    public const FAILED_MESSAGE = 'Nomor nota atau 4 digit terakhir nomor WhatsApp tidak cocok.';

    public function lookup(Request $request, PublicTracking $tracking): RedirectResponse|JsonResponse
    {
        $validator = Validator::make($request->all(), [
            'nomor_nota' => ['required', 'string', 'max:30'],
            'wa4' => ['required', 'digits:4'],
        ], [
            'nomor_nota.required' => 'Nomor nota wajib diisi.',
            'wa4.required' => '4 digit terakhir nomor WhatsApp wajib diisi.',
            'wa4.digits' => 'Isi tepat 4 angka terakhir nomor WhatsApp.',
        ]);

        $orderId = $validator->fails() ? null : $tracking->verify($request->string('nomor_nota')->toString(), $request->string('wa4')->toString());

        if ($orderId === null) {
            $message = $validator->fails() ? $validator->errors()->first() : self::FAILED_MESSAGE;

            // CR-UJI-26: form dikirim lewat fetch → pesan salah tampil di tempat, tanpa muat ulang halaman.
            if ($request->expectsJson()) {
                return response()->json(['message' => $message], 422);
            }

            // Tanpa JavaScript: kembali tepat ke bagian Cek Status (bukan ke atas halaman).
            return redirect()->to(route('customer.home').'#cek-status')
                ->withErrors(['tracking' => $message])
                ->withInput($request->only('nomor_nota'));
        }

        $request->session()->put(self::SESSION_KEY, $orderId);

        return $request->expectsJson()
            ? response()->json(['redirect' => route('customer.status.hasil')])
            : redirect()->route('customer.status.hasil');
    }

    public function show(Request $request, PublicTracking $tracking): View|RedirectResponse|Response
    {
        $orderId = $request->session()->get(self::SESSION_KEY);
        $page = is_int($orderId) ? $tracking->page($orderId) : null;

        if ($page === null) {
            $request->session()->forget(self::SESSION_KEY);

            return redirect()->to(route('customer.home').'#cek-status');
        }

        return response()
            ->view('customer.status-hasil', $page)
            ->header('Cache-Control', 'private, no-store');
    }

    public function forget(Request $request): RedirectResponse
    {
        $request->session()->forget(self::SESSION_KEY);

        return redirect()->to(route('customer.home').'#cek-status');
    }
}
