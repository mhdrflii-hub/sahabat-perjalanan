<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Services\PushNotificationService;
use Illuminate\Contracts\View\View;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;

class NotificationController extends Controller
{
    public function index(Request $request, PushNotificationService $push): View
    {
        return view('admin.notifications.index', [
            'notifications' => $request->user()
                ->notifications()
                ->latest()
                ->paginate(25),
            'pushConfigured' => $push->isConfigured(),
            'pushPublicKey' => $push->publicKey(),
            'pushSubscriptions' => $request->user()
                ->pushSubscriptions()
                ->select(['id', 'user_id', 'device_name', 'created_at'])
                ->latest()
                ->get(),
        ]);
    }

    public function poll(Request $request): JsonResponse
    {
        $user = $request->user();
        $notifications = $user->unreadNotifications()->latest()->limit(10)->get();

        return response()->json([
            'unread_count' => $user->unreadNotifications()->count(),
            'notifications' => $notifications->map(fn ($notification): array => [
                'id' => $notification->id,
                'type' => $notification->type,
                'data' => $notification->data,
                'url' => isset($notification->data['booking_id'])
                    ? route('admin.bookings.show', $notification->data['booking_id'])
                    : route('admin.notifications.index'),
                'created_at' => $notification->created_at->diffForHumans(),
                'read_at' => $notification->read_at,
            ]),
        ]);
    }

    public function markAsRead(Request $request, string $notification): JsonResponse|RedirectResponse
    {
        $record = $request->user()->notifications()->findOrFail($notification);
        $record->markAsRead();

        if ($request->expectsJson()) {
            return response()->json(['unread_count' => $request->user()->unreadNotifications()->count()]);
        }

        $bookingId = $record->data['booking_id'] ?? null;

        return redirect()->to($bookingId === null
            ? route('admin.notifications.index')
            : route('admin.bookings.show', $bookingId));
    }

    public function markAllAsRead(Request $request): RedirectResponse
    {
        $request->user()->unreadNotifications()->update(['read_at' => now()]);

        return redirect()
            ->route('admin.notifications.index')
            ->with('status', 'Semua notifikasi telah ditandai sudah dibaca.');
    }
}
