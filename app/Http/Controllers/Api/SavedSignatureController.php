<?php

namespace App\Http\Controllers\Api;

use App\Models\SavedSignature;
use App\Pdf\Handwriting;
use Closure;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Response;

/** Eigene sichtbare Unterschrift im Konto: freiwillig, jederzeit löschbar, nie für andere lesbar (SG8). */
final class SavedSignatureController extends ApiController
{
    public function show(Request $request): JsonResponse
    {
        return $this->json(['data' => ['content' => SavedSignature::query()->where('user_id', $this->user($request)->id)->first()?->content]]);
    }

    public function update(Request $request): JsonResponse
    {
        $data = $request->validate(['content' => ['required', 'string', 'max:'.Handwriting::MAX_LENGTH, function (string $attribute, mixed $value, Closure $fail): void {
            if (! is_string($value) || ! Handwriting::isValid($value)) {
                $fail('Die Unterschrift ist leer oder nicht lesbar. Bitte nochmals zeichnen oder schreiben.');
            }
        }]]);
        $user = $this->user($request);
        SavedSignature::query()->firstOrNew(['user_id' => $user->id], ['organization_id' => $user->organization_id])->fill($data)->save();

        return $this->json(['data' => $data]);
    }

    public function destroy(Request $request): Response
    {
        SavedSignature::query()->where('user_id', $this->user($request)->id)->first()?->delete();

        return response()->noContent();
    }
}
