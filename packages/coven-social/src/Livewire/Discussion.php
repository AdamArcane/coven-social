<?php

declare(strict_types=1);

namespace Coven\Social\Livewire;

use App\Support\StarterGroupActions;
use Coven\Social\Encouragement\People;
use Coven\Social\Encouragement\ReplyWish;
use Coven\Social\Encouragement\ReplyWishes;
use Coven\Social\Encouragement\WarmThoughts;
use Coven\Social\Groups\GroupModeration;
use Coven\Social\Support\GroupStyle;
use Illuminate\Contracts\View\View;
use Illuminate\Database\Eloquent\ModelNotFoundException;
use Illuminate\Support\Facades\Gate;
use Illuminate\Validation\Rule;
use InvalidArgumentException;
use Liberu\SocialNetwork\Communities\Models\Community;
use Liberu\SocialNetwork\Profiles\Actions\GetProfile;
use Liberu\SocialNetwork\Profiles\Models\Profile;
use Livewire\Attributes\Locked;
use Livewire\Attributes\On;
use Livewire\Component;

/** A discussion in a group, its replies, and the author's edit and delete. */
final class Discussion extends Component
{
    #[Locked]
    public string $group;

    #[Locked]
    public string $discussion;

    public string $reply = '';

    public string $draftTitle = '';

    public string $draftBody = '';

    public ?string $draftWish = null;

    public bool $editing = false;

    public function mount(string $group, string $discussion, StarterGroupActions $groups): void
    {
        $this->group = $groups->group($group)->slug;
        $this->discussion = $discussion;
        $this->ensureMember($groups);
    }

    public function postReply(StarterGroupActions $groups): void
    {
        $this->reply = trim($this->reply);
        $data = $this->validate(['reply' => ['required', 'string', 'max:2000']]);

        $groups->reply($this->viewer(), $this->group, $this->discussion, $data['reply']);

        $this->reset('reply');
    }

    public function edit(StarterGroupActions $groups, ReplyWishes $wishes): void
    {
        $post = $groups->ownedDiscussion($this->viewer(), $this->group, $this->discussion);
        $this->draftTitle = $post->title;
        $this->draftBody = $post->body;
        $this->draftWish = $wishes->of(ReplyWishes::DISCUSSION, (string) $post->getKey())?->value;
        $this->editing = true;
    }

    public function cancelEdit(): void
    {
        $this->reset('editing', 'draftTitle', 'draftBody', 'draftWish');
        $this->resetValidation(['draftTitle', 'draftBody']);
    }

    public function save(StarterGroupActions $groups, ReplyWishes $wishes): void
    {
        $this->draftTitle = trim($this->draftTitle);
        $this->draftBody = trim($this->draftBody);
        $data = $this->validate([
            'draftTitle' => ['required', 'string', 'max:120'],
            'draftBody' => ['required', 'string', 'max:5000'],
            'draftWish' => ['nullable', Rule::enum(ReplyWish::class)],
        ], [], ['draftTitle' => 'title', 'draftBody' => 'post']);

        $groups->updateDiscussion($this->viewer(), $this->group, $this->discussion, ['title' => $data['draftTitle'], 'body' => $data['draftBody']]);
        $wishes->set(ReplyWishes::DISCUSSION, $this->discussion, ReplyWish::tryFromInput($data['draftWish'] ?? null));

        $this->cancelEdit();
    }

    /** "Thinking of you", sent to the person who started this discussion. */
    public function thinkingOfYou(StarterGroupActions $groups, WarmThoughts $warmThoughts): void
    {
        $viewer = $this->viewer();
        Gate::authorize('social-network.engagement.create', [$viewer]);
        $post = $groups->findDiscussion($this->ensureMember($groups), $viewer, $this->discussion);
        $post->loadMissing('profile');

        try {
            $warmThoughts->send($viewer, $post->profile, ReplyWishes::DISCUSSION, (string) $post->getKey());
        } catch (InvalidArgumentException) {
            return;
        }

        $this->skipRender();
    }

    public function delete(StarterGroupActions $groups): void
    {
        $groups->deleteDiscussion($this->viewer(), $this->group, $this->discussion);

        $this->redirectRoute('coven.groups.show', ['group' => $this->group], navigate: true);
    }

    public function removeAsModerator(StarterGroupActions $groups, GroupModeration $moderation): void
    {
        $moderation->removeDiscussion(auth()->user(), $groups->group($this->group), $this->discussion);

        $this->redirectRoute('coven.groups.show', ['group' => $this->group], navigate: true);
    }

    public function removeReply(string $replyId, StarterGroupActions $groups, GroupModeration $moderation): void
    {
        $moderation->removeReply(auth()->user(), $groups->group($this->group), $replyId);
    }

    /** After blocking its author the discussion is hidden from you; go back to the group. */
    #[On('coven-safety-changed')]
    public function safetyChanged(StarterGroupActions $groups): void
    {
        try {
            $groups->findDiscussion($this->ensureMember($groups), $this->viewer(), $this->discussion);
        } catch (ModelNotFoundException) {
            $this->redirectRoute('coven.groups.show', ['group' => $this->group], navigate: true);
        }
    }

    public function render(StarterGroupActions $groups, ReplyWishes $wishes, WarmThoughts $warmThoughts, GroupModeration $moderation): View
    {
        $viewer = $this->viewer();
        $group = $this->ensureMember($groups);
        $post = $groups->findDiscussion($group, $viewer, $this->discussion);
        $replies = $groups->replies($viewer, $group, $post);
        $id = (string) $post->getKey();
        $ownsPost = $post->profile_id === $viewer->getKey();

        return view('coven::livewire.discussion', [
            'model' => $group,
            'style' => GroupStyle::for($group->slug),
            'post' => $post,
            'ownsPost' => $ownsPost,
            'canModerate' => $moderation->canModerate(auth()->user(), $group),
            'authorName' => People::name($post->profile),
            'wish' => $wishes->of(ReplyWishes::DISCUSSION, $id),
            'canWarm' => ! $ownsPost && Gate::allows('social-network.engagement.create', [$viewer]),
            'warmSent' => isset($warmThoughts->sentBy($viewer, ReplyWishes::DISCUSSION, [$id])[$id]),
            'warmFrom' => $ownsPost ? ($warmThoughts->namesFor($viewer, ReplyWishes::DISCUSSION, [$id])[$id] ?? []) : [],
            'replies' => $replies,
            'viewableAuthors' => $groups->viewableAuthors($viewer, $replies->pluck('profile_id')->push($post->profile_id)),
            'viewerId' => $viewer->getKey(),
        ])->layout('coven::layouts.app', ['title' => $post->title]);
    }

    private function ensureMember(StarterGroupActions $groups): Community
    {
        $group = $groups->group($this->group);
        abort_unless($groups->membership($this->viewer(), $group)?->status === 'active', 404);

        return $group;
    }

    private function viewer(): Profile
    {
        return app(GetProfile::class)->forUser((int) auth()->id());
    }
}
