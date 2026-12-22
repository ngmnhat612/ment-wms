<?php

namespace App\Http\Controllers;

use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Notifications\DatabaseNotification;

/**
 * Thông báo của CHÍNH người đăng nhập: mọi truy vấn đi qua quan hệ
 * notifications() của tài khoản, nên id của người khác trả 404.
 */
class NotificationController extends Controller
{
    private const LIMIT = 10;

    public function index(Request $request): JsonResponse
    {
        $account = $request->user();

        return response()->json([
            'unread' => $account->unreadNotifications()->count(),
            'items'  => $account->notifications()->limit(self::LIMIT)->get()
                ->map(fn (DatabaseNotification $n) => [
                    'id'      => $n->id,
                    'message' => $n->data['message'],
                    'url'     => $n->data['url'],
                    'read'    => $n->read(),
                    'time'    => $n->created_at->locale('vi')->diffForHumans(),
                ]),
        ]);
    }

    public function read(Request $request, string $id): JsonResponse
    {
        $request->user()->notifications()->findOrFail($id)->markAsRead();

        return response()->json(['unread' => $request->user()->unreadNotifications()->count()]);
    }

    public function readAll(Request $request): JsonResponse
    {
        $request->user()->unreadNotifications()->update(['read_at' => now()]);

        return response()->json(['unread' => 0]);
    }
}
