<?php

declare(strict_types=1);

namespace Coven\Social\Filament\Groups\Pages;

use Coven\Social\Filament\Groups\GroupResource;
use Coven\Social\Groups\GroupMember;
use Coven\Social\Groups\GroupModeration;
use Filament\Actions\Action;
use Filament\Resources\Pages\Concerns\InteractsWithRecord;
use Filament\Resources\Pages\Page;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Concerns\InteractsWithTable;
use Filament\Tables\Contracts\HasTable;
use Filament\Tables\Table;
use Illuminate\Database\Eloquent\Builder;
use Liberu\SocialNetwork\Communities\Models\Community;

/** Members of one group: approve requests, remove people, and choose who moderates. */
class GroupMembers extends Page implements HasTable
{
    use InteractsWithRecord;
    use InteractsWithTable;

    protected static string $resource = GroupResource::class;

    protected string $view = 'coven::filament.group-members';

    public function mount(int|string $record): void
    {
        $this->record = $this->resolveRecord($record);
    }

    public function getTitle(): string
    {
        return __(':group members', ['group' => $this->group()->name]);
    }

    public function table(Table $table): Table
    {
        $moderation = app(GroupModeration::class);

        return $table
            ->query(fn (): Builder => $moderation->members($this->group())->orderByRaw("case status when 'pending' then 0 else 1 end")->orderBy('id'))
            ->columns([
                TextColumn::make('profile.user.name')->label(__('Name'))->description(fn (GroupMember $record): string => '@'.$record->profile->handle),
                TextColumn::make('role')->label(__('Role'))->badge()
                    ->formatStateUsing(fn (string $state): string => match ($state) {
                        'owner' => __('Owner'),
                        'moderator' => __('Moderator'),
                        default => __('Member'),
                    })
                    ->color(fn (string $state): string => $state === 'member' ? 'gray' : 'info'),
                TextColumn::make('status')->label(__('Status'))->badge()
                    ->formatStateUsing(fn (string $state): string => $state === 'pending' ? __('Requested') : __('Active'))
                    ->color(fn (string $state): string => $state === 'pending' ? 'warning' : 'success'),
                TextColumn::make('muted_at')->label(__('Posting'))
                    ->state(fn (GroupMember $record): string => $record->muted_at ? __('Paused') : __('Allowed')),
            ])
            ->recordActions([
                Action::make('approve')->label(__('Approve'))->icon('heroicon-o-check')->color('success')
                    ->visible(fn (GroupMember $record): bool => $record->status === 'pending')
                    ->action(fn (GroupMember $record) => $moderation->approve(auth()->user(), $this->group(), (string) $record->profile_id)),
                Action::make('decline')->label(__('Decline'))->icon('heroicon-o-x-mark')->color('gray')->requiresConfirmation()
                    ->visible(fn (GroupMember $record): bool => $record->status === 'pending')
                    ->action(fn (GroupMember $record) => $moderation->decline(auth()->user(), $this->group(), (string) $record->profile_id)),
                Action::make('makeModerator')->label(__('Make moderator'))->icon('heroicon-o-shield-check')
                    ->visible(fn (GroupMember $record): bool => $record->status === 'active' && $record->role === 'member')
                    ->action(fn (GroupMember $record) => $moderation->setModerator(auth()->user(), $this->group(), (string) $record->profile_id, true)),
                Action::make('removeModerator')->label(__('Remove as moderator'))->icon('heroicon-o-shield-exclamation')->color('gray')
                    ->visible(fn (GroupMember $record): bool => $record->role === 'moderator')
                    ->action(fn (GroupMember $record) => $moderation->setModerator(auth()->user(), $this->group(), (string) $record->profile_id, false)),
                Action::make('remove')->label(__('Remove'))->icon('heroicon-o-trash')->color('danger')->requiresConfirmation()
                    ->modalDescription(__('Remove this person from the group? They can ask to join again.'))
                    ->visible(fn (GroupMember $record): bool => $record->role !== 'owner')
                    ->action(fn (GroupMember $record) => $moderation->remove(auth()->user(), $this->group(), (string) $record->profile_id)),
            ])
            ->emptyStateHeading(__('No members yet'));
    }

    private function group(): Community
    {
        /** @var Community $group */
        $group = $this->record;

        return $group;
    }
}
