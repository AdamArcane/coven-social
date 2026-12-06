<div>
    <div class="px-4 pt-5 sm:px-0 lg:pt-8">
        <a href="{{ route('coven.groups') }}" wire:navigate
           class="-ml-2 inline-flex items-center gap-1.5 rounded-full px-2 py-1 text-sm text-ink-muted transition-colors hover:bg-surface-sunken/70 hover:text-ink">
            <x-coven::icon name="arrow-left" class="size-4" /> {{ __('All groups') }}
        </a>
    </div>

    <div class="space-y-4 px-3 pt-3 sm:px-0">
        <header class="overflow-hidden rounded-card border border-line/80 bg-surface">
            <div class="h-16 bg-gradient-to-br {{ $style['band'] }} sm:h-20" aria-hidden="true"></div>
            <div class="px-5 pb-5 sm:px-6">
                <div class="-mt-7 flex items-end justify-between gap-3">
                    <span class="inline-flex size-14 items-center justify-center rounded-2xl ring-4 ring-surface {{ $style['tint'] }}">
                        <x-coven::icon :name="$style['icon']" class="size-6" />
                    </span>
                    @if ($canLeave)
                        <div class="flex items-center gap-1">
                        @if ($mutedInFeed)
                            <span class="inline-flex items-center gap-1.5 rounded-full bg-surface-sunken px-2.5 py-1 text-xs text-ink-muted">
                                <x-coven::icon name="bell-off" class="size-3.5" /> {{ __('Muted in your feed') }}
                            </span>
                        @endif
                        @if (\Illuminate\Support\Facades\Route::has('coven.invite'))
                            <a href="{{ route('coven.invite') }}#group-{{ $model->slug }}"
                               class="inline-flex items-center gap-1.5 rounded-full border border-line-strong px-3 py-1.5 text-sm font-medium text-ink transition-colors hover:border-calm hover:bg-calm-soft/60">
                                <x-coven::icon name="user-plus" class="size-4" /> {{ __('Invite') }}
                            </a>
                        @endif
                        <x-coven::safety-menu type="group" :id="$model->getKey()" :name="$model->name" :muted="$mutedInFeed" />
                        <button type="button" wire:click="leave" wire:confirm="{{ __('Leave this group? You can join again any time.') }}"
                                class="rounded-full px-3 py-1.5 text-sm text-ink-muted transition-colors hover:bg-surface-sunken/70 hover:text-ink">
                            {{ __('Leave group') }}
                        </button>
                        </div>
                    @elseif ($isMember)
                        @if (\Illuminate\Support\Facades\Route::has('coven.invite'))
                            <a href="{{ route('coven.invite') }}#group-{{ $model->slug }}"
                               class="inline-flex items-center gap-1.5 rounded-full border border-line-strong px-3 py-1.5 text-sm font-medium text-ink transition-colors hover:border-calm hover:bg-calm-soft/60">
                                <x-coven::icon name="user-plus" class="size-4" /> {{ __('Invite') }}
                            </a>
                        @endif
                    @elseif (! $isMember && ! $hasOtherStatus)
                        <button type="button" wire:click="join" wire:loading.attr="disabled" wire:target="join"
                                class="inline-flex items-center gap-2 rounded-full bg-action px-4 py-2 text-sm font-medium text-on-ink transition-colors hover:bg-action-hover disabled:opacity-60">
                            <x-coven::icon name="loader" class="size-4 animate-spin" wire:loading wire:target="join" />
                            {{ $isPrivate ? __('Request to join') : __('Join group') }}
                        </button>
                    @elseif ($isPending)
                        <span class="inline-flex items-center gap-1.5 rounded-full bg-warm-soft px-3 py-1.5 text-sm font-medium text-warm-text">
                            <x-coven::icon name="clock" class="size-4" /> {{ __('Request sent') }}
                        </span>
                    @endif
                </div>
                <h1 class="mt-3 font-display text-[1.6rem] leading-tight font-medium tracking-[-0.01em] text-ink">{{ $model->name }}</h1>
                @if ($isPrivate)
                    <p class="mt-2 inline-flex items-center gap-1.5 rounded-full bg-surface-sunken px-2.5 py-1 text-xs font-medium text-ink-muted">
                        <x-coven::icon name="lock" class="size-3.5" /> {{ __('Private group') }}
                    </p>
                @endif
                <p class="mt-1.5 text-[0.95rem] leading-relaxed text-ink-muted">{{ $model->description }}</p>
            </div>
        </header>

        @if ($canModerate)
            <nav aria-label="{{ __('Group moderation') }}" class="flex flex-wrap items-center gap-1.5 rounded-card border border-line/80 bg-surface px-3 py-2.5">
                <span class="inline-flex items-center gap-1.5 px-2 text-xs font-medium tracking-[0.08em] text-ink-muted uppercase">
                    <x-coven::icon name="shield" class="size-3.5" /> {{ __('Moderating') }}
                </span>
                @foreach (['discussions' => __('Discussions'), 'requests' => __('Requests'), 'members' => __('Members'), 'reports' => __('Reports')] as $key => $label)
                    <button type="button" wire:click="$set('tab', '{{ $key }}')" aria-pressed="{{ $tab === $key ? 'true' : 'false' }}"
                            @class([
                                'inline-flex items-center gap-1.5 rounded-full px-3.5 py-1.5 text-sm font-medium transition-colors duration-200',
                                'bg-ink text-on-ink' => $tab === $key,
                                'text-ink-muted hover:bg-surface-sunken/70 hover:text-ink' => $tab !== $key,
                            ])>
                        {{ $label }}
                        @if ($key === 'requests' && count($pending) > 0)
                            <span class="rounded-full bg-warm px-1.5 text-xs text-on-ink tabular-nums">{{ count($pending) }}</span>
                        @elseif ($key === 'reports' && $openReports > 0)
                            <span class="rounded-full bg-warm px-1.5 text-xs text-on-ink tabular-nums">{{ $openReports }}</span>
                        @endif
                    </button>
                @endforeach
            </nav>

            @if ($tab === 'requests')
                @include('coven::livewire.group-moderation.requests')
            @elseif ($tab === 'members')
                @include('coven::livewire.group-moderation.members')
            @elseif ($tab === 'reports')
                @include('coven::livewire.group-moderation.reports')
            @endif
        @endif

        @if ($isMember && $tab === 'discussions')
            {{-- Pinned welcome thread. --}}
            <details class="group/welcome rounded-card border border-line/80 bg-surface" @if ($replies->isEmpty()) open @endif>
                <summary class="flex cursor-pointer list-none items-center gap-3 px-4 py-3.5 sm:px-5 [&::-webkit-details-marker]:hidden">
                    <span class="inline-flex size-8 items-center justify-center rounded-full bg-warm-soft text-ink-muted"><x-coven::icon name="pin" class="size-4" /></span>
                    <span class="min-w-0 flex-1">
                        <span class="block text-xs font-medium tracking-[0.08em] text-ink-muted uppercase">{{ __('Welcome thread') }}</span>
                        <span class="block truncate text-[0.95rem] text-ink">{{ $welcome }}</span>
                    </span>
                    <span class="shrink-0 text-xs text-ink-faint">{{ trans_choice('{0} Say hello|{1} 1 reply|[2,*] :count replies', $replies->count()) }}</span>
                    <x-coven::icon name="chevron-down" class="size-4 shrink-0 text-ink-faint transition-transform group-open/welcome:rotate-180" />
                </summary>
                <div class="space-y-3 border-t border-line/70 px-4 pt-4 pb-4 sm:px-5">
                    @if ($replies->isNotEmpty())
                        <ol class="space-y-3">
                            @foreach ($replies as $item)
                                <li wire:key="welcome-reply-{{ $item->id }}" class="rounded-2xl bg-canvas/70 px-3.5 py-3">
                                    <div class="flex items-start justify-between gap-2">
                                        <x-coven::author :profile="$item->profile" :viewable="isset($viewableAuthors[$item->profile_id])" :time="$item->created_at" :is-you="$item->profile_id === $viewerId" />
                                        <div class="flex shrink-0 items-center">
                                            @if ($canModerate)
                                                <button type="button" wire:click="removeReply('{{ $item->id }}')" wire:confirm="{{ __('Remove this reply for everyone? This cannot be undone.') }}"
                                                        class="inline-flex size-9 items-center justify-center rounded-full text-ink-faint transition-colors hover:bg-warm-soft hover:text-warm-text">
                                                    <x-coven::icon name="trash" class="size-4" /><span class="sr-only">{{ __('Remove reply') }}</span>
                                                </button>
                                            @endif
                                            @if ($item->profile_id !== $viewerId)
                                                <x-coven::safety-menu type="reply" :id="$item->id" :handle="$item->profile->handle"
                                                    :name="$item->profile->getRelation('user')?->getAttribute('name') ?: $item->profile->handle" class="-my-1.5 -mr-1.5" />
                                            @endif
                                        </div>
                                    </div>
                                    <p class="mt-2 text-[0.98rem] leading-relaxed break-words whitespace-pre-line text-ink">{{ $item->body }}</p>
                                </li>
                            @endforeach
                        </ol>
                    @endif
                    <x-coven::reply-form :label="__('Reply to the welcome thread')" :placeholder="__('Say hello…')" />
                </div>
            </details>

            @if ($viewerMuted)
                <p class="rounded-card border border-warm/40 bg-warm-soft/50 px-5 py-4 text-[0.95rem] text-warm-text" role="status">{{ __('A moderator has paused your posting in this group. You can still read along.') }}</p>
            @endif

            {{-- Start a discussion, folded until wanted. --}}
            @unless ($viewerMuted)
            <section x-data="{ open: @js($errors->has('draftTitle') || $errors->has('draftBody')) }" aria-labelledby="start-discussion"
                     class="rounded-card border border-line/80 bg-surface transition-shadow" x-bind:class="open && 'shadow-soft'">
                <button type="button" x-show="! open" x-on:click="open = true; $nextTick(() => $refs.title.focus())"
                        class="flex w-full items-center gap-3 px-4 py-3.5 text-left sm:px-5">
                    <span class="inline-flex size-8 items-center justify-center rounded-full bg-calm-soft text-calm-text"><x-coven::icon name="pen" class="size-4" /></span>
                    <span id="start-discussion" class="text-[0.95rem] text-ink-muted">{{ __('Start a discussion…') }}</span>
                </button>
                <form x-show="open" x-cloak wire:submit="startDiscussion" class="space-y-3 p-4 sm:p-5">
                    <h2 class="font-display text-lg font-medium text-ink">{{ __('Start a discussion') }}</h2>
                    <div>
                        <label for="draft-title" class="sr-only">{{ __('Title') }}</label>
                        <input id="draft-title" x-ref="title" wire:model="draftTitle" maxlength="120" placeholder="{{ __('A short title') }}"
                               @error('draftTitle') aria-invalid="true" aria-describedby="draft-title-error" @enderror
                               class="w-full rounded-xl border border-line bg-canvas/50 px-3.5 py-2.5 text-[1rem] font-medium text-ink placeholder:font-normal placeholder:text-ink-faint focus:border-calm focus:ring-2 focus:ring-calm/25 focus:outline-none">
                        @error('draftTitle') <p id="draft-title-error" role="alert" class="mt-1 px-1 text-sm text-warm-text">{{ $message }}</p> @enderror
                    </div>
                    <div>
                        <label for="draft-body" class="sr-only">{{ __('What would you like to talk about?') }}</label>
                        <textarea id="draft-body" wire:model="draftBody" rows="5" maxlength="5000" placeholder="{{ __('What would you like to talk about?') }}"
                                  @error('draftBody') aria-invalid="true" aria-describedby="draft-body-error" @enderror
                                  class="w-full resize-y rounded-xl border border-line bg-canvas/50 px-3.5 py-2.5 text-[1rem] leading-relaxed text-ink placeholder:text-ink-faint focus:border-calm focus:ring-2 focus:ring-calm/25 focus:outline-none"></textarea>
                        @error('draftBody') <p id="draft-body-error" role="alert" class="mt-1 px-1 text-sm text-warm-text">{{ $message }}</p> @enderror
                    </div>
                    <x-coven::wish-picker model="draftWish" id="draft-wish" class="px-1" />
                    <div class="flex items-center justify-end gap-2">
                        <button type="button" x-on:click="open = false" class="rounded-full px-4 py-2 text-sm text-ink-muted transition-colors hover:bg-surface-sunken/70 hover:text-ink">{{ __('Cancel') }}</button>
                        <button type="submit" wire:loading.attr="disabled" wire:target="startDiscussion"
                                class="inline-flex items-center gap-2 rounded-full bg-action px-5 py-2 text-sm font-medium text-on-ink transition-colors hover:bg-action-hover disabled:opacity-60">
                            <x-coven::icon name="loader" class="size-4 animate-spin" wire:loading wire:target="startDiscussion" />
                            {{ __('Post discussion') }}
                        </button>
                    </div>
                </form>
            </section>
            @endunless

            <section aria-labelledby="discussions-heading" class="space-y-2.5">
                <h2 id="discussions-heading" class="px-1 pt-2 text-xs font-medium tracking-[0.08em] text-ink-muted uppercase">{{ __('Discussions') }}</h2>
                @forelse ($discussions as $item)
                    <article wire:key="discussion-{{ $item->getKey() }}"
                             class="animate-settle relative rounded-card border border-line/80 bg-surface px-4 py-4 transition-[box-shadow,border-color] duration-300 hover:border-line-strong hover:shadow-soft sm:px-5">
                        <h3 class="font-display text-[1.1rem] leading-snug font-medium text-ink">
                            <a href="{{ route('coven.groups.discussion', ['group' => $model->slug, 'discussion' => $item->getKey()]) }}" wire:navigate
                               class="after:absolute after:inset-0 after:rounded-card focus-visible:outline-none focus-visible:after:ring-2 focus-visible:after:ring-calm/40">{{ $item->title }}</a>
                        </h3>
                        @if (isset($wishes[(string) $item->getKey()]))
                            <p class="mt-1.5"><x-coven::wish-chip :wish="$wishes[(string) $item->getKey()]" /></p>
                        @endif
                        <p class="mt-1 line-clamp-2 text-[0.95rem] leading-relaxed text-ink-muted">{{ $item->body }}</p>
                        <div class="relative z-10 mt-3 flex items-center justify-between gap-3">
                            <x-coven::author :profile="$item->profile" :viewable="isset($viewableAuthors[$item->profile_id])" :time="$item->created_at" :is-you="$item->profile_id === $viewerId" />
                            <span class="inline-flex shrink-0 items-center gap-2 text-xs text-ink-muted">
                                @if ($canModerate)
                                    <button type="button" wire:click="removeDiscussion('{{ $item->getKey() }}')" wire:confirm="{{ __('Remove this discussion and all its replies for everyone? This cannot be undone.') }}"
                                            class="inline-flex items-center gap-1 rounded-full px-2 py-1 transition-colors hover:bg-warm-soft hover:text-warm-text">
                                        <x-coven::icon name="trash" class="size-3.5" /> {{ __('Remove') }}
                                    </button>
                                @endif
                                <x-coven::icon name="message" class="size-3.5" />
                                {{ trans_choice('{0} No replies yet|{1} 1 reply|[2,*] :count replies', $item->replies_count) }}
                            </span>
                        </div>
                    </article>
                @empty
                    <div class="flex flex-col items-center rounded-card border border-dashed border-line-strong/70 px-6 py-10 text-center">
                        <span class="inline-flex size-12 items-center justify-center rounded-full bg-calm-soft text-calm-text"><x-coven::icon name="message" class="size-6" /></span>
                        <h3 class="mt-4 font-display text-lg font-medium text-ink">{{ __('No discussions yet') }}</h3>
                        <p class="mt-1.5 max-w-sm text-[0.95rem] leading-relaxed text-ink-muted">{{ __('Start one above, or say hello in the welcome thread first.') }}</p>
                    </div>
                @endforelse

                @if ($discussions->hasMorePages())
                    <div class="flex justify-center py-4">
                        <button type="button" wire:click="loadMore" wire:loading.attr="disabled" wire:target="loadMore"
                                class="inline-flex items-center gap-2 rounded-full px-4 py-2 text-sm text-ink-muted transition-colors hover:bg-surface-sunken/70 hover:text-ink">
                            <x-coven::icon name="loader" class="size-4 animate-spin" wire:loading wire:target="loadMore" />
                            {{ __('Show more discussions') }}
                        </button>
                    </div>
                @endif
            </section>
        @elseif ($isMember)
            {{-- A moderator is looking at another tab. --}}
        @elseif ($isPending)
            <div class="flex flex-col items-center rounded-card border border-dashed border-warm/50 px-6 py-10 text-center" role="status">
                <span class="inline-flex size-12 items-center justify-center rounded-full bg-warm-soft text-warm-text"><x-coven::icon name="clock" class="size-5" /></span>
                <h2 class="mt-4 font-display text-lg font-medium text-ink">{{ __('Your request is waiting') }}</h2>
                <p class="mt-1.5 max-w-sm text-[0.95rem] leading-relaxed text-ink-muted">{{ __('A moderator will look at it soon. Once you are in, you can read and join the conversation.') }}</p>
            </div>
        @elseif ($hasOtherStatus)
            <p class="rounded-card border border-line/80 bg-surface px-5 py-4 text-[0.95rem] text-ink-muted">{{ __('Discussions are open to active group members.') }}</p>
        @elseif ($isPrivate)
            <div class="flex flex-col items-center rounded-card border border-dashed border-line-strong/70 px-6 py-10 text-center">
                <span class="inline-flex size-12 items-center justify-center rounded-full bg-calm-soft text-calm-text"><x-coven::icon name="lock" class="size-5" /></span>
                <h2 class="mt-4 font-display text-lg font-medium text-ink">{{ __('A private group') }}</h2>
                <p class="mt-1.5 max-w-sm text-[0.95rem] leading-relaxed text-ink-muted">{{ __('Request to join and a moderator will let you in. Conversations stay with members.') }}</p>
            </div>
        @else
            <div class="flex flex-col items-center rounded-card border border-dashed border-line-strong/70 px-6 py-10 text-center">
                <span class="inline-flex size-12 items-center justify-center rounded-full bg-calm-soft text-calm-text"><x-coven::icon name="lock" class="size-5" /></span>
                <h2 class="mt-4 font-display text-lg font-medium text-ink">{{ __('Join to read and share') }}</h2>
                <p class="mt-1.5 max-w-sm text-[0.95rem] leading-relaxed text-ink-muted">{{ __('Conversations here stay with members. The welcome thread asks:') }}</p>
                <p class="mt-3 max-w-sm font-display text-[1.05rem] leading-snug text-ink italic">“{{ $welcome }}”</p>
            </div>
        @endif
    </div>
</div>

<x-slot:aside>
    <section class="rounded-card border border-line bg-surface p-5 shadow-soft">
        <h2 class="font-display text-lg font-medium text-ink">{{ __('Talking here') }}</h2>
        <ul class="mt-4 space-y-2.5 text-sm leading-relaxed text-ink">
            <li class="flex gap-2.5"><span class="mt-1.5 size-1.5 shrink-0 rounded-full bg-calm"></span>{{ __('Only members can see what is said in this group.') }}</li>
            <li class="flex gap-2.5"><span class="mt-1.5 size-1.5 shrink-0 rounded-full bg-warm"></span>{{ __('You can edit or delete your own discussions.') }}</li>
            <li class="flex gap-2.5"><span class="mt-1.5 size-1.5 shrink-0 rounded-full bg-bu-gold"></span>{{ __('Blocked people never appear to you, and you never appear to them.') }}</li>
        </ul>
    </section>
</x-slot:aside>
