<?php

namespace App\Http\Controllers\Api;

use App\Enums\Jurisdiction;
use App\Enums\SealLevel;
use App\Http\Present;
use App\Seals\SealService;
use App\Verification\PdfVerifier;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;

final class SealController extends ApiController
{
    public function store(Request $request, SealService $seals): JsonResponse
    {
        $data = $request->validate(['document_id' => ['required', 'uuid'], ...self::rules()]);
        $result = $seals->seal($this->document($request, $data['document_id']), $this->user($request), SealLevel::from($data['seal_level'] ?? 'advanced'), Jurisdiction::from($data['jurisdiction'] ?? 'zertes'), (bool) ($data['is_visible'] ?? true));

        return $this->withETag(Present::document($result), $result, 201)->withHeaders(['Location' => '/api/v1/me/documents/'.$result->id]);
    }

    /** @return array<string, list<mixed>> */
    public static function rules(): array
    {
        return ['seal_level' => ['sometimes', Rule::in(SealLevel::values())], 'jurisdiction' => ['sometimes', Rule::in(Jurisdiction::values())], 'is_visible' => ['sometimes', 'boolean']];
    }

    /** Prüfen, ohne die Datei zu speichern. */
    public function verify(Request $request, PdfVerifier $verifier): JsonResponse
    {
        $request->validate(['file' => ['required', 'file', 'max:'.(int) (config('sign.files.max_bytes') / 1024)]]);
        $user = $this->user($request);

        return $this->json(['data' => $verifier->verify((string) $request->file('file')?->getPathname(), $user->organization_id, $user)]);
    }
}
