<section aria-labelledby="members-heading" class="space-y-2.5">
    <h2 id="members-heading" class="px-1 text-xs font-medium tracking-[0.08em] text-ink-muted uppercase">{{ __('Members') }}</h2>
    @foreach ($members as $member)
        @php($isYou = $member->profile_id === $viewerId)
        <article wire:key="member-{{ $member->profile_id }}" class="animate-settle flex flex-wrap items-center justify-between gap-3 rounded-card border border-line/80 bg-surface px-4 py-3.5 sm:px-5">
            <div class="flex min-w-0 items-center gap-2.5">
                <x-coven::author :profile="$member->profile" :viewable="true" :is-you="$isYou" />
                @if ($member->role === 'owner' || $member->role === 'moderator')
                    <span class="rounded-full bg-calm-soft px-2.5 py-0.5 text-xs font-medium text-calm-text">{{ $member->role === 'owner' ? __('Owner') : __('Moderator') }}</span>
                @endif
                @if ($member->muted_at)
                    <span class="rounded-full bg-warm-soft px-2.5 py-0.5 text-xs font-medium text-warm-text">{{ __('Posting paused') }}</span>
                @endif
            </div>
            @if (! $isYou && $member->role !== 'owner' && ($member->role !== 'moderator' || $isSiteAdmin))
                <div class="flex items-center gap-2">
                    <button type="button" wire:click="muteMember('{{ $member->profile_id }}', {{ $member->muted_at ? 'false' : 'true' }})" class="cs-btn cs-btn--ghost">
                        {{ $member->muted_at ? __('Allow posting') : __('Pause posting') }}
                    </button>
                    <button type="button" wire:click="removeMember('{{ $member->profile_id }}')" wire:confirm="{{ __('Remove this person from the group? They can ask to join again.') }}" class="cs-btn cs-btn--danger">
                        <x-coven::icon name="ban" class="size-4" /> {{ __('Remove') }}
                    </button>
                </div>
            @endif
        </article>
    @endforeach
</section>
