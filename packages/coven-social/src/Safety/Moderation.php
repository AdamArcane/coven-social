<?php

declare(strict_types=1);

namespace Coven\Social\Safety;

use App\Models\GroupDiscussion;
use App\Models\StarterGroupReply;
use Illuminate\Contracts\Auth\Authenticatable;
use Illuminate\Support\Facades\DB;
use Liberu\SocialNetwork\Messaging\Models\Message;
use Liberu\SocialNetwork\Profiles\Models\Profile;
use Liberu\SocialNetwork\Publishing\Models\Publication;

/**
 * What a moderator can do with a report. Every decision is written to coven_report_actions,
 * and acting on one report settles every open report about the same thing.
 */
final class Moderation
{
    public const ACTIONS = ['dismiss', 'remove', 'suspend'];

    public function decide(Authenticatable $moderator, Report $report, string $action, ?string $note = null): void
    {
        abort_unless(Moderators::allows($moderator), 403);

        $this->settle($moderator, $report, $action, $note);
    }

    /**
     * A group moderator settling a report about something said in their own group. The caller has
     * already checked the report belongs to that group; suspending is never available here.
     */
    public function decideInGroup(Authenticatable $moderator, Report $report, string $action, ?string $note = null): void
    {
        abort_unless(in_array($report->target_type, ['discussion', 'reply'], true) && $action !== 'suspend', 422);

        $this->settle($moderator, $report, $action, $note);
    }

    private function settle(Authenticatable $moderator, Report $report, string $action, ?string $note): void
    {
        abort_unless(in_array($action, self::ACTIONS, true), 422);
        abort_if($action === 'remove' && ! $this->canRemove($report), 422);
        abort_if($action === 'suspend' && $report->target_author_profile_id === null, 422);

        DB::transaction(function () use ($moderator, $report, $action, $note): void {
            match ($action) {
                'remove' => $this->remove($report),
                'suspend' => Profile::query()->whereKey($report->target_author_profile_id)->update(['lifecycle_state' => 'suspended']),
                'dismiss' => null,
            };

            $related = Report::query()
                ->where('target_type', $report->target_type)
                ->where('target_id', $report->target_id)
                ->where('state', 'open')
                ->lockForUpdate()
                ->get();

            foreach ($related->push($report)->unique('id') as $settled) {
                $settled->update(['state' => $action === 'dismiss' ? 'dismissed' : 'resolved']);
                ReportAction::query()->create([
                    'report_id' => $settled->getKey(),
                    'actor_user_id' => $moderator->getAuthIdentifier(),
                    'action' => $action,
                    'note' => $note !== null && trim($note) !== '' ? trim($note) : null,
                ]);
            }
        });
    }

    public function canRemove(Report $report): bool
    {
        return in_array($report->target_type, ['post', 'discussion', 'reply', 'message'], true);
    }

    /** Whether the reported thing still exists, for the queue to say so. */
    public function targetExists(Report $report): bool
    {
        return match ($report->target_type) {
            'post' => Publication::query()->whereKey($report->target_id)->exists(),
            'discussion' => GroupDiscussion::query()->whereKey($report->target_id)->exists(),
            'reply' => StarterGroupReply::query()->whereKey($report->target_id)->exists(),
            'message' => Message::query()->whereKey($report->target_id)->exists(),
            default => Profile::query()->whereKey($report->target_id)->exists(),
        };
    }

    /** The reported message's text, read at the moment a moderator looks rather than copied. */
    public function messageBody(Report $report): ?string
    {
        if ($report->target_type !== 'message') {
            return null;
        }

        return Message::withTrashed()->find($report->target_id)?->displayBody();
    }

    /**
     * Posts and messages are soft-deleted upstream; group discussions and replies have no
     * soft delete, so they go, and the report's snapshot keeps what they said.
     */
    private function remove(Report $report): void
    {
        match ($report->target_type) {
            'post' => Publication::query()->whereKey($report->target_id)->first()?->delete(),
            'discussion' => GroupDiscussion::query()->whereKey($report->target_id)->first()?->delete(),
            'reply' => StarterGroupReply::query()->whereKey($report->target_id)->first()?->delete(),
            'message' => Message::query()->whereKey($report->target_id)->first()?->delete(),
        };
    }
}
