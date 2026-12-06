<section aria-labelledby="requests-heading" class="space-y-2.5">
    <h2 id="requests-heading" class="px-1 text-xs font-medium tracking-[0.08em] text-ink-muted uppercase">{{ __('Asking to join') }}</h2>
    @forelse ($pending as $request)
        <article wire:key="request-{{ $request->profile_id }}" class="animate-settle flex flex-wrap items-center justify-between gap-3 rounded-card border border-line/80 bg-surface px-4 py-3.5 sm:px-5">
            <x-coven::author :profile="$request->profile" :viewable="true" :time="$request->created_at" />
            <div class="flex items-center gap-2">
                <button type="button" wire:click="decline('{{ $request->profile_id }}')" wire:loading.attr="disabled" class="cs-btn cs-btn--ghost">{{ __('Decline') }}</button>
                <button type="button" wire:click="approve('{{ $request->profile_id }}')" wire:loading.attr="disabled" class="cs-btn cs-btn--primary">
                    <x-coven::icon name="check" class="size-4" /> {{ __('Let them in') }}
                </button>
            </div>
        </article>
    @empty
        <div class="flex flex-col items-center rounded-card border border-dashed border-line-strong/70 px-6 py-10 text-center">
            <span class="inline-flex size-12 items-center justify-center rounded-full bg-calm-soft text-calm-text"><x-coven::icon name="user-check" class="size-5" /></span>
            <h3 class="mt-4 font-display text-lg font-medium text-ink">{{ __('No requests waiting') }}</h3>
            <p class="mt-1.5 max-w-sm text-[0.95rem] leading-relaxed text-ink-muted">{{ $isPrivate ? __('New requests to join this private group will appear here.') : __('This group is open, so people join straight away.') }}</p>
        </div>
    @endforelse
</section>
