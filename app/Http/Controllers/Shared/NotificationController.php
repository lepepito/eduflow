<?php

namespace App\Http\Controllers\Shared;

use App\Http\Controllers\Controller;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

class NotificationController extends Controller
{
    public function index(Request $request): JsonResponse
    {
        return response()->json($request->user()->notifications()->limit(15)->get()->map(fn ($notification) => [
            'id' => $notification->id,
            ...$notification->data,
            'is_read' => $notification->read_at !== null,
            'created_at' => $notification->created_at,
        ]));
    }

    public function read(Request $request): JsonResponse
    {
        $request->user()->unreadNotifications()->update(['read_at' => now()]);

        return response()->json(status: 204);
    }
}
