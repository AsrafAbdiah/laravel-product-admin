<?php

namespace App\Http\Controllers\Web;

use App\Http\Controllers\Controller;
use App\Models\User;
use App\Services\AccountDeletion;
use App\Services\PersonalData;
use App\Services\TeamService;
use App\Support\CurrentTeam;
use App\Support\LocalTime;
use App\Support\ShopMembership;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;
use Illuminate\View\View;
use Maatwebsite\Excel\Facades\Excel;
use Symfony\Component\HttpFoundation\BinaryFileResponse;

/**
 * "Privacy & shops": the shops someone belongs to, and their personal data.
 *
 * These routes also work for people with no shop, where nothing is
 * team-filtered, so every query here starts from the signed-in user.
 */
class PrivacyController extends Controller
{
    public function __construct(private TeamService $teams) {}

    public function show(Request $request, CurrentTeam $currentTeam): View
    {
        $user = $request->user();
        $shops = $this->teams->shopsOf($user);

        return view('settings.privacy', [
            'user' => $user,
            'shops' => $shops,
            // For the shops they own: who could take over.
            'candidates' => $shops->filter->isOwner()->mapWithKeys(fn (ShopMembership $shop) => [
                $shop->team->id => $shop->team->users()->whereKeyNot($user->id)->whereNotNull('email_verified_at')->orderBy('name')->get(['users.id', 'name']),
            ]),
            // The normal layout needs a shop, for its menu and counts.
            'insideApp' => $currentTeam->get() !== null && $user->hasVerifiedEmail(),
        ]);
    }

    /**
     * "Download my data": everything held about the signed-in person, as Excel.
     */
    public function download(Request $request, PersonalData $data): BinaryFileResponse
    {
        $this->confirmPassword($request, 'downloadData', 'download');

        return Excel::download($data->export($request->user()), 'bandaros-my-data-'.LocalTime::now()->format('Y-m-d').'.xlsx');
    }

    /**
     * Delete the account and everything only this person used.
     */
    public function destroyAccount(Request $request, AccountDeletion $deletion): RedirectResponse
    {
        $this->confirmPassword($request, 'deleteAccount', 'delete-account');

        try {
            $deletion->delete($request->user());
        } catch (ValidationException $e) {
            throw $e->errorBag('deleteAccount')->redirectTo(route('settings.privacy').'#delete-account');
        }

        // Not logout(): that saves a new "remember me" token on the user, who is gone.
        Auth::guard('web')->logoutCurrentDevice();
        $request->session()->invalidate();
        $request->session()->regenerateToken();

        return redirect()->route('home')->with('success', 'Your account was deleted. Thanks for trying BandarOS.');
    }

    /**
     * Someone at an unlocked computer shouldn't get further than the page.
     * A wrong password leads back to the same card.
     */
    private function confirmPassword(Request $request, string $errorBag, string $card): void
    {
        try {
            $request->validateWithBag($errorBag, ['password' => ['required', 'current_password']]);
        } catch (ValidationException $e) {
            throw $e->redirectTo(route('settings.privacy').'#'.$card);
        }
    }

    /**
     * A fresh start for someone who left, deleted or was removed from their
     * last shop. Everyone else already has one.
     */
    public function storeShop(Request $request): RedirectResponse
    {
        $name = $request->validate(['shop_name' => ['required', 'string', 'max:100']])['shop_name'];

        $created = DB::transaction(function () use ($request, $name) {
            // Locked, so a double click can't open two shops.
            $user = User::query()->lockForUpdate()->findOrFail($request->user()->id);

            return $user->teams()->exists() ? null : $this->teams->create($user, $name);
        });

        return $created
            ? redirect()->route('dashboard')->with('success', "{$created->name} is ready.")
            : redirect()->route('settings.privacy')->with('error', 'You already belong to a shop.');
    }
}
