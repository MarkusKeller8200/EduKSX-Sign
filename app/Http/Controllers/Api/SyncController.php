<?php

namespace App\Http\Controllers\Api;

use App\Enums\ConflictRule;
use App\Enums\SyncDirection;
use App\Http\Present;
use App\Models\SyncEvent;
use App\Models\SyncSetting;
use App\Models\User;
use App\Support\Drivers;
use App\Support\LocalTime;
use App\Support\Refused;
use App\Sync\SyncService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;

final class SyncController extends ApiController
{
    public function __construct(private readonly SyncService $sync) {}

    public function show(Request $request): JsonResponse
    {
        return $this->json(['data' => self::state($this->user($request))]);
    }

    /** @return array<string, mixed> */
    public static function state(User $user): array
    {
        $events = SyncEvent::query()->where('user_id', $user->id)->orderByDesc('id')->limit(50)->get();

        return Present::sync(SyncSetting::query()->where('user_id', $user->id)->first()) + [
            'is_available' => Drivers::sync() !== 'off',
            'events' => $events->map(fn (SyncEvent $e): array => ['occurred_at' => LocalTime::iso($e->occurred_at), 'text' => $e->text])->all(),
        ];
    }

    public function update(Request $request): JsonResponse
    {
        $data = $request->validate([
            'is_active' => ['required', 'boolean'], 'target_path' => ['required', 'string', 'max:400', 'regex:#^[^"*:<>?\\\\|]+$#u', 'not_regex:#(^|/)\.{1,2}(/|$)#'],
            'direction' => ['required', Rule::in(SyncDirection::values())], 'interval_minutes' => ['required', 'integer', 'between:5,1440'], 'conflict_rule' => ['required', Rule::in(ConflictRule::values())],
        ]);
        $user = $this->user($request);
        if ($data['is_active'] && Drivers::sync() === 'off') {
            throw new Refused('sync_off', 'Der Abgleich mit OneDrive ist noch nicht eingerichtet.', 503);
        }
        $data['target_path'] = trim($data['target_path'], "/ \t");
        SyncSetting::query()->firstOrNew(['user_id' => $user->id], ['organization_id' => $user->organization_id])->fill($data)->save();

        return $this->json(['data' => self::state($user)]);
    }

    public function run(Request $request): JsonResponse
    {
        $user = $this->user($request);

        return $this->json(['data' => $this->sync->run($user, $this->active($user))]);
    }

    public function resolve(Request $request, string $id): JsonResponse
    {
        $data = $request->validate(['keep' => ['required', Rule::in(['local', 'cloud', 'both'])]]);
        $user = $this->user($request);

        return $this->json(['data' => Present::document($this->sync->resolve($user, $this->active($user), $this->document($request, $id), $data['keep']))]);
    }

    private function active(User $user): SyncSetting
    {
        return SyncSetting::query()->where('user_id', $user->id)->where('is_active', true)->first() ?? throw new Refused('sync_inactive', 'Der Abgleich ist nicht eingeschaltet.', 422);
    }
}
