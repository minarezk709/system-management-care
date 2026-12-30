<?php

declare(strict_types=1);

namespace App\Modules\Notifications\Presentation\Http\Controllers;

use App\Modules\Notifications\Infrastructure\Models\NotificationMessage;
use App\Shared\Presentation\Http\ApiResponse;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

final class NotificationController
{
    public function index(Request $request): JsonResponse
    {
        $userId = (int) $request->user()?->getAuthIdentifier();
        $items = NotificationMessage::query()
            ->where('recipient_user_id', $userId)
            ->orderByDesc('id')
            ->limit(50)
            ->get();

        $unreadCount = NotificationMessage::query()
            ->where('recipient_user_id', $userId)
            ->whereNull('read_at')
            ->count();

        return ApiResponse::success([
            'items' => $items,
            'unread_count' => $unreadCount,
        ]);
    }

    public function markRead(Request $request, string $notificationPublicId): JsonResponse
    {
        $userId = (int) $request->user()?->getAuthIdentifier();
        /** @var NotificationMessage|null $item */
        $item = NotificationMessage::query()
            ->where('public_id', $notificationPublicId)
            ->where('recipient_user_id', $userId)
            ->first();

        if ($item === null) {
            return ApiResponse::problem('Not Found', 404, 'NOTIFICATION_NOT_FOUND', 'Notification not found.');
        }

        if ($item->read_at === null) {
            $item->forceFill(['read_at' => now()])->save();
        }

        return ApiResponse::success($item);
    }
}
