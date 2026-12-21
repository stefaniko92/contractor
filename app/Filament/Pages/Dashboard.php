<?php

namespace App\Filament\Pages;

use App\Http\Controllers\WorkspaceDashboardController;
use App\Services\FinanceOverview;
use Filament\Actions\Action;
use Filament\Pages\Dashboard as BaseDashboard;
use Filament\Pages\PageConfiguration;
use Filament\Panel;
use Illuminate\Contracts\View\View;
use Illuminate\Support\Facades\Route;
use Inertia\Middleware;

class Dashboard extends BaseDashboard
{
    public static function routes(Panel $panel, ?PageConfiguration $configuration = null): void
    {
        // Keep the panel's authenticated entry point and the original Livewire guide.
        Route::get('/', WorkspaceDashboardController::class)
            ->middleware([...static::getRouteMiddleware($panel), Middleware::class])
            ->name(static::getRelativeRouteName($panel));
        Route::get('/classic', static::class)->middleware(static::getRouteMiddleware($panel))->name('classic');
    }

    public function mount(): void
    {
        if (auth()->user()->onboarding_seen_at === null) {
            $this->mountAction('onboarding');
        }
    }

    protected function getHeaderActions(): array
    {
        return [$this->onboardingAction(), Action::make('createInvoice')->label('Nova faktura')->icon('heroicon-o-plus')->url(route('vue.invoice'))];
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
