<?php

declare(strict_types=1);

namespace Coven\Social\Filament\Groups\Pages;

use Coven\Social\Filament\Groups\GroupResource;
use Filament\Resources\Pages\CreateRecord;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Liberu\SocialNetwork\Communities\Models\Community;
use Liberu\SocialNetwork\Communities\Models\Membership;
use Liberu\SocialNetwork\Profiles\Actions\GetProfile;

class CreateGroup extends CreateRecord
{
    protected static string $resource = GroupResource::class;

    /** @param  array<string, mixed>  $data */
    protected function handleRecordCreation(array $data): Model
    {
        return DB::transaction(function () use ($data): Community {
            $owner = app(GetProfile::class)->forUser((int) auth()->id());
            $group = new Community();
            $group->forceFill([
                ...$data,
                'id' => (string) Str::uuid(),
                'slug' => $this->uniqueSlug((string) $data['name']),
                'owner_profile_id' => $owner->getKey(),
                'managed' => true,
            ])->save();

            Membership::query()->create(['community_id' => $group->getKey(), 'profile_id' => $owner->getKey(), 'role' => 'owner', 'status' => 'active']);

            return $group;
        });
    }

    private function uniqueSlug(string $name): string
    {
        $base = Str::slug($name) ?: 'group';
        $slug = $base;

        for ($i = 2; Community::withTrashed()->where('slug', $slug)->exists(); $i++) {
            $slug = $base.'-'.$i;
        }

        return $slug;
    }
}
