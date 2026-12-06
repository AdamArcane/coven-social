<div>
    <div class="px-4 pt-6 pb-4 sm:px-0 lg:pt-9">
        <h1 class="font-display text-[1.75rem] leading-tight font-medium tracking-[-0.015em] text-ink">{{ __('Groups') }}</h1>
        <p class="mt-1 text-sm text-ink-muted">{{ __('Small rooms for real conversations. Join any that feel right, and leave whenever you like.') }}</p>
    </div>

    <div class="space-y-8 px-3 sm:px-0">
        @if ($joined->isEmpty() && $others->isEmpty())
            <div class="flex flex-col items-center rounded-card border border-dashed border-line-strong/70 px-6 py-14 text-center">
                <span class="inline-flex size-14 items-center justify-center rounded-full bg-calm-soft text-calm-text">
                    <x-coven::icon name="users" class="size-7" />
                </span>
                <h2 class="mt-5 font-display text-xl font-medium text-ink">{{ __('Groups are on their way') }}</h2>
                <p class="mt-2 max-w-sm text-[0.95rem] leading-relaxed text-ink-muted">{{ __('There are no groups open yet. Check back soon.') }}</p>
            </div>
        @endif

        @foreach ([[__('Your groups'), $joined], [$joined->isEmpty() ? __('Find a place to start') : __('More groups'), $others]] as [$heading, $cards])
            @if ($cards->isNotEmpty())
                <section aria-labelledby="groups-{{ $loop->index }}">
                    <h2 id="groups-{{ $loop->index }}" class="mb-3 px-1 text-xs font-medium tracking-[0.08em] text-ink-muted uppercase">{{ $heading }}</h2>
                    <ul class="grid gap-3 sm:grid-cols-2">
                        @foreach ($cards as $card)
                            <li wire:key="group-{{ $card['slug'] }}"
                                class="animate-settle group relative flex flex-col rounded-card border border-line/80 bg-surface p-4 transition-[box-shadow,border-color] duration-300 hover:border-line-strong hover:shadow-soft sm:p-5">
                                <div class="flex items-start gap-3.5">
                                    <span class="inline-flex size-11 shrink-0 items-center justify-center rounded-2xl {{ $card['style']['tint'] }}">
                                        <x-coven::icon :name="$card['style']['icon']" class="size-5" />
                                    </span>
                                    <div class="min-w-0">
                                        <h3 class="font-display text-lg leading-snug font-medium text-ink">
                                            <a href="{{ route('coven.groups.show', ['group' => $card['slug']]) }}" wire:navigate
                                               class="after:absolute after:inset-0 after:rounded-card focus-visible:outline-none focus-visible:after:ring-2 focus-visible:after:ring-calm/40">{{ $card['name'] }}</a>
                                        </h3>
                                        @if ($card['private'])
                                            <p class="mt-0.5 inline-flex items-center gap-1 text-xs text-ink-muted"><x-coven::icon name="lock" class="size-3.5" /> {{ __('Private') }}</p>
                                        @endif
                                        @if ($card['status'] === 'pending')
                                            <p class="mt-0.5 inline-flex items-center gap-1 text-xs font-medium text-warm-text"><x-coven::icon name="clock" class="size-3.5" /> {{ __('Request sent') }}</p>
                                        @endif
                                        @if ($card['status'] === 'active')
                                            <p class="mt-0.5 inline-flex items-center gap-1 text-xs text-calm-text"><x-coven::icon name="sprout" class="size-3.5" /> {{ __('You are a member') }}</p>
                                        @endif
                                    </div>
                                </div>
                                <p class="mt-3 text-[0.95rem] leading-relaxed text-ink-muted">{{ $card['description'] }}</p>
                                @if ($card['status'] === null)
                                    <div class="relative z-10 mt-4 flex">
                                        <button type="button" wire:click="join('{{ $card['slug'] }}')" wire:loading.attr="disabled" wire:target="join('{{ $card['slug'] }}')"
                                                class="inline-flex items-center gap-2 rounded-full border border-line-strong px-4 py-1.5 text-sm font-medium text-ink transition-colors duration-200 hover:border-calm hover:bg-calm-soft/60 disabled:opacity-60">
                                            <x-coven::icon name="loader" class="size-4 animate-spin" wire:loading wire:target="join('{{ $card['slug'] }}')" />
                                            {{ $card['private'] ? __('Request to join') : __('Join') }}
                                        </button>
                                    </div>
                                @endif
                            </li>
                        @endforeach
                    </ul>
                </section>
            @endif
        @endforeach
    </div>
</div>

<x-slot:aside>
    <section class="rounded-card border border-line bg-surface p-5 shadow-soft">
        <h2 class="font-display text-lg font-medium text-ink">{{ __('How groups work') }}</h2>
        <ul class="mt-4 space-y-2.5 text-sm leading-relaxed text-ink">
            <li class="flex gap-2.5"><span class="mt-1.5 size-1.5 shrink-0 rounded-full bg-calm"></span>{{ __('Only members can read and reply in a group.') }}</li>
            <li class="flex gap-2.5"><span class="mt-1.5 size-1.5 shrink-0 rounded-full bg-warm"></span>{{ __('Each group has a welcome thread to say hello in.') }}</li>
            <li class="flex gap-2.5"><span class="mt-1.5 size-1.5 shrink-0 rounded-full bg-bu-gold"></span>{{ __('Leaving is quiet. Nobody is told.') }}</li>
        </ul>
    </section>
</x-slot:aside>
