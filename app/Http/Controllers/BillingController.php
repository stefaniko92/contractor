<?php

namespace App\Http\Controllers;

use Illuminate\Http\Request;
use Inertia\Inertia;

class BillingController extends Controller
{
    public function index(Request $request)
    {
        $user = $request->user();

        return Inertia::render('Billing', ['paid' => $user->hasPaidSubscription(), 'unlimited' => $user->hasActiveSubscriptionOrGrandfathered(), 'usage' => $user->getMonthlyInvoiceCount(), 'limit' => $user->getMonthlyInvoiceLimit(), 'prices' => collect(config('subscriptions.plans'))->pluck('price')->values(), 'status' => $user->subscription('default')?->stripe_status]);
    }

    public function checkout(Request $request, string $plan)
    {
        $user = $request->user();
        if ($plan === 'portal' && $user->stripe_id) {
            return Inertia::location($user->billingPortalUrl(route('billing')));
        }
        $config = config("subscriptions.plans.$plan");
        if (empty($config['stripe_price_id']) || $user->hasActiveSubscriptionOrGrandfathered()) {
            return back()->with('notice', __('Plan trenutno nije dostupan.'));
        }
        $subscription = $user->newSubscription('default', $config['stripe_price_id']);
        if (! $user->subscriptions()->where('stripe_id', 'not like', 'free_plan_%')->exists()) {
            $subscription->trialDays($config['trial_days']);
        }

        return Inertia::location($subscription->checkout(['success_url' => route('billing').'?success=true', 'cancel_url' => route('billing')])->url);
    }
}
