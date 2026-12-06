<?php

use App\Models\GroupDiscussion;
use App\Models\StarterGroupReply;
use App\Models\User;
use App\Support\StarterGroupActions;
use Coven\Social\Filament\Groups\GroupResource;
use Coven\Social\Filament\Groups\Pages\CreateGroup;
use Coven\Social\Filament\Groups\Pages\EditGroup;
use Coven\Social\Filament\Groups\Pages\GroupMembers;
use Coven\Social\Filament\Groups\Pages\ListGroups;
use Coven\Social\Groups\GroupModeration;
use Coven\Social\Invites\Invites;
use Coven\Social\Livewire\Discussion;
use Coven\Social\Livewire\Group;
use Coven\Social\Livewire\Groups;
use Coven\Social\Safety\Reports;
use Database\Seeders\StarterGroupsSeeder;
use Filament\Facades\Filament;
use Illuminate\Support\Str;
use Liberu\Foundation\Organizations\Models\Team;
use Liberu\SocialNetwork\Communities\Models\Community;
use Liberu\SocialNetwork\Communities\Models\Membership;
use Liberu\SocialNetwork\Profiles\Contracts\ProfileRepository;
use Liberu\SocialNetwork\Profiles\Models\Profile;
use Livewire\Livewire;
use Symfony\Component\HttpKernel\Exception\HttpException;

function gaUser(string $name, bool $admin = false): User
{
    $email = strtolower(str_replace(' ', '.', $name)).'@example.com';
    if ($admin) {
        config(['app.admin_emails' => [$email]]);
    }
    $user = User::factory()->create(['name' => $name, 'email' => $email, 'onboarding_completed_at' => now()]);
    app(ProfileRepository::class)->forUser($user->getKey())->update(['handle' => strtolower(str_replace(' ', '', $name)), 'visibility' => 'public']);

    return $user;
}

function gaProfile(User $user): Profile
{
    return app(ProfileRepository::class)->forUser($user->getKey());
}

function gaGroup(string $visibility = 'private', string $slug = 'quiet-room'): Community
{
    $group = new Community();
    $group->forceFill(['id' => (string) Str::uuid(), 'owner_profile_id' => gaProfile(User::factory()->create())->getKey(), 'name' => 'Quiet Room', 'slug' => $slug, 'description' => 'A small room.', 'visibility' => $visibility, 'managed' => true, 'welcome' => 'Hello from the DB'])->save();
    Membership::query()->create(['community_id' => $group->getKey(), 'profile_id' => $group->owner_profile_id, 'role' => 'owner', 'status' => 'active']);

    return $group;
}

function gaJoin(Community $group, User $user, string $role = 'member', string $status = 'active'): Membership
{
    return Membership::query()->create(['community_id' => $group->getKey(), 'profile_id' => gaProfile($user)->getKey(), 'role' => $role, 'status' => $status]);
}

beforeEach(function () {
    $this->seed(StarterGroupsSeeder::class);
    $this->admin = gaUser('Site Admin', true);
    $this->mod = gaUser('Group Mod');
    $this->member = gaUser('Plain Member');
    $this->group = gaGroup();
    gaJoin($this->group, $this->mod, 'moderator');
    gaJoin($this->group, $this->member);
});

it('keeps starter groups working and uses the stored welcome text with config as fallback', function () {
    $this->actingAs($this->member);
    Livewire::test(Groups::class)->assertSee('The Front Porch')->assertSee('Quiet Room')->assertSee('Private');
    expect(app(StarterGroupActions::class)->welcome(Community::query()->where('slug', 'small-wins')->first()))->toContain('little credit')
        ->and(app(StarterGroupActions::class)->welcome($this->group))->toBe('Hello from the DB');
});

it('lets someone request to join a private group and shows the pending state', function () {
    $newcomer = gaUser('New Comer');
    $this->actingAs($newcomer);

    Livewire::test(Groups::class)->assertSee('Request to join')->call('join', 'quiet-room')->assertRedirect();
    expect(Membership::query()->where('profile_id', gaProfile($newcomer)->getKey())->value('status'))->toBe('pending');

    Livewire::test(Group::class, ['group' => 'quiet-room'])->assertSee('Request sent')->assertSee('Your request is waiting')->assertDontSee('Hello from the DB');
    Livewire::test(Groups::class)->assertSee('Request sent');
});

it('hides private content from non-members', function () {
    GroupDiscussion::query()->create(['community_id' => $this->group->getKey(), 'profile_id' => gaProfile($this->member)->getKey(), 'title' => 'Secret topic', 'body' => 'Secret body']);
    $this->actingAs(gaUser('Outsider'));

    Livewire::test(Group::class, ['group' => 'quiet-room'])->assertSee('A private group')->assertDontSee('Secret topic');
});

it('lets a moderator approve, decline, mute, and remove members in their own group', function () {
    $a = gaUser('Req One');
    $b = gaUser('Req Two');
    gaJoin($this->group, $a, status: 'pending');
    gaJoin($this->group, $b, status: 'pending');
    $this->actingAs($this->mod);

    Livewire::test(Group::class, ['group' => 'quiet-room'])
        ->set('tab', 'requests')->assertSee('Req One')
        ->call('approve', gaProfile($a)->getKey())
        ->call('decline', gaProfile($b)->getKey())
        ->set('tab', 'members')->assertSee('Plain Member')
        ->call('muteMember', gaProfile($this->member)->getKey(), true)
        ->assertSee('Posting paused')
        ->call('muteMember', gaProfile($this->member)->getKey(), false)
        ->call('removeMember', gaProfile($this->member)->getKey());

    expect(Membership::query()->where('profile_id', gaProfile($a)->getKey())->value('status'))->toBe('active')
        ->and(Membership::query()->where('profile_id', gaProfile($b)->getKey())->exists())->toBeFalse()
        ->and(Membership::query()->where('profile_id', gaProfile($this->member)->getKey())->exists())->toBeFalse();
});

it('stops muted members posting but lets them read', function () {
    Membership::query()->where('profile_id', gaProfile($this->member)->getKey())->update(['muted_at' => now()]);
    $this->actingAs($this->member);

    Livewire::test(Group::class, ['group' => 'quiet-room'])->assertSee('paused your posting')
        ->set('reply', 'hi')->call('postReply')->assertHasErrors('reply');
});

it('does not let moderators act on owners, other moderators, themselves, or other groups', function () {
    $other = gaGroup('public', 'other-room');
    gaJoin($other, $this->member);
    $otherMod = gaUser('Other Mod');
    gaJoin($this->group, $otherMod, 'moderator');
    $this->actingAs($this->mod);

    $fresh = fn (string $slug = 'quiet-room') => Livewire::test(Group::class, ['group' => $slug]);
    $fresh()->call('removeMember', gaProfile($otherMod)->getKey())->assertForbidden();
    $fresh()->call('removeMember', gaProfile($this->mod)->getKey())->assertStatus(422);
    $fresh()->call('removeMember', (string) $this->group->owner_profile_id)->assertStatus(422);

    $this->actingAs($this->member);
    Livewire::test(Group::class, ['group' => 'quiet-room'])->call('removeMember', gaProfile($otherMod)->getKey())->assertForbidden()
        ->assertDontSee('Moderating');

    $this->actingAs($this->mod);
    Livewire::test(Group::class, ['group' => 'other-room'])->assertDontSee('Moderating')->call('removeMember', gaProfile($this->member)->getKey())->assertForbidden();
});

it('lets moderators remove discussions and replies in their group only', function () {
    $post = GroupDiscussion::query()->create(['community_id' => $this->group->getKey(), 'profile_id' => gaProfile($this->member)->getKey(), 'title' => 'Mine', 'body' => 'x']);
    $reply = StarterGroupReply::query()->create(['community_id' => $this->group->getKey(), 'profile_id' => gaProfile($this->member)->getKey(), 'group_discussion_id' => $post->id, 'body' => 'zzz-reply-body']);
    $welcome = StarterGroupReply::query()->create(['community_id' => $this->group->getKey(), 'profile_id' => gaProfile($this->member)->getKey(), 'body' => 'hello there']);
    $this->actingAs($this->mod);

    Livewire::test(Discussion::class, ['group' => 'quiet-room', 'discussion' => (string) $post->id])->assertSee('Remove reply')
        ->call('removeReply', (string) $reply->id)->assertDontSee('zzz-reply-body')
        ->call('removeAsModerator')->assertRedirect();
    Livewire::test(Group::class, ['group' => 'quiet-room'])->call('removeReply', (string) $welcome->id);
    expect(GroupDiscussion::query()->count())->toBe(0)->and(StarterGroupReply::query()->count())->toBe(0);

    $starterPost = GroupDiscussion::query()->create(['community_id' => Community::query()->where('slug', 'small-wins')->value('id'), 'profile_id' => gaProfile($this->member)->getKey(), 'title' => 'Elsewhere', 'body' => 'x']);
    Livewire::test(Group::class, ['group' => 'quiet-room'])->call('removeDiscussion', (string) $starterPost->id)->assertNotFound();

    $mine = GroupDiscussion::query()->create(['community_id' => $this->group->getKey(), 'profile_id' => gaProfile($this->member)->getKey(), 'title' => 'Again', 'body' => 'x']);
    Livewire::test(Group::class, ['group' => 'quiet-room'])->call('removeDiscussion', (string) $mine->id);
    Livewire::test(Group::class, ['group' => 'quiet-room'])->call('removeDiscussion', 'abc')->assertNotFound();
    Livewire::test(Group::class, ['group' => 'quiet-room'])->call('removeReply', 'abc')->assertNotFound();
});

it('gives group moderators a scoped reports tab and never suspend or profile reports', function () {
    $post = GroupDiscussion::query()->create(['community_id' => $this->group->getKey(), 'profile_id' => gaProfile($this->member)->getKey(), 'title' => 'Rude', 'body' => 'rude body']);
    $reporter = gaProfile($this->mod);
    $report = app(Reports::class)->file($reporter, 'discussion', (string) $post->id, (string) gaProfile($this->member)->getKey(), 'unkind', null, ['group' => 'quiet-room', 'title' => 'Rude', 'body' => 'rude body']);
    $elsewhere = app(Reports::class)->file($reporter, 'discussion', '999', (string) gaProfile($this->member)->getKey(), 'spam', null, ['group' => 'small-wins', 'title' => 'Elsewhere', 'body' => 'b']);
    $profileReport = app(Reports::class)->file($reporter, 'profile', (string) gaProfile($this->member)->getKey(), (string) gaProfile($this->member)->getKey(), 'unkind');
    $urgent = app(Reports::class)->file(gaProfile($this->member), 'discussion', '998', null, 'worried', null, ['group' => 'quiet-room', 'body' => 'help']);
    $this->actingAs($this->mod);

    Livewire::test(Group::class, ['group' => 'quiet-room'])->set('tab', 'reports')
        ->assertSee('Rude')->assertSee('Urgent')->assertDontSee('Elsewhere')->assertDontSee('Suspend')
        ->set("notes.{$report->id}", 'checked')
        ->call('decide', $report->id, 'remove')
        ->call('decide', $urgent->id, 'dismiss')
        ->assertSee('Removed')->assertSee('Dismissed');
    Livewire::test(Group::class, ['group' => 'quiet-room'])->call('decide', $elsewhere->id, 'dismiss')->assertNotFound();
    Livewire::test(Group::class, ['group' => 'quiet-room'])->call('decide', $profileReport->id, 'dismiss')->assertNotFound();
    expect(GroupDiscussion::query()->count())->toBe(0)->and($report->fresh()->state)->toBe('resolved');

    $again = app(Reports::class)->file($reporter, 'discussion', '997', null, 'other', null, ['group' => 'quiet-room', 'body' => 'x']);
    Livewire::test(Group::class, ['group' => 'quiet-room'])->call('decide', $again->id, 'suspend')->assertStatus(422);
    Livewire::test(Group::class, ['group' => 'quiet-room'])->call('decide', $report->id, 'dismiss')->assertStatus(409);

    $this->actingAs($this->member);
    Livewire::test(Group::class, ['group' => 'quiet-room'])->call('decide', $again->id, 'dismiss')->assertForbidden();
});

it('lets site admins moderate any group they can open, and only admins promote moderators', function () {
    gaJoin($this->group, $this->admin);
    $this->actingAs($this->admin);
    Livewire::test(Group::class, ['group' => 'quiet-room'])->assertSee('Moderating')
        ->call('removeMember', gaProfile($this->mod)->getKey());
    expect(Membership::query()->where('profile_id', gaProfile($this->mod)->getKey())->exists())->toBeFalse();

    $moderation = app(GroupModeration::class);
    expect(fn () => $moderation->setModerator($this->mod, $this->group, (string) gaProfile($this->member)->getKey(), true))->toThrow(HttpException::class);
});

it('keeps archived groups out of the app and out of invite links', function () {
    $invite = app(Invites::class)->link(gaProfile($this->member), $this->group);
    expect(app(Invites::class)->find($invite->code))->not->toBeNull();

    $this->group->delete();
    $this->actingAs($this->member);

    expect(app(Invites::class)->find($invite->code))->toBeNull();
    Livewire::test(Groups::class)->assertDontSee('Quiet Room');
    $this->get(route('coven.groups.show', ['group' => 'quiet-room']))->assertNotFound();
});

describe('admin screens', function () {
    beforeEach(function () {
        $this->actingAs($this->admin);
        Filament::setCurrentPanel(Filament::getPanel('admin'));
        Filament::setTenant(Team::factory()->create(['user_id' => $this->admin->id]));
    });

    it('is closed to non-admins', function () {
        $this->actingAs($this->member);
        expect(GroupResource::canAccess())->toBeFalse();
    });

    it('creates, edits, archives and restores groups', function () {
        $this->actingAs($this->admin);
        expect(GroupResource::canAccess())->toBeTrue();

        Livewire::test(CreateGroup::class)
            ->fillForm(['name' => 'Night Owls', 'description' => 'Up late.', 'welcome' => 'Why are you awake?', 'visibility' => 'private'])
            ->call('create')->assertHasNoFormErrors();
        $group = Community::query()->where('slug', 'night-owls')->firstOrFail();
        expect($group->visibility)->toBe('private')->and($group->managed)->toBeTruthy()
            ->and(Membership::query()->where('community_id', $group->id)->value('role'))->toBe('owner');

        Livewire::test(CreateGroup::class)->fillForm(['name' => 'Night Owls', 'visibility' => 'public'])->call('create');
        expect(Community::query()->where('slug', 'night-owls-2')->exists())->toBeTrue();

        Livewire::test(EditGroup::class, ['record' => $group->id])->fillForm(['name' => 'Night Owls Club', 'visibility' => 'public'])->call('save')->assertHasNoFormErrors();
        expect($group->fresh()->name)->toBe('Night Owls Club')->and($group->fresh()->slug)->toBe('night-owls');

        Livewire::test(ListGroups::class)->assertCanSeeTableRecords([$group])
            ->callTableAction('archive', $group);
        expect($group->fresh()->trashed())->toBeTrue();
        Livewire::test(ListGroups::class)->filterTable('trashed', true)->callTableAction('restore', $group);
        expect($group->fresh()->trashed())->toBeFalse();
    });

    it('manages members and moderators', function () {
        $req = gaUser('Req Three');
        $pending = gaJoin($this->group, $req, status: 'pending');
        $this->actingAs($this->admin);
        $page = Livewire::test(GroupMembers::class, ['record' => $this->group->id])->assertSee('Req Three');
        $page->callTableAction('approve', $pending)->callTableAction('makeModerator', $pending);
        expect($pending->fresh()->role)->toBe('moderator')->and($pending->fresh()->status)->toBe('active');
        $page->callTableAction('removeModerator', $pending)->callTableAction('remove', $pending);
        expect(Membership::query()->whereKey($pending->id)->exists())->toBeFalse();
        $declined = gaJoin($this->group, gaUser('Req Four'), status: 'pending');
        $page->callTableAction('decline', $declined);
        expect(Membership::query()->whereKey($declined->id)->exists())->toBeFalse();
    });
});
