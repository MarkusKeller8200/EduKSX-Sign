<?php

namespace App\Http\Controllers\Api;

use App\Enums\Jurisdiction;
use App\Enums\SignatureLevel;
use App\Models\SigningPreference;
use App\Models\User;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;

final class PreferenceController extends ApiController
{
    public function show(Request $request): JsonResponse
    {
        return $this->json(['data' => self::values($this->user($request))]);
    }

    public function update(Request $request): JsonResponse
    {
        $data = $request->validate(['signature_level' => ['required', Rule::in(SignatureLevel::values())], 'jurisdiction' => ['required', Rule::in(Jurisdiction::values())]]);
        $user = $this->user($request);
        SigningPreference::query()->firstOrNew(['user_id' => $user->id], ['organization_id' => $user->organization_id])->fill($data)->save();

        return $this->json(['data' => self::values($user)]);
    }

    /** @return array{signature_level: string, jurisdiction: string} */
    public static function values(User $user): array
    {
        $preference = SigningPreference::query()->where('user_id', $user->id)->first();

        return ['signature_level' => $preference->signature_level->value ?? 'advanced', 'jurisdiction' => $preference->jurisdiction->value ?? 'zertes'];
    }
}
