<div>
    <div class="px-4 pt-5 sm:px-0 lg:pt-8">
        <a href="{{ route('coven.groups.show', ['group' => $model->slug]) }}" wire:navigate
           class="-ml-2 inline-flex items-center gap-1.5 rounded-full px-2 py-1 text-sm text-ink-muted transition-colors hover:bg-surface-sunken/70 hover:text-ink">
            <x-coven::icon name="arrow-left" class="size-4" /> {{ $model->name }}
        </a>
    </div>

    <div class="space-y-4 px-3 pt-3 sm:px-0">
        <article class="rounded-card border border-line/80 bg-surface px-4 py-5 sm:px-6" aria-labelledby="discussion-title">
            @if ($editing && $ownsPost)
                <form wire:submit="save" class="space-y-3">
                    <h1 id="discussion-title" class="font-display text-lg font-medium text-ink">{{ __('Edit discussion') }}</h1>
                    <div>
                        <label for="edit-title" class="sr-only">{{ __('Title') }}</label>
                        <input id="edit-title" wire:model="draftTitle" maxlength="120"
                               @error('draftTitle') aria-invalid="true" aria-describedby="edit-title-error" @enderror
                               class="w-full rounded-xl border border-line bg-canvas/50 px-3.5 py-2.5 text-[1rem] font-medium text-ink focus:border-calm focus:ring-2 focus:ring-calm/25 focus:outline-none">
                        @error('draftTitle') <p id="edit-title-error" role="alert" class="mt-1 px-1 text-sm text-warm-text">{{ $message }}</p> @enderror
                    </div>
                    <div>
                        <label for="edit-body" class="sr-only">{{ __('Post') }}</label>
                        <textarea id="edit-body" wire:model="draftBody" rows="6" maxlength="5000"
                                  @error('draftBody') aria-invalid="true" aria-describedby="edit-body-error" @enderror
                                  class="w-full resize-y rounded-xl border border-line bg-canvas/50 px-3.5 py-2.5 text-[1rem] leading-relaxed text-ink focus:border-calm focus:ring-2 focus:ring-calm/25 focus:outline-none"></textarea>
                        @error('draftBody') <p id="edit-body-error" role="alert" class="mt-1 px-1 text-sm text-warm-text">{{ $message }}</p> @enderror
                    </div>
                    <x-coven::wish-picker model="draftWish" id="edit-wish" class="px-1" />
                    <div class="flex items-center justify-end gap-2">
                        <button type="button" wire:click="cancelEdit" class="rounded-full px-4 py-2 text-sm text-ink-muted transition-colors hover:bg-surface-sunken/70 hover:text-ink">{{ __('Cancel') }}</button>
                        <button type="submit" class="rounded-full bg-action px-5 py-2 text-sm font-medium text-on-ink transition-colors hover:bg-action-hover">{{ __('Save changes') }}</button>
                    </div>
                </form>
            @else
                <div class="flex items-start justify-between gap-3">
                    <x-coven::author :profile="$post->profile" :viewable="isset($viewableAuthors[$post->profile_id])" :time="$post->created_at" size="md" :is-you="$ownsPost" />
                    @if ($ownsPost)
                        <div class="flex shrink-0 items-center gap-1">
                            <button type="button" wire:click="edit" class="inline-flex items-center gap-1.5 rounded-full px-3 py-1.5 text-sm text-ink-muted transition-colors hover:bg-surface-sunken/70 hover:text-ink">
                                <x-coven::icon name="pen" class="size-4" /><span class="sr-only sm:not-sr-only">{{ __('Edit') }}</span>
                            </button>
                            <button type="button" wire:click="delete" wire:confirm="{{ __('Delete this discussion and all its replies? This cannot be undone.') }}"
                                    class="inline-flex items-center gap-1.5 rounded-full px-3 py-1.5 text-sm text-ink-muted transition-colors hover:bg-warm-soft hover:text-warm-text">
                                <x-coven::icon name="trash" class="size-4" /><span class="sr-only sm:not-sr-only">{{ __('Delete') }}</span>
                            </button>
                        </div>
                    @else
                        @if ($canModerate)
                            <button type="button" wire:click="removeAsModerator" wire:confirm="{{ __('Remove this discussion and all its replies for everyone? This cannot be undone.') }}"
                                    class="inline-flex items-center gap-1.5 rounded-full px-3 py-1.5 text-sm text-ink-muted transition-colors hover:bg-warm-soft hover:text-warm-text">
                                <x-coven::icon name="trash" class="size-4" /><span class="sr-only sm:not-sr-only">{{ __('Remove') }}</span>
                            </button>
                        @endif
                        <x-coven::safety-menu type="discussion" :id="$post->id" :handle="$post->profile->handle"
                            :name="$post->profile->getRelation('user')?->getAttribute('name') ?: $post->profile->handle" class="-mr-2 shrink-0" />
                    @endif
                </div>
                <h1 id="discussion-title" class="mt-4 font-display text-[1.45rem] leading-snug font-medium tracking-[-0.01em] text-ink">{{ $post->title }}</h1>
                <p class="mt-2 text-[1.0625rem] leading-relaxed break-words whitespace-pre-line text-ink">{{ $post->body }}</p>

                @if ($wish || $canWarm)
                    <div class="mt-4 flex flex-wrap items-center justify-between gap-2">
                        <x-coven::wish-chip :wish="$wish" />
                        @if ($canWarm)
                            <x-coven::warm-button :sent="$warmSent" :name="$authorName" action="$wire.thinkingOfYou()" class="ml-auto" />
                        @endif
                    </div>
                @endif

                @if ($warmFrom !== [])
                    <x-coven::warm-note :names="$warmFrom" class="mt-3" />
                @endif
            @endif
        </article>

        <section aria-labelledby="replies-heading" class="space-y-3">
            <h2 id="replies-heading" class="px-1 pt-1 text-xs font-medium tracking-[0.08em] text-ink-muted uppercase">
                {{ trans_choice('{0} Replies|{1} 1 reply|[2,*] :count replies', $replies->count()) }}
            </h2>
            @if ($wish && ! $ownsPost)
                <x-coven::wish-note :wish="$wish" :name="$authorName" />
            @endif
            @if ($replies->isEmpty())
                <p class="px-1 text-[0.95rem] text-ink-muted">{{ __('No replies yet. Yours could be the first.') }}</p>
            @else
                <ol class="space-y-2.5">
                    @foreach ($replies as $item)
                        <li wire:key="reply-{{ $item->id }}" class="animate-settle rounded-card border border-line/70 bg-surface px-4 py-3.5 sm:px-5">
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
                                            :name="$item->profile->getRelation('user')?->getAttribute('name') ?: $item->profile->handle" class="-my-1.5 -mr-2" />
                                    @endif
                                </div>
                            </div>
                            <p class="mt-2 text-[0.98rem] leading-relaxed break-words whitespace-pre-line text-ink sm:pl-[2.6rem]">{{ $item->body }}</p>
                        </li>
                    @endforeach
                </ol>
            @endif
            <x-coven::reply-form :placeholder="$wish?->replyPrompt() ?? __('Add something kind or useful…')" />
        </section>
    </div>
</div>

<x-slot:aside>
    <section class="rounded-card border border-line bg-surface p-5 shadow-soft">
        <h2 class="font-display text-lg font-medium text-ink">{{ $model->name }}</h2>
        <p class="mt-2 text-sm leading-relaxed text-ink-muted">{{ $model->description }}</p>
        <a href="{{ route('coven.groups.show', ['group' => $model->slug]) }}" wire:navigate class="mt-4 inline-flex items-center gap-1.5 text-sm font-medium text-calm-text hover:underline hover:underline-offset-4">
            {{ __('Back to the group') }}
        </a>
    </section>
</x-slot:aside>
