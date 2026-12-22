<?php

namespace App\Services;

use App\Models\User;
use Illuminate\Http\Request;
use Inertia\Middleware;

class WorkspaceNavigation extends Middleware
{
    public function share(Request $request): array
    {
        $user = $request->user();

        return [
            ...parent::share($request),
            'locale' => fn () => app()->getLocale(),
            'notice' => fn () => $request->session()->get('notice', $request->session()->get('error')),
            ...($user ? $this->links($user) : []),
        ];
    }

    private function links(User $user): array
    {
        $paths = ['clients', 'profakturas', 'avansna-fakturas', 'incomes', 'analytics', 'tax-obligations', 'obligations',
            'kpo-books', 'company-info', 'owner-info', 'bank-accounts', 'documents', 'subscription-management',
            'change-password', 'sef-efaktura-settings'];
        if ($user->isAdmin()) {
            array_push($paths, 'operations-overview', 'users', 'subscriptions');
        }

        return [
            'chatAgent' => config('services.chatbase.agent_id'),
            'needsFirstInvoice' => fn () => app(InvoiceWorkspace::class)->needsFirstInvoice($user),
            'viewerId' => $user->id, 'language' => $user->language,
            'company' => $user->userCompany?->company_name ?: $user->name,
            'navigation' => [['links' => [
                ['href' => '/workspace/invoices', 'label' => 'Fakture'],
                ...array_map(fn ($path) => ['href' => '/admin/'.$path], $paths),
            ]]],
        ];
    }
}
