<?php

namespace App\Support;

use App\Models\GroupDiscussion;
use App\Models\StarterGroupReply;
use Illuminate\Contracts\Pagination\LengthAwarePaginator;
use Illuminate\Database\Eloquent\Collection as EloquentCollection;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\RateLimiter;
use Illuminate\Validation\ValidationException;
use Liberu\SocialNetwork\Communities\Actions\JoinCommunity;
use Liberu\SocialNetwork\Communities\Actions\LeaveCommunity;
use Liberu\SocialNetwork\Communities\Models\Community;
use Liberu\SocialNetwork\Communities\Models\Membership;
use Liberu\SocialNetwork\Profiles\Models\Profile;

/**
 * Everything a member can do in, and read from, a starter group: joining and leaving,
 * discussions and replies. Pages call this so the rules live in one place.
 */
final readonly class StarterGroupActions
{
    public function __construct(private JoinCommunity $joinCommunity, private LeaveCommunity $leaveCommunity) {}

    public function join(Profile $profile, string $slug): void
    {
        DB::transaction(function () use ($slug, $profile): void {
            $group = StarterGroupAccess::groups()->where('slug', $slug)->lockForUpdate()->firstOrFail();

            if (! StarterGroupAccess::memberships($profile)->where('community_id', $group->getKey())->exists()) {
                $this->joinCommunity->handle($profile, $group);
            }
        });
    }

    public function leave(Profile $profile, string $slug): void
    {
        DB::transaction(function () use ($profile, $slug): void {
            [$group, $membership] = $this->lockMembership($profile, $slug);
            abort_if($membership->getAttribute('role') === 'owner', 403);
            $this->leaveCommunity->handle($profile, $group);
        });
    }

    /** @param  array{title: string, body: string}  $data */
    public function startDiscussion(Profile $profile, string $slug, array $data, string $errorKey = 'draftBody'): GroupDiscussion
    {
        return DB::transaction(function () use ($profile, $slug, $data, $errorKey): GroupDiscussion {
            [$group, $membership] = $this->lockMembership($profile, $slug);
            $this->guardMuted($membership, $errorKey);

            $post = RateLimiter::attempt('group-discussions:'.$profile->getKey(), 5, fn () => GroupDiscussion::query()->create([
                'community_id' => $group->getKey(),
                'profile_id' => $profile->getKey(),
                ...$data,
            ]));

            if (! $post instanceof GroupDiscussion) {
                throw ValidationException::withMessages([$errorKey => 'Please wait a minute before starting another discussion.']);
            }

            return $post;
        });
    }

    public function ownedDiscussion(Profile $profile, string $slug, string $discussionId): GroupDiscussion
    {
        return DB::transaction(function () use ($profile, $slug, $discussionId): GroupDiscussion {
            [$group] = $this->lockMembership($profile, $slug);

            return $this->findOwnedDiscussion($group, $profile, $discussionId);
        });
    }

    /** @param  array{title: string, body: string}  $data */
    public function updateDiscussion(Profile $profile, string $slug, string $discussionId, array $data): void
    {
        DB::transaction(function () use ($profile, $slug, $discussionId, $data): void {
            [$group] = $this->lockMembership($profile, $slug);
            $this->findOwnedDiscussion($group, $profile, $discussionId)->update($data);
        });
    }

    public function deleteDiscussion(Profile $profile, string $slug, string $discussionId): void
    {
        DB::transaction(function () use ($profile, $slug, $discussionId): void {
            [$group] = $this->lockMembership($profile, $slug);
            $this->findOwnedDiscussion($group, $profile, $discussionId)->delete();
        });
    }

    /** A reply to a discussion, or to the group's pinned welcome thread when $discussionId is null. */
    public function reply(Profile $profile, string $slug, ?string $discussionId, string $body, string $errorKey = 'reply'): void
    {
        DB::transaction(function () use ($profile, $slug, $discussionId, $body, $errorKey): void {
            [$group, $membership] = $this->lockMembership($profile, $slug);
            $this->guardMuted($membership, $errorKey);
            $post = $discussionId === null ? null : $this->findDiscussion($group, $profile, $discussionId);

            if (! RateLimiter::attempt('starter-group-replies:'.$profile->getKey(), 10, fn () => StarterGroupReply::query()->create([
                'community_id' => $group->getKey(),
                'profile_id' => $profile->getKey(),
                'group_discussion_id' => $post?->getKey(),
                'body' => $body,
            ]))) {
                throw ValidationException::withMessages([$errorKey => 'Please wait a minute before replying again.']);
            }
        });
    }

    /** @return EloquentCollection<int, Community> */
    public function groups(): EloquentCollection
    {
        return StarterGroupAccess::groups()->orderBy('name')->get();
    }

    /**
     * @param  EloquentCollection<int, Community>  $groups
     * @return Collection<string|int, Membership> keyed by community id
     */
    public function memberships(Profile $profile, EloquentCollection $groups): Collection
    {
        return StarterGroupAccess::memberships($profile)->whereIn('community_id', $groups->modelKeys())->get()->keyBy('community_id');
    }

    public function group(string $slug): Community
    {
        return StarterGroupAccess::groups()->where('slug', $slug)->firstOrFail();
    }

    public function membership(Profile $profile, Community $group): ?Membership
    {
        return StarterGroupAccess::memberships($profile)->where('community_id', $group->getKey())->first();
    }

    /** @return LengthAwarePaginator<int, GroupDiscussion> */
    public function discussions(Profile $profile, Community $group, int $perPage = 15): LengthAwarePaginator
    {
        return StarterGroupAccess::visibleAuthors(GroupDiscussion::query()->where('community_id', $group->getKey()), $profile)
            ->with('profile.user')->withCount('replies')->latest('id')->paginate($perPage);
    }

    public function findDiscussion(Community $group, Profile $profile, string $discussionId): GroupDiscussion
    {
        abort_unless(ctype_digit($discussionId), 404);

        return StarterGroupAccess::visibleAuthors(GroupDiscussion::query()->where('community_id', $group->getKey()), $profile)
            ->with('profile.user')->findOrFail($discussionId);
    }

    /** @return Collection<int, StarterGroupReply> oldest first, the latest 50 */
    public function replies(Profile $profile, Community $group, ?GroupDiscussion $post): Collection
    {
        return StarterGroupAccess::visibleAuthors(StarterGroupReply::query()->where('community_id', $group->getKey()), $profile)
            ->where('group_discussion_id', $post?->getKey())
            ->with('profile.user')
            ->latest('id')
            ->limit(50)
            ->get()
            ->reverse()
            ->values();
    }

    /**
     * Ids of the given authors whose profiles the viewer may open.
     *
     * @param  iterable<int, string>  $authorIds
     * @return Collection<string, string>
     */
    public function viewableAuthors(Profile $viewer, iterable $authorIds): Collection
    {
        return MemberProfileAccess::visibleProfiles($viewer)->whereKey(collect($authorIds)->unique()->all())->pluck('id', 'id');
    }

    public function welcome(Community $group): ?string
    {
        return $group->getAttribute('welcome') ?: config('starter-groups.'.$group->getAttribute('slug').'.welcome');
    }

    /** @return array{Community, Membership} */
    private function lockMembership(Profile $profile, string $slug): array
    {
        $group = StarterGroupAccess::groups()->where('slug', $slug)->lockForUpdate()->firstOrFail();
        $membership = StarterGroupAccess::memberships($profile)->where('community_id', $group->getKey())
            ->where('status', 'active')->lockForUpdate()->firstOrFail();

        return [$group, $membership];
    }

    private function guardMuted(Membership $membership, string $errorKey): void
    {
        if ($membership->getAttribute('muted_at') !== null) {
            throw ValidationException::withMessages([$errorKey => 'A moderator has paused your posting in this group.']);
        }
    }

    private function findOwnedDiscussion(Community $group, Profile $profile, string $discussionId): GroupDiscussion
    {
        abort_unless(ctype_digit($discussionId), 404);

        return GroupDiscussion::query()->where('community_id', $group->getKey())
            ->where('profile_id', $profile->getKey())->findOrFail($discussionId);
    }
}
