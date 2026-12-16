<?php

namespace App\Models;

use App\Models\Concerns\BelongsToTeam;
use Illuminate\Support\Collection;
use Spatie\Activitylog\Models\Activity as SpatieActivity;

/**
 * An audit log entry ("who did what, when"), scoped to the current team
 * like products and categories. New entries get the current team's id
 * unless the code logging them sets one explicitly.
 *
 * Entries that name someone other than the person acting ("removed Ali") also
 * keep the text with placeholders ("removed :member") and that person's id,
 * so the name can be left out of a download, or erased with their account.
 *
 * @property int|null $team_id
 * @property Collection<string, mixed>|null $properties
 */
class Activity extends SpatieActivity
{
    use BelongsToTeam;

    /**
     * For entries written before placeholders were kept.
     */
    private const WITHOUT_NAMES = [
        'member_invited' => 'invited someone',
        'member_removed' => 'removed a member from the shop',
        'role_changed' => 'changed a member\'s role',
        'impersonation_started' => 'started viewing the shop as a member',
        'impersonation_stopped' => 'stopped viewing the shop as a member',
    ];

    /**
     * Describe something done to a person. $template has :member and/or :email
     * where they are named. An invited person may have no account yet.
     */
    public function nameMember(string $template, ?User $member = null, ?string $email = null): void
    {
        $this->description = self::withNames($template, (string) $member?->name, $email ?? (string) $member?->email);
        $this->properties = collect($this->properties)->merge(['template' => $template, 'member_id' => $member?->id]);
    }

    /**
     * The description with everyone else's name and email left out.
     */
    public function descriptionWithoutPeople(string $label = 'another person'): string
    {
        $template = $this->properties?->get('template');

        return is_string($template)
            ? strtr($template, [':member (:email)' => $label, ':member' => $label, ':email' => $label])
            : self::WITHOUT_NAMES[$this->event] ?? $this->description;
    }

    /**
     * The address in an "invited ali@... as staff" entry.
     */
    public function invitedEmail(): ?string
    {
        return $this->event === 'member_invited' && preg_match('/^invited (\S+@\S+) as \w+$/', $this->description, $match)
            ? $match[1]
            : null;
    }

    /**
     * Take the person's name and email out of this entry for good.
     */
    public function forgetMember(): void
    {
        $this->description = $this->descriptionWithoutPeople('a deleted user');
        $this->properties = collect($this->properties)->except('member_id');
        $this->save();
    }

    /**
     * What an entry says with the placeholders filled in.
     */
    public static function withNames(string $template, string $name, string $email): string
    {
        return strtr($template, [':member' => $name, ':email' => $email]);
    }

    /**
     * Who did it, for display.
     */
    public function causerName(): string
    {
        return $this->causer->name ?? ($this->causer_id ? 'Deleted user' : 'System');
    }

    /**
     * The changed fields as [field => [old, new]], for display.
     *
     * @return array<string, array{0: mixed, 1: mixed}>
     */
    public function fieldChanges(): array
    {
        $new = $this->properties->get('attributes', []);
        $old = $this->properties->get('old', []);

        return collect($new)
            ->mapWithKeys(fn ($value, $field) => [$field => [$old[$field] ?? null, $value]])
            ->all();
    }
}
