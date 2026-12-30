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
     * Send a message to all users with the given roles (default: Super Admin and Admin).
     *
     * @return array{sent: int, failed: int, total: int}
     */
    public function sendToAdmins(string $message, array $roles = ['Super Admin', 'Admin']): array
    {
        // Using Spatie Laravel Permission
        $users = User::role($roles)->get();

        // If your project uses a direct `role` column on `users`, replace with:
        // $users = User::whereIn('role', $roles)->get();

        $phones = $users
            ->map(function ($u) {
                $raw = $u->whatsapp_number ?? $u->phone ?? $u->no_wa ?? '';
                $clean = preg_replace('/^0/', '62', trim((string) $raw));
                return preg_replace('/[^0-9]/', '', (string) $clean);
            })
            ->filter()
            ->unique()
            ->values();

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