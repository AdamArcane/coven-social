<?php

declare(strict_types=1);

namespace Coven\Social\Filament\Groups;

use Coven\Social\Safety\Moderators;
use Filament\Actions\Action;
use Filament\Actions\EditAction;
use Filament\Forms\Components\Radio;
use Filament\Forms\Components\Textarea;
use Filament\Forms\Components\TextInput;
use Filament\Resources\Resource;
use Filament\Schemas\Components\Section;
use Filament\Schemas\Schema;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Filters\TrashedFilter;
use Filament\Tables\Table;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\SoftDeletingScope;
use Liberu\SocialNetwork\Communities\Models\Community;
use Liberu\SocialNetwork\Communities\Models\Membership;

/** Admin > Community > Groups: create, edit, archive and restore groups, and look after their members. */
class GroupResource extends Resource
{
    protected static ?string $model = Community::class;

    protected static string|\BackedEnum|null $navigationIcon = 'heroicon-o-user-group';

    protected static string|\UnitEnum|null $navigationGroup = 'Community';

    protected static ?string $recordTitleAttribute = 'name';

    protected static ?string $slug = 'groups';

    protected static bool $isScopedToTenant = false;

    public static function isScopedToTenant(): bool
    {
        return false;
    }

    public static function canAccess(): bool
    {
        return Moderators::allows(auth()->user());
    }

    public static function getModelLabel(): string
    {
        return __('group');
    }

    public static function getNavigationLabel(): string
    {
        return __('Groups');
    }

    public static function getEloquentQuery(): Builder
    {
        return parent::getEloquentQuery()->withoutGlobalScopes([SoftDeletingScope::class]);
    }

    public static function form(Schema $schema): Schema
    {
        return $schema->columns(1)->components([
            Section::make(__('About the group'))->schema([
                TextInput::make('name')->label(__('Name'))->required()->maxLength(80),
                Textarea::make('description')->label(__('Description'))->rows(3)->maxLength(300)
                    ->helperText(__('Shown on the groups page and at the top of the group.')),
                Textarea::make('welcome')->label(__('Welcome thread prompt'))->rows(2)->maxLength(300)
                    ->helperText(__('The question pinned at the top of the group. Leave empty to use the default, if there is one.')),
            ]),
            Section::make(__('Who can join'))->schema([
                Radio::make('visibility')->label(__('Visibility'))->required()->default('public')
                    ->options(['public' => __('Public: anyone signed in can join straight away'), 'private' => __('Private: people request to join and a moderator approves')])
                    ->helperText(__('Either way, only active members can read what is said. Changing a public group to private does not remove current members.')),
            ]),
        ]);
    }

    public static function table(Table $table): Table
    {
        return $table
            ->columns([
                TextColumn::make('name')->label(__('Name'))->searchable()->sortable()->description(fn (Community $record): ?string => $record->description),
                TextColumn::make('visibility')->label(__('Visibility'))->badge()
                    ->formatStateUsing(fn (string $state): string => $state === 'public' ? __('Public') : __('Private'))
                    ->color(fn (string $state): string => $state === 'public' ? 'success' : 'warning'),
                TextColumn::make('members')->label(__('Members'))->state(fn (Community $record): int => Membership::query()->where('community_id', $record->getKey())->where('status', 'active')->count()),
                TextColumn::make('requests')->label(__('Requests'))->badge()->color('warning')
                    ->state(fn (Community $record): int => Membership::query()->where('community_id', $record->getKey())->where('status', 'pending')->count()),
                TextColumn::make('deleted_at')->label(__('Status'))->badge()
                    ->state(fn (Community $record): string => $record->trashed() ? __('Archived') : __('Open'))
                    ->color(fn (string $state): string => $state === __('Archived') ? 'danger' : 'success'),
            ])
            ->filters([TrashedFilter::make()->label(__('Archived'))])
            ->recordActions([
                Action::make('members')->label(__('Members'))->icon('heroicon-o-users')
                    ->url(fn (Community $record): string => static::getUrl('members', ['record' => $record])),
                EditAction::make(),
                Action::make('archive')->label(__('Archive'))->icon('heroicon-o-archive-box')->color('warning')
                    ->requiresConfirmation()
                    ->modalDescription(__('Archive this group? It disappears from the app and its invite links stop working. Nothing is deleted and you can restore it.'))
                    ->visible(fn (Community $record): bool => ! $record->trashed())
                    ->action(fn (Community $record) => $record->delete()),
                Action::make('restore')->label(__('Restore'))->icon('heroicon-o-arrow-uturn-left')->color('success')
                    ->requiresConfirmation()
                    ->visible(fn (Community $record): bool => $record->trashed())
                    ->action(fn (Community $record) => $record->restore()),
            ])
            ->defaultSort('name');
    }

    public static function getPages(): array
    {
        return [
            'index' => Pages\ListGroups::route('/'),
            'create' => Pages\CreateGroup::route('/create'),
            'edit' => Pages\EditGroup::route('/{record}/edit'),
            'members' => Pages\GroupMembers::route('/{record}/members'),
        ];
    }
}
