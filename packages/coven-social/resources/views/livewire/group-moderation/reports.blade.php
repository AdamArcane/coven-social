<section aria-labelledby="group-reports-heading" class="space-y-3">
    <h2 id="group-reports-heading" class="px-1 text-xs font-medium tracking-[0.08em] text-ink-muted uppercase">{{ __('Reports in this group') }}</h2>
    @forelse ($reports as $report)
        @php
            $snapshot = $report->snapshot ?? [];
            $id = $report->getKey();
            $open = $report->state === 'open';
            $latest = $report->actions->first();
        @endphp
        <article wire:key="group-report-{{ $id }}" @class([
            'animate-settle rounded-card border bg-surface px-4 py-4 sm:px-5',
            'border-warm/50 shadow-soft' => $report->isUrgent() && $open,
            'border-line/80' => ! ($report->isUrgent() && $open),
        ])>
            <header class="flex flex-wrap items-center gap-2">
                @if ($report->isUrgent())
                    <span class="inline-flex items-center gap-1 rounded-full bg-warm-soft px-2.5 py-0.5 text-xs font-medium text-warm-text"><x-coven::icon name="heart" class="size-3.5" /> {{ __('Urgent') }}</span>
                @endif
                <span class="rounded-full bg-surface-sunken px-2.5 py-0.5 text-xs font-medium text-ink-muted">{{ $report->target_type === 'discussion' ? __('Discussion') : __('Reply') }}</span>
                <span class="text-sm font-medium text-ink">{{ $reasons[$report->reason]['label'] ?? $report->reason }}</span>
                <time class="ml-auto text-xs text-ink-faint" datetime="{{ $report->created_at->toIso8601String() }}">{{ $report->created_at->diffForHumans() }}</time>
            </header>
            <div class="mt-3 rounded-2xl border border-line/70 bg-canvas/60 px-4 py-3">
                @if (filled($snapshot['title'] ?? null))<p class="font-display text-[1.05rem] font-medium text-ink">{{ $snapshot['title'] }}</p>@endif
                <p class="mt-0.5 line-clamp-6 text-[0.95rem] leading-relaxed whitespace-pre-line text-ink">{{ $snapshot['body'] ?? '' }}</p>
                @if (filled($snapshot['author'] ?? null))<p class="mt-2 text-xs text-ink-faint">{{ __('By @:handle', ['handle' => $snapshot['author']]) }}</p>@endif
            </div>
            @if (filled($report->details))
                <blockquote class="mt-3 border-l-2 border-sand pl-3 text-[0.95rem] leading-relaxed text-ink-muted">“{{ $report->details }}”</blockquote>
            @endif
            @if ($open)
                <div class="mt-4 space-y-3">
                    <label for="group-note-{{ $id }}" class="sr-only">{{ __('Private note') }}</label>
                    <input id="group-note-{{ $id }}" type="text" wire:model="notes.{{ $id }}" maxlength="500" placeholder="{{ __('Private note for the record (optional)') }}" class="cs-input text-sm">
                    <div class="flex flex-wrap items-center justify-end gap-2">
                        <button type="button" wire:click="decide('{{ $id }}', 'dismiss')" wire:loading.attr="disabled" class="cs-btn cs-btn--ghost">{{ __('Dismiss') }}</button>
                        <button type="button" wire:click="decide('{{ $id }}', 'remove')" wire:confirm="{{ __('Remove this from the group? This cannot be undone.') }}" wire:loading.attr="disabled" class="cs-btn cs-btn--ghost">
                            <x-coven::icon name="trash" class="size-4" /> {{ __('Remove') }}
                        </button>
                    </div>
                </div>
            @else
                <p class="mt-3 text-sm text-ink-muted"><span class="font-medium text-ink">{{ $latest?->action === 'remove' ? __('Removed') : __('Dismissed') }}</span>@if ($latest) · {{ $latest->created_at->diffForHumans() }}@endif</p>
            @endif
        </article>
    @empty
        <div class="flex flex-col items-center rounded-card border border-dashed border-line-strong/70 px-6 py-10 text-center">
            <span class="inline-flex size-12 items-center justify-center rounded-full bg-calm-soft text-calm-text"><x-coven::icon name="sprout" class="size-5" /></span>
            <h3 class="mt-4 font-display text-lg font-medium text-ink">{{ __('All quiet') }}</h3>
            <p class="mt-1.5 max-w-sm text-[0.95rem] leading-relaxed text-ink-muted">{{ __('Nobody has reported anything in this group.') }}</p>
        </div>
    @endforelse
    <p class="px-1 text-xs text-ink-faint">{{ __('Reports about people, and anything urgent about a person, are looked after by the site team.') }}</p>
</section>
