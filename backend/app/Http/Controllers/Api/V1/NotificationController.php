<?php

namespace App\Http\Controllers\Api\V1;

use App\Http\Controllers\Controller;
use App\Http\Requests\UnsubscribeRequest;
use App\Services\Notifications;
use Illuminate\Http\Response;

class NotificationController extends Controller
{
    /** POST /notifications/unsubscribe : le lien reçu par SMS. 204 que le jeton soit connu ou non. */
    public function unsubscribe(UnsubscribeRequest $request, Notifications $notifications): Response
    {
        $notifications->unsubscribe($request->validated('token'));

        return response()->noContent();
    }
}
