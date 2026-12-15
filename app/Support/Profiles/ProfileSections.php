<?php

namespace App\Support\Profiles;

use App\Models\User;
use Illuminate\Database\Eloquent\Model;

/** Registry of profile sections, keyed so repeated boots register once. */
final class ProfileSections
{
    /** @var array<string, ProfileSection> */
    private static array $sections = [];

    public static function register(ProfileSection $section): void
    {
        self::$sections[$section->key] = $section;
    }

    /** @return list<ProfileSection> sections of this profile the user may see, in display order */
    public static function for(Model $profile, ?User $user): array
    {
        $out = array_values(array_filter(self::$sections, fn (ProfileSection $s) => $s->appliesTo($profile) && ($user?->can($s->permission) ?? false)));
        usort($out, fn (ProfileSection $a, ProfileSection $b) => [$a->order, $a->label] <=> [$b->order, $b->label]);

        return $out;
    }

    public static function find(string $key): ?ProfileSection
    {
        return self::$sections[$key] ?? null;
    }
}
