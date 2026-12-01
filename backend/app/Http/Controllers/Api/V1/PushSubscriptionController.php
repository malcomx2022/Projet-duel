<?php

namespace App\Http\Controllers\Api\V1;

use App\Http\Controllers\Controller;
use App\Http\Requests\DestroyPushSubscriptionRequest;
use App\Http\Requests\StorePushSubscriptionRequest;
use App\Services\Notifications;
use Illuminate\Http\Response;

/** Abonnement d'un appareil à la notification du navigateur (lot 8, groupe J). */
class PushSubscriptionController extends Controller
{
    public function store(StorePushSubscriptionRequest $request, Notifications $notifications): Response
    {
        $notifications->subscribeDevice($request->user(), $request->validated('endpoint'), $request->validated('keys'));

        return response()->noContent();
    }

    /** 204 même si rien n'existe : la réponse ne dit pas si une adresse est connue. */
    public function destroy(DestroyPushSubscriptionRequest $request, Notifications $notifications): Response
    {
        $notifications->unsubscribeDevice($request->user(), $request->validated('endpoint'));

        return response()->noContent();
    }
}
