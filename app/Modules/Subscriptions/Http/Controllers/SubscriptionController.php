<?php

namespace App\Modules\Subscriptions\Http\Controllers;

use App\Modules\Installations\Models\Installation;
use App\Modules\Licensing\Models\License;
use App\Modules\Subscriptions\Actions\CancelSubscriptionAction;
use App\Modules\Subscriptions\Actions\CreateSubscriptionAction;
use App\Modules\Subscriptions\Actions\EvaluateSubscriptionStatusAction;
use App\Modules\Subscriptions\Actions\RenewSubscriptionAction;
use App\Modules\Subscriptions\Http\Requests\CancelSubscriptionRequest;
use App\Modules\Subscriptions\Http\Requests\RenewSubscriptionRequest;
use App\Modules\Subscriptions\Http\Requests\StoreSubscriptionRequest;
use App\Modules\Subscriptions\Models\Subscription;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Carbon;
use Illuminate\View\View;

final class SubscriptionController
{
    public function index(Request $request): View
    {
        $status = $request->string('status')->toString();

        $subscriptions = Subscription::query()
            ->with(['installation.customer', 'installation.product', 'license'])
            ->when($status !== '' && in_array($status, Subscription::STATUSES, true), fn ($query) => $query->where('status', $status))
            ->latest('created_at')
            ->paginate(20)
            ->withQueryString();

        return view('subscriptions.index', [
            'subscriptions' => $subscriptions,
            'filterStatus' => $status,
        ]);
    }

    public function create(Installation $installation): View
    {
        $licenses = License::query()
            ->where('installation_id', (string) $installation->id)
            ->latest('created_at')
            ->get();

        return view('subscriptions.create', [
            'installation' => $installation->load(['customer', 'product']),
            'licenses' => $licenses,
        ]);
    }

    public function store(StoreSubscriptionRequest $request, Installation $installation, CreateSubscriptionAction $action): RedirectResponse
    {
        $licenseId = $request->input('license_id');

        $subscription = $action(
            $request->user(),
            $installation,
            Carbon::parse((string) $request->input('period_start')),
            Carbon::parse((string) $request->input('period_end')),
            $licenseId !== null && $licenseId !== '' ? License::query()->findOrFail((string) $licenseId) : null,
            $request->input('external_ref'),
            $request->input('notes'),
        );

        return redirect()
            ->route('subscriptions.show', $subscription)
            ->with('status', __('licensing.subscription_created'));
    }

    public function show(Subscription $subscription): View
    {
        $subscription->load(['installation.customer', 'installation.product', 'license', 'events.actor']);

        return view('subscriptions.show', [
            'subscription' => $subscription,
            'events' => $subscription->events()->limit(50)->get(),
        ]);
    }

    public function renew(RenewSubscriptionRequest $request, Subscription $subscription, RenewSubscriptionAction $action): RedirectResponse
    {
        $licenseId = $request->input('license_id');

        $renewed = $action(
            $request->user(),
            $subscription,
            (int) $request->input('duration_days'),
            $licenseId !== null && $licenseId !== '' ? License::query()->find((string) $licenseId) : null,
            $request->input('external_ref'),
            $request->input('notes'),
        );

        return redirect()
            ->route('subscriptions.show', $renewed)
            ->with('status', __('licensing.subscription_renewed'));
    }

    public function cancel(CancelSubscriptionRequest $request, Subscription $subscription, CancelSubscriptionAction $action): RedirectResponse
    {
        $action($request->user(), $subscription, (string) $request->input('reason'));

        return back()->with('status', __('licensing.subscription_cancelled'));
    }

    /** تقييم فوري لحالة الاشتراك (الجدولة اليومية تشغّله أيضًا §11). */
    public function evaluate(EvaluateSubscriptionStatusAction $action, Subscription $subscription): RedirectResponse
    {
        $action(request()->user(), $subscription);

        return back()->with('status', __('licensing.subscription_evaluated'));
    }
}
