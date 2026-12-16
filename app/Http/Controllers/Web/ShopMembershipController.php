<?php

namespace App\Http\Controllers\Web;

use App\Http\Controllers\Controller;
use App\Models\Team;
use App\Services\TeamService;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Validator;
use Illuminate\Validation\ValidationException;

/**
 * Leaving, handing over and deleting a shop, from "Privacy & shops".
 */
class ShopMembershipController extends Controller
{
    public function __construct(private TeamService $teams) {}

    public function leave(Request $request, Team $team): RedirectResponse
    {
        $this->findOwnShop($request, $team);
        $this->authorize('leave', $team);

        $this->teams->leave($team, $request->user());

        return redirect()->route('settings.privacy')->with('success', "You left {$team->name}.");
    }

    public function transfer(Request $request, Team $team): RedirectResponse
    {
        $this->findOwnShop($request, $team);
        $this->authorize('transfer', $team);

        $bag = "transferShop{$team->id}";
        $data = $this->validated($request, $team, $bag, [
            'new_owner' => ['required', 'integer'],
            'password' => ['required', 'current_password'],
        ]);

        $newOwner = $team->users()->whereKey($data['new_owner'])->first();

        try {
            $newOwner ?? throw ValidationException::withMessages(['new_owner' => 'Choose a member of this shop.']);
            $this->teams->transfer($team, $request->user(), $newOwner);
        } catch (ValidationException $e) {
            throw $e->errorBag($bag)->redirectTo($this->sectionOf($team));
        }

        return redirect()->route('settings.privacy')
            ->with('success', "{$newOwner->name} now owns {$team->name}. You're an admin there.");
    }

    public function destroy(Request $request, Team $team): RedirectResponse
    {
        $this->findOwnShop($request, $team);
        $this->authorize('delete', $team);

        $this->validated($request, $team, "deleteShop{$team->id}", [
            'confirm_name' => ['required', 'string', function (string $attribute, mixed $value, callable $fail) use ($team) {
                if (! is_string($value) || trim($value) !== trim($team->name)) {
                    $fail('Type the shop\'s name exactly as shown.');
                }
            }],
            'password' => ['required', 'current_password'],
        ]);

        $this->teams->delete($team, $request->user());

        return redirect()->route('settings.privacy')->with('success', "{$team->name} and everything in it was deleted.");
    }

    /**
     * 404 rather than 403, so other shops' ids aren't confirmed to exist.
     */
    private function findOwnShop(Request $request, Team $team): void
    {
        abort_unless($request->user()->belongsToTeam($team), 404);
    }

    /**
     * Each form has its own error bag, and errors lead back to its shop.
     *
     * @param  array<string, array<int, mixed>>  $rules
     * @return array<string, mixed>
     */
    private function validated(Request $request, Team $team, string $bag, array $rules): array
    {
        try {
            return Validator::make($request->all(), $rules)->validateWithBag($bag);
        } catch (ValidationException $e) {
            throw $e->redirectTo($this->sectionOf($team));
        }
    }

    private function sectionOf(Team $team): string
    {
        return route('settings.privacy').'#shop-'.$team->id;
    }
}
