<?php

declare(strict_types=1);

namespace Coven\Social\Groups;

use App\Models\GroupDiscussion;
use App\Models\StarterGroupReply;
use Coven\Social\Safety\Moderation;
use Coven\Social\Safety\Moderators;
use Coven\Social\Safety\Report;
use Illuminate\Contracts\Auth\Authenticatable;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Facades\DB;
use Liberu\SocialNetwork\Communities\Models\Community;
use Liberu\SocialNetwork\Profiles\Actions\GetProfile;

/**
 * What a group moderator can do, inside one group and nowhere else. Site administrators can do
 * all of it everywhere; a moderator is a member whose role is 'moderator' (or the group's owner).
 * Suspending accounts and the site-wide report queue stay with site administrators.
 */
final readonly class GroupModeration
{
    public function __construct(private GetProfile $profiles, private Moderation $moderation) {}

    public function canModerate(?Authenticatable $user, Community $group): bool
    {
        if ($user === null) {
            return false;
        }

        return Moderators::allows($user) || $this->role($user, $group) !== null;
    }

    /** The one place that decides who sees a group's report tab. */
    public function canSeeReports(?Authenticatable $user, Community $group): bool
    {
        return $this->canModerate($user, $group);
    }

    /** @return list<GroupMember> people asking to join, oldest first */
    public function pending(Community $group): array
    {
        return $this->members($group)->where('status', 'pending')->oldest('id')->get()->all();
    }

    /** @return Builder<GroupMember> */
    public function members(Community $group): Builder
    {
        return GroupMember::query()->where('community_id', $group->getKey())->with('profile.user');
    }

    public function approve(Authenticatable $actor, Community $group, string $profileId): void
    {
        $this->authorize($actor, $group);
        $this->members($group)->where('profile_id', $profileId)->where('status', 'pending')->firstOrFail()->update(['status' => 'active']);
    }

    public function decline(Authenticatable $actor, Community $group, string $profileId): void
    {
        $this->authorize($actor, $group);
        $this->members($group)->where('profile_id', $profileId)->where('status', 'pending')->firstOrFail()->delete();
    }

    public function remove(Authenticatable $actor, Community $group, string $profileId): void
    {
        $this->authorize($actor, $group);
        $target = $this->targetable($actor, $group, $profileId);
        $target->delete();
    }

    public function mute(Authenticatable $actor, Community $group, string $profileId, bool $muted = true): void
    {
        $this->authorize($actor, $group);
        $this->targetable($actor, $group, $profileId)->forceFill(['muted_at' => $muted ? now() : null])->save();
    }

    /** Site administrators only. */
    public function setModerator(Authenticatable $actor, Community $group, string $profileId, bool $moderator): void
    {
        abort_unless(Moderators::allows($actor), 403);
        $membership = $this->members($group)->where('profile_id', $profileId)->where('status', 'active')->firstOrFail();
        abort_if($membership->role === 'owner', 422);
        $membership->update(['role' => $moderator ? 'moderator' : 'member']);
    }

    public function removeDiscussion(Authenticatable $actor, Community $group, string $discussionId): void
    {
        $this->authorize($actor, $group);
        abort_unless(ctype_digit($discussionId), 404);
        GroupDiscussion::query()->where('community_id', $group->getKey())->findOrFail($discussionId)->delete();
    }

    public function removeReply(Authenticatable $actor, Community $group, string $replyId): void
    {
        $this->authorize($actor, $group);
        abort_unless(ctype_digit($replyId), 404);
        StarterGroupReply::query()->where('community_id', $group->getKey())->findOrFail($replyId)->delete();
    }

    /**
     * Reports about discussions and replies in this group. Profile reports are never included.
     *
     * @return Builder<Report>
     */
    public function reports(Community $group): Builder
    {
        return Report::query()->whereIn('target_type', ['discussion', 'reply'])->where('snapshot->group', $group->getAttribute('slug'));
    }

    public function decide(Authenticatable $actor, Community $group, string $reportId, string $action, ?string $note = null): void
    {
        abort_unless($this->canSeeReports($actor, $group), 403);
        $report = $this->reports($group)->findOrFail($reportId);
        abort_unless($report->state === 'open', 409);

        DB::transaction(fn () => $this->moderation->decideInGroup($actor, $report, $action, $note));
    }

    private function authorize(Authenticatable $actor, Community $group): void
    {
        abort_unless($this->canModerate($actor, $group), 403);
    }

    /** A member a moderator may act on: never themselves, the owner, or (for moderators) another moderator. */
    private function targetable(Authenticatable $actor, Community $group, string $profileId): GroupMember
    {
        $target = $this->members($group)->where('profile_id', $profileId)->firstOrFail();
        abort_if($target->role === 'owner' || $profileId === (string) $this->profiles->forUser((int) $actor->getAuthIdentifier())->getKey(), 422);
        abort_if($target->role === 'moderator' && ! Moderators::allows($actor), 403);

        return $target;
    }

    private function role(Authenticatable $user, Community $group): ?string
    {
        $profile = $this->profiles->forUser((int) $user->getAuthIdentifier());
        $role = GroupMember::query()->where('community_id', $group->getKey())->where('profile_id', $profile->getKey())
            ->where('status', 'active')->value('role');

        return in_array($role, ['moderator', 'owner'], true) ? $role : null;
    }
}
