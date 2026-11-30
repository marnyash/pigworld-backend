<?php

namespace App\Http\Middleware;

use App\Models\Farm;
use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

class EnsureFarmSubscription
{
    public function handle(Request $request, Closure $next): Response
    {
        $user = $request->user();
        $farmParameter = $request->route('farm');

        if ($user === null ||
            $user->crm_role !== null ||
            ! in_array($user->role, ['farmOwner', 'farmManager', 'farmWorker'], true) ||
            $farmParameter === null) {
            return $next($request);
        }

        $farm = $farmParameter instanceof Farm
            ? $farmParameter
            : Farm::query()->find($farmParameter);

        if ($farm === null ||
            ! $user->farms()->whereKey($farm->id)->exists() ||
            $farm->subscription_plan !== null) {
            return $next($request);
        }

        $isSubscriptionSetup = $request->isMethod('patch')
            && str_ends_with($request->path(), '/subscription');
        $isPaymentHistory = $request->isMethod('get')
            && str_ends_with($request->path(), '/payments');
        $isMpesaInitiation = $request->isMethod('post')
            && str_ends_with($request->path(), '/subscription/payment');
        $isFarmSetupUpdate = $request->isMethod('patch')
            && preg_match('#^api/v1/farms/\d+$#', $request->path()) === 1;

        if ($isSubscriptionSetup || $isPaymentHistory || $isMpesaInitiation || $isFarmSetupUpdate) {
            return $next($request);
        }

        return response()->json([
            'message' => 'Choose and activate a subscription before using this farm.',
            'error' => 'subscription_required',
        ], 402);
    }
}
