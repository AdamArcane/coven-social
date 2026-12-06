<?php

declare(strict_types=1);

namespace Coven\Social\Groups;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Support\Carbon;
use Liberu\SocialNetwork\Profiles\Models\Profile;

/**
 * A group membership with its person attached. The upstream Membership model has no relations,
 * so moderation screens read the same table through this one.
 *
 * @property string $community_id
 * @property string $profile_id
 * @property string $role member|moderator|owner
 * @property string $status active|pending
 * @property ?Carbon $muted_at
 * @property-read Profile $profile
 */
final class GroupMember extends Model
{
    protected $table = 'social_community_memberships';

    protected $fillable = ['community_id', 'profile_id', 'role', 'status'];

    /** @return BelongsTo<Profile, $this> */
    public function profile(): BelongsTo
    {
        return $this->belongsTo(Profile::class);
    }

    protected function casts(): array
    {
        return ['muted_at' => 'datetime'];
    }
}
