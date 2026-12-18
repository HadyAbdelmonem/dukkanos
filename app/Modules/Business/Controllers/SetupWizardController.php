<?php

declare(strict_types=1);

namespace App\Modules\Business\Controllers;

use App\Modules\Business\Actions\CreateBranchAction;
use App\Modules\Business\Actions\CreateCashAccountAction;
use App\Modules\Business\Actions\CreateBusinessAction;
use App\Modules\Business\Actions\UpdateBusinessSettingsAction;
use App\Modules\Business\Models\Business;
use App\Modules\Business\Models\CashAccount;
use App\Modules\Business\Requests\SetupBranchRequest;
use App\Modules\Business\Requests\SetupBusinessRequest;
use App\Modules\Business\Requests\SetupFinishRequest;
use App\Modules\Business\Requests\SetupSettingsRequest;
use App\Modules\Fx\Support\Currencies;
use Illuminate\Http\RedirectResponse;
use Inertia\Inertia;
use Inertia\Response;

/**
 * First-run wizard (F2.8, E2.10). Four steps over the tested
 * F2.3 Actions: business → settings → first branch → warehouse
 * + cashbox names. Progress lives in the session (`setup.step`,
 * advanced only by a successful step submission) so a step
 * cannot be skipped and the wizard can be resumed — including
 * after the 2FA enrollment the middleware redirects an owner
 * to mid-wizard (see plan §0.4).
 *
 * Reopening after completion creates nothing: a user who
 * already belongs to a business is sent to `/businesses`.
 */
final class SetupWizardController
{
    private const SESSION_BUSINESS = 'setup.business_id';

    private const SESSION_STEP = 'setup.step';

    private const SESSION_DONE = 'setup.done_business_id';

    public function router(): RedirectResponse
    {
        $business = $this->setupBusiness();

        if ($business !== null) {
            return redirect()->route($this->stepRoute());
        }

        if ($this->userHasBusiness()) {
            // Already set up — reopening the wizard must not
            // create duplicate system records (E2.10).
            return redirect()->route('businesses.index');
        }

        return redirect()->route('setup.business');
    }

    public function business(): Response|RedirectResponse
    {
        if ($this->setupBusiness() !== null) {
            return redirect()->route($this->stepRoute());
        }

        if ($this->userHasBusiness()) {
            return redirect()->route('businesses.index');
        }

        return Inertia::render('Setup/Business', [
            'activityPresets' => Business::ACTIVITY_PRESETS,
        ]);
    }

    public function storeBusiness(SetupBusinessRequest $request, CreateBusinessAction $action): RedirectResponse
    {
        $business = $action($request->user(), $request->validated());

        session([
            self::SESSION_BUSINESS => $business->getKey(),
            self::SESSION_STEP => 2,
        ]);

        return redirect()->route('setup.settings');
    }

    public function settings(): Response|RedirectResponse
    {
        $business = $this->requireStep(2);

        if ($business === null) {
            return $this->redirectToStep();
        }

        $settings = $business->settings()->firstOrFail();

        return Inertia::render('Setup/Settings', [
            'business' => ['id' => $business->getKey(), 'name' => $business->name],
            'settings' => [
                'currency' => $settings->currency,
                'timezone' => $settings->timezone,
                'fiscal_year_start' => $settings->fiscal_year_start,
            ],
            'currencies' => Currencies::all(),
        ]);
    }

    public function storeSettings(SetupSettingsRequest $request, UpdateBusinessSettingsAction $action): RedirectResponse
    {
        $business = $this->requireStep(2);

        if ($business === null) {
            return $this->redirectToStep();
        }

        $action($business, $request->validated(), $request->user());
        session([self::SESSION_STEP => 3]);

        return redirect()->route('setup.branch');
    }

    public function branch(): Response|RedirectResponse
    {
        $business = $this->requireStep(3);

        if ($business === null) {
            return $this->redirectToStep();
        }

        return Inertia::render('Setup/Branch', [
            'business' => ['id' => $business->getKey(), 'name' => $business->name],
        ]);
    }

    public function storeBranch(SetupBranchRequest $request, CreateBranchAction $action): RedirectResponse
    {
        $business = $this->requireStep(3);

        if ($business === null) {
            return $this->redirectToStep();
        }

        $action($business, $request->validated(), $request->user());
        session([self::SESSION_STEP => 4]);

        return redirect()->route('setup.finish');
    }

    public function finish(): Response|RedirectResponse
    {
        $business = $this->requireStep(4);

        if ($business === null) {
            return $this->redirectToStep();
        }

        return Inertia::render('Setup/Finish', [
            'business' => ['id' => $business->getKey(), 'name' => $business->name],
        ]);
    }

    public function storeFinish(SetupFinishRequest $request, UpdateBusinessSettingsAction $action): RedirectResponse
    {
        $business = $this->requireStep(4);

        if ($business === null) {
            return $this->redirectToStep();
        }

        $action($business, $request->validated(), $request->user());

        // A brand-new shop has to be able to post its first cash sale: the
        // wizard creates the branch and the warehouse but nothing to post
        // cash against, so the sale dies on "no account for this payment
        // method". Create the default cashbox once, the same way the
        // platform provisioning path does.
        if ($business->cashAccounts()->doesntExist()) {
            app(CreateCashAccountAction::class)($business, [
                'name_ar' => $business->settings()->value('first_cashbox_name') ?: 'الخزنة الرئيسية',
                'name_en' => 'Main cashbox',
                'type' => CashAccount::TYPE_CASHBOX,
                'branch_id' => (int) $business->branches()->orderBy('id')->value('id'),
            ], [(int) $request->user()->getKey()], $request->user());
        }

        session()->forget([self::SESSION_BUSINESS, self::SESSION_STEP]);
        session([self::SESSION_DONE => $business->getKey()]);

        return redirect()->route('setup.done');
    }

    public function done(): Response|RedirectResponse
    {
        $businessId = session(self::SESSION_DONE);

        if ($businessId === null) {
            return redirect()->route('setup.index');
        }

        $business = Business::query()
            ->whereHas('members', fn ($query) => $query
                ->where('user_id', auth()->id())
                ->where('status', 'active'))
            ->find($businessId);

        if ($business === null) {
            session()->forget(self::SESSION_DONE);

            return redirect()->route('setup.index');
        }

        session()->forget(self::SESSION_DONE);

        $settings = $business->settings()->firstOrFail();
        $branch = $business->branches()->orderBy('id')->firstOrFail();

        return Inertia::render('Setup/Done', [
            'business' => [
                'id' => $business->getKey(),
                'name' => $business->name,
                'activity_preset' => $business->activity_preset,
            ],
            'settings' => [
                'currency' => $settings->currency,
                'timezone' => $settings->timezone,
                'fiscal_year_start' => $settings->fiscal_year_start,
                'first_warehouse_name' => $settings->first_warehouse_name,
                'first_cashbox_name' => $settings->first_cashbox_name,
            ],
            'branch' => ['name_ar' => $branch->name_ar, 'name_en' => $branch->name_en],
        ]);
    }

    /**
     * The business this wizard is building, or null. The session
     * id must belong to the acting user (active membership) —
     * a foreign id is forgotten and treated as no wizard.
     */
    private function setupBusiness(): ?Business
    {
        $businessId = session(self::SESSION_BUSINESS);

        if ($businessId === null) {
            return null;
        }

        $business = Business::query()
            ->whereHas('members', fn ($query) => $query
                ->where('user_id', auth()->id())
                ->where('status', 'active'))
            ->find($businessId);

        if ($business === null) {
            session()->forget([self::SESSION_BUSINESS, self::SESSION_STEP]);

            return null;
        }

        return $business;
    }

    /**
     * Step guard: the session business must exist AND the stored
     * step must have reached (or passed) this step. Otherwise
     * null — the caller redirects to the correct step.
     */
    private function requireStep(int $step): ?Business
    {
        $business = $this->setupBusiness();

        if ($business === null) {
            return null;
        }

        if ((int) session(self::SESSION_STEP, 1) < $step) {
            return null;
        }

        return $business;
    }

    private function redirectToStep(): RedirectResponse
    {
        $business = $this->setupBusiness();

        if ($business === null) {
            if ($this->userHasBusiness()) {
                return redirect()->route('businesses.index');
            }

            return redirect()->route('setup.business');
        }

        return redirect()->route($this->stepRoute());
    }

    private function stepRoute(): string
    {
        return 'setup.'.match ((int) session(self::SESSION_STEP, 1)) {
            2 => 'settings',
            3 => 'branch',
            4 => 'finish',
            default => 'business',
        };
    }

    private function userHasBusiness(): bool
    {
        return Business::query()
            ->whereHas('members', fn ($query) => $query
                ->where('user_id', auth()->id())
                ->where('status', 'active'))
            ->exists();
    }
}
