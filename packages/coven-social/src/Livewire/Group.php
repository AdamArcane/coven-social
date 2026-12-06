<?php

declare(strict_types=1);

namespace Coven\Social\Livewire;

use App\Support\StarterGroupActions;
use Coven\Social\Encouragement\ReplyWish;
use Coven\Social\Encouragement\ReplyWishes;
use Coven\Social\Groups\GroupModeration;
use Coven\Social\Safety\Moderators;
use Coven\Social\Safety\Mute;
use Coven\Social\Safety\Mutes;
use Coven\Social\Safety\Reports;
use Coven\Social\Support\GroupStyle;
use Illuminate\Contracts\Auth\Authenticatable;
use Illuminate\Contracts\View\View;
use Illuminate\Validation\Rule;
use Liberu\SocialNetwork\Profiles\Actions\GetProfile;
use Liberu\SocialNetwork\Profiles\Models\Profile;
use Livewire\Attributes\Locked;
use Livewire\Attributes\On;
use Livewire\Attributes\Url;
use Livewire\Component;

/** One group: its welcome thread and discussions, and starting a new one. */
final class Group extends Component
{
    private const PAGE_SIZE = 15;

    #[Locked]
    public string $group;

    public string $draftTitle = '';

    public string $draftBody = '';

    public ?string $draftWish = null;

    public string $reply = '';

    public int $limit = self::PAGE_SIZE;

    /** discussions|requests|members|reports. The last three are for moderators. */
    #[Url(as: 'tab', except: 'discussions')]
    public string $tab = 'discussions';

    /** @var array<string, string> private notes typed per report id */
    public array $notes = [];

    public function mount(string $group, StarterGroupActions $groups): void
    {
        $this->group = $groups->group($group)->slug;
    }

    public function join(StarterGroupActions $groups): void
    {
        $groups->join($this->viewer(), $this->group);
    }

    public function leave(StarterGroupActions $groups): void
    {
        $groups->leave($this->viewer(), $this->group);
    }

    public function startDiscussion(StarterGroupActions $groups, ReplyWishes $wishes): void
    {
        $this->draftTitle = trim($this->draftTitle);
        $this->draftBody = trim($this->draftBody);
        $data = $this->validate([
            'draftTitle' => ['required', 'string', 'max:120'],
            'draftBody' => ['required', 'string', 'max:5000'],
            'draftWish' => ['nullable', Rule::enum(ReplyWish::class)],
        ], [], ['draftTitle' => 'title', 'draftBody' => 'post']);

        $post = $groups->startDiscussion($this->viewer(), $this->group, ['title' => $data['draftTitle'], 'body' => $data['draftBody']]);
        $wishes->set(ReplyWishes::DISCUSSION, (string) $post->getKey(), ReplyWish::tryFromInput($data['draftWish'] ?? null));

        $this->redirectRoute('coven.groups.discussion', ['group' => $this->group, 'discussion' => $post->getKey()], navigate: true);
    }

    public function postReply(StarterGroupActions $groups): void
    {
        $this->reply = trim($this->reply);
        $data = $this->validate(['reply' => ['required', 'string', 'max:2000']]);

        $groups->reply($this->viewer(), $this->group, null, $data['reply']);

        $this->reset('reply');
    }

    public function approve(string $profileId, GroupModeration $moderation, StarterGroupActions $groups): void
    {
        $moderation->approve($this->actor(), $groups->group($this->group), $profileId);
    }

    public function decline(string $profileId, GroupModeration $moderation, StarterGroupActions $groups): void
    {
        $moderation->decline($this->actor(), $groups->group($this->group), $profileId);
    }

    public function removeMember(string $profileId, GroupModeration $moderation, StarterGroupActions $groups): void
    {
        $moderation->remove($this->actor(), $groups->group($this->group), $profileId);
    }

    public function muteMember(string $profileId, bool $muted, GroupModeration $moderation, StarterGroupActions $groups): void
    {
        $moderation->mute($this->actor(), $groups->group($this->group), $profileId, $muted);
    }

    public function removeDiscussion(string $discussionId, GroupModeration $moderation, StarterGroupActions $groups): void
    {
        $moderation->removeDiscussion($this->actor(), $groups->group($this->group), $discussionId);
    }

    public function removeReply(string $replyId, GroupModeration $moderation, StarterGroupActions $groups): void
    {
        $moderation->removeReply($this->actor(), $groups->group($this->group), $replyId);
    }

    public function decide(string $reportId, string $action, GroupModeration $moderation, StarterGroupActions $groups): void
    {
        $moderation->decide($this->actor(), $groups->group($this->group), $reportId, $action, $this->notes[$reportId] ?? null);
        unset($this->notes[$reportId]);
    }

    public function loadMore(): void
    {
        $this->limit += self::PAGE_SIZE;
    }

    #[On('coven-safety-changed')]
    public function safetyChanged(): void
    {
        // Re-rendering re-reads mutes and blocks.
    }

    public function render(StarterGroupActions $groups, ReplyWishes $wishes, GroupModeration $moderation): View
    {
        $viewer = $this->viewer();
        $group = $groups->group($this->group);
        $membership = $groups->membership($viewer, $group);
        $isMember = $membership?->status === 'active';

        $discussions = $isMember ? $groups->discussions($viewer, $group, $this->limit) : null;
        $replies = $isMember ? $groups->replies($viewer, $group, null) : collect();
        $canModerate = $moderation->canModerate($this->actor(), $group);
        $tabs = $canModerate ? ['discussions', 'requests', 'members', 'reports'] : ['discussions'];
        $tab = in_array($this->tab, $tabs, true) ? $this->tab : 'discussions';
        $authorIds = $replies->pluck('profile_id')->merge($discussions?->getCollection()->pluck('profile_id') ?? []);

        return view('coven::livewire.group', [
            'model' => $group,
            'style' => GroupStyle::for($group->slug),
            'isMember' => $isMember,
            'isPending' => $membership?->status === 'pending',
            'viewerMuted' => $isMember && $membership->getAttribute('muted_at') !== null,
            'hasOtherStatus' => $membership !== null && ! $isMember,
            'canLeave' => $isMember && $membership->role !== 'owner',
            'welcome' => $groups->welcome($group),
            'isPrivate' => $group->visibility !== 'public',
            'canModerate' => $canModerate,
            'isSiteAdmin' => Moderators::allows($this->actor()),
            'tab' => $tab,
            'pending' => $canModerate ? $moderation->pending($group) : [],
            'members' => $canModerate && $tab === 'members' ? $moderation->members($group)->where('status', 'active')->orderBy('id')->get() : collect(),
            'reports' => $moderation->canSeeReports($this->actor(), $group) && $tab === 'reports'
                ? $moderation->reports($group)->with(['reporter.user', 'targetAuthor.user', 'actions.actor'])->orderByRaw("case when state = 'open' then 0 else 1 end")->orderByRaw("case when priority = 'urgent' then 0 else 1 end")->latest()->limit(25)->get()
                : collect(),
            'openReports' => $canModerate ? $moderation->reports($group)->where('state', 'open')->count() : 0,
            'reasons' => Reports::reasons(),
            'discussions' => $discussions,
            'replies' => $replies,
            'viewableAuthors' => $groups->viewableAuthors($viewer, $authorIds),
            'viewerId' => $viewer->getKey(),
            'mutedInFeed' => app(Mutes::class)->isMuted($viewer, Mute::GROUP, (string) $group->getKey()),
            'wishes' => $discussions === null ? [] : $wishes->for(ReplyWishes::DISCUSSION, $discussions->getCollection()->modelKeys()),
        ])->layout('coven::layouts.app', ['title' => $group->name]);
    }

    private function actor(): Authenticatable
    {
        return auth()->user();
    }

    private function viewer(): Profile
    {
        return app(GetProfile::class)->forUser((int) auth()->id());
    }
}
