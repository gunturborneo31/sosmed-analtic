<?php

namespace App\Services\Meta;

use App\Models\InstagramVerification;
use Illuminate\Http\Client\ConnectionException;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Log;

/**
 * Memeriksa apakah URL profil Instagram (instagram.com/<username>/) bisa dibuka.
 *
 * Instagram tidak menyediakan endpoint resmi untuk ini, dan kerap membatasi
 * permintaan dari server (halaman login, 429, atau 5xx). Karena itu hasilnya
 * sengaja tiga arah:
 *
 *   found     → halaman profil terbuka (HTTP 200)
 *   not_found → Instagram menjawab 404: username itu tidak ada
 *   unknown   → selain itu; tidak bisa dipastikan dari server
 *
 * Hanya "not_found" yang menahan pengajuan. "unknown" tetap boleh dikirim:
 * admin yang memastikannya lewat tautan profil sebelum memverifikasi.
 */
class InstagramProfileChecker
{
    public function check(string $username): string
    {
        try {
            $response = Http::withHeaders([
                'User-Agent' => 'Mozilla/5.0 (compatible; SosmedAnalyticsKutim/1.0)',
                'Accept' => 'text/html',
                'Accept-Language' => 'id-ID,id;q=0.9',
            ])
                ->timeout(8)
                ->connectTimeout(5)
                ->get(InstagramVerification::profileUrlFor($username));
        } catch (ConnectionException $e) {
            Log::info('Cek URL Instagram tidak terjangkau', ['pesan' => $e->getMessage()]);

            return InstagramVerification::URL_UNKNOWN;
        }

        if ($response->status() === 404) {
            return InstagramVerification::URL_NOT_FOUND;
        }

        // Dialihkan ke halaman login = Instagram menolak menjawab, bukan
        // bukti bahwa profilnya ada.
        $effectiveUrl = (string) ($response->effectiveUri() ?? '');

        if ($response->successful() && ! str_contains($effectiveUrl, '/accounts/login')) {
            return InstagramVerification::URL_FOUND;
        }

        return InstagramVerification::URL_UNKNOWN;
    }
}
