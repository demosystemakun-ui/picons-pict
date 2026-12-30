<?php

namespace App\Services;

use App\Models\User;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Log;

class WhatsAppService
{
    protected string $token;
    protected string $apiUrl;

    public function __construct()
    {
        $this->token  = (string) config('services.fonnte.token', env('FONNTE_TOKEN', ''));
        $this->apiUrl = 'https://api.fonnte.com/send';
    }

    public function send(string $phone, string $message): bool
    {
        if (empty($this->token)) {
            Log::warning('WhatsApp token is not set in .env.');
            return false;
        }

        $phone = preg_replace('/^0/', '62', trim($phone));
        $phone = preg_replace('/[^0-9]/', '', (string) $phone);

        if ($phone === '') {
            Log::warning('WhatsApp target phone is empty.');
            return false;
        }

        try {
            $response = Http::withHeaders([
                'Authorization' => $this->token,
            ])->post($this->apiUrl, [
                'target'  => $phone,
                'message' => $message,
            ]);

            $json = $response->json();

            if ($response->successful() && isset($json['status']) && $json['status'] === true) {
                Log::info("WA sent to {$phone}: " . $response->body());
                return true;
            }

            Log::error("WA Send failed to {$phone}. Fonnte response: " . $response->body());
            return false;
        } catch (\Throwable $e) {
            Log::error('WA Error: ' . $e->getMessage());
            return false;
        }
    }

    /**
     * Ambil nomor WA dari user dengan mencoba semua kolom yang mungkin.
     */
    protected function extractPhone($user): string
    {
        if (!$user) return '';

        $candidates = [
            $user->whatsapp_number ?? null,
            $user->whatsapp ?? null,
            $user->wa ?? null,
            $user->no_wa ?? null,
            $user->nomor_wa ?? null,
            $user->wa_number ?? null,
            $user->phone ?? null,
            $user->phone_number ?? null,
            $user->no_hp ?? null,
            $user->no_telp ?? null,
            $user->telepon ?? null,
            $user->telp ?? null,
            $user->kontak ?? null,
            $user->mobile ?? null,
        ];

        $raw = '';
        foreach ($candidates as $c) {
            if (!empty($c)) {
                $raw = (string) $c;
                break;
            }
        }

        // Fallback: scan semua attribute user cari key yang mirip phone/wa/hp/telp
        if ($raw === '' && method_exists($user, 'getAttributes')) {
            foreach ($user->getAttributes() as $key => $val) {
                if (!empty($val) && preg_match('/phone|whatsapp|wa|hp|telp|kontak|mobile/i', (string) $key)) {
                    $raw = (string) $val;
                    break;
                }
            }
        }

        $clean = preg_replace('/^0/', '62', trim($raw));
        return preg_replace('/[^0-9]/', '', (string) $clean);
    }

    /**
     * Kirim pesan ke seluruh user dengan role tertentu (default: Super Admin & Admin).
     *
     * @return array{sent: int, failed: int, total: int}
     */
    public function sendToAdmins(string $message, array $roles = ['Super Admin', 'Admin']): array
    {
        $users = collect();

        // Cara 1: Spatie scope
        try {
            if (method_exists(User::class, 'scopeRole')) {
                $users = User::role($roles)->get();
            }
        } catch (\Throwable $e) {
            Log::warning('WA sendToAdmins scopeRole failed: ' . $e->getMessage());
        }

        // Cara 2: fallback via relasi roles
        if ($users->isEmpty()) {
            try {
                $users = User::whereHas('roles', function ($q) use ($roles) {
                    $q->whereIn('name', $roles);
                })->get();
            } catch (\Throwable $e) {
                Log::warning('WA sendToAdmins whereHas roles failed: ' . $e->getMessage());
            }
        }

        // Cara 3: fallback scan semua user + hasAnyRole
        if ($users->isEmpty()) {
            try {
                $users = User::all()->filter(function ($u) use ($roles) {
                    return method_exists($u, 'hasAnyRole') && $u->hasAnyRole($roles);
                })->values();
            } catch (\Throwable $e) {
                Log::warning('WA sendToAdmins fallback all failed: ' . $e->getMessage());
            }
        }

        $phones = $users
            ->map(fn ($u) => $this->extractPhone($u))
            ->filter()
            ->unique()
            ->values();

        if ($phones->isEmpty()) {
            Log::warning('No admin phone numbers found for WhatsApp notification.', [
                'roles' => $roles,
                'users_found' => $users->count(),
                'user_names'  => $users->pluck('name')->all(),
                'user_attrs_sample' => $users->first()?->getAttributes(),
            ]);
        }

        $sent   = 0;
        $failed = 0;

        foreach ($phones as $phone) {
            if ($this->send($phone, $message)) {
                $sent++;
            } else {
                $failed++;
            }
        }

        return [
            'sent'   => $sent,
            'failed' => $failed,
            'total'  => $phones->count(),
        ];
    }
}