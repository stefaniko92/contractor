<?php

namespace App\Filament\Pages;

use App\Services\FinanceOverview;
use Filament\Actions\Action;
use Filament\Pages\Dashboard as BaseDashboard;
use Illuminate\Contracts\View\View;

class Dashboard extends BaseDashboard
{
    public function mount(): void
    {
        if (auth()->user()->onboarding_seen_at === null) {
            $this->mountAction('onboarding');
        }
    }

    protected function getHeaderActions(): array
    {
        return [$this->onboardingAction(), Action::make('createInvoice')->label('Nova faktura')->icon('heroicon-o-plus')->url(CreateInvoicePage::getUrl())];
    }

    public function onboardingAction(): Action
    {
        return Action::make('onboarding')
            ->label('Vodič za početak')
            ->icon('heroicon-o-book-open')
            ->color('gray')
            ->modalHeading('Prvi koraci u Pausalci')
            ->modalWidth('2xl')
            ->modalSubmitAction(false)
            ->modalCancelAction(false)
            ->mountUsing(function (): void {
                $user = auth()->user();

                if ($user->onboarding_seen_at === null) {
                    $user->onboarding_seen_at = now();
                    $user->save();
                }
            })
            ->modalContent(fn (): View => view('filament.pages.onboarding-guide', [
                'companyUrl' => CompanyInfo::getUrl(),
            ]));
    }

    protected string $view = 'filament.pages.dashboard';

    protected static ?string $navigationLabel = 'Pregled';

    public function getTitle(): string
    {
        return 'Pregled finansija';
    }

    protected function getViewData(): array
    {
        return app(FinanceOverview::class)->forUser(auth()->user());
    }
}
