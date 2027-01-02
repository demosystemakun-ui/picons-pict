<?php
// Save to: app/Http/Controllers/NotificationController.php

namespace App\Http\Controllers;

use Illuminate\Http\Request;

class NotificationController extends Controller
{
    public function index(Request $request)
    {
        $user = $request->user();

        $items = $user->notifications()->latest()->limit(15)->get()->map(fn ($n) => [
            'id'       => $n->id,
            'title'    => $n->data['title'] ?? 'Notification',
            'message'  => $n->data['message'] ?? '',
            'time'     => $n->created_at->locale('en')->diffForHumans(),
            'read'     => $n->read_at !== null,
            'open_url' => route('notifications.open', $n->id, false),
        ]);

        return response()->json([
            'unread' => $user->unreadNotifications()->count(),
            'items'  => $items,
        ]);
    }

    public function open(Request $request, string $id)
    {
        $n = $request->user()->notifications()->findOrFail($id);
        $n->markAsRead();

        return redirect($n->data['url'] ?? '/');
    }

    public function readAll(Request $request)
    {
        $request->user()->unreadNotifications()->update(['read_at' => now()]);

        return response()->json(['ok' => true]);
    }

    // Temporary diagnostic page: delete after debugging
    public function test(Request $request)
    {
        $result = [
            'notifications_table' => \Illuminate\Support\Facades\Schema::hasTable('notifications'),
            'notification_class'  => class_exists(\App\Notifications\AppNotification::class),
            'observer_class'      => class_exists(\App\Observers\SubmissionObserver::class),
            'observer_registered' => \Illuminate\Support\Facades\Event::hasListeners('eloquent.created: App\\Models\\ConsumableRequest'),
        ];

        try {
            $result['admins_found'] = \App\Models\User::role(['Super Admin', 'Admin'])->count();
            $request->user()->notify(new \App\Notifications\AppNotification('Test', 'Notifications are working.'));
            $result['test_sent'] = true;
            $result['my_total'] = $request->user()->notifications()->count();
        } catch (\Throwable $e) {
            $result['error'] = $e->getMessage();
        }

        return response()->json($result, 200, [], JSON_PRETTY_PRINT);
    }
}