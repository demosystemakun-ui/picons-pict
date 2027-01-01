<?php
// Simpan di: app/Notifications/PengajuanNotification.php

namespace App\Notifications;

use Illuminate\Notifications\Notification;

class PengajuanNotification extends Notification
{
    public function __construct(
        public string $judul,
        public string $pesan,
        public string $url = '/'
    ) {}

    public function via(object $notifiable): array
    {
        return ['database'];
    }

    public function toArray(object $notifiable): array
    {
        return ['judul' => $this->judul, 'pesan' => $this->pesan, 'url' => $this->url];
    }
}