<?php

declare(strict_types=1);

namespace Coven\Social\Livewire;

use App\Support\StarterGroupActions;
use Coven\Social\Support\GroupStyle;
use Illuminate\Contracts\View\View;
use Liberu\SocialNetwork\Communities\Models\Community;
use Liberu\SocialNetwork\Profiles\Actions\GetProfile;
use Liberu\SocialNetwork\Profiles\Models\Profile;
use Livewire\Component;

/** The starter groups, yours first. */
final class Groups extends Component
{
    public function join(string $slug, StarterGroupActions $groups): void
    {
        $groups->join($this->viewer(), $slug);

        $this->redirectRoute('coven.groups.show', ['group' => $slug], navigate: true);
    }

    public function render(StarterGroupActions $groups): View
    {
        $all = $groups->groups();
        $statuses = $groups->memberships($this->viewer(), $all)->map->status;

        $cards = $all->map(fn (Community $group): array => [
            'slug' => $group->slug,
            'name' => $group->name,
            'description' => $group->description,
            'private' => $group->visibility !== 'public',
            'status' => $statuses->get($group->getKey()),
            'style' => GroupStyle::for($group->slug),
        ]);

        return view('coven::livewire.groups', [
            'joined' => $cards->where('status', 'active')->values(),
            'others' => $cards->where('status', '!==', 'active')->values(),
        ])->layout('coven::layouts.app', ['title' => __('Groups')]);
    }

    private function viewer(): Profile
    {
        return app(GetProfile::class)->forUser((int) auth()->id());
    }
}
