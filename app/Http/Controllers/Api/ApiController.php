<?php

namespace App\Http\Controllers\Api;

use App\Models\Document;
use App\Models\Folder;
use App\Models\User;
use EduKSX\Core\Http\ETag;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

abstract class ApiController
{
    protected function user(Request $request): User
    {
        $user = $request->user();
        abort_unless($user instanceof User, 401);

        return $user;
    }

    /** Nur eigene Dokumente; fremde gibt es für die API nicht (404, nicht 403). */
    protected function document(Request $request, string $id): Document
    {
        return Document::query()->where('user_id', $this->user($request)->id)->findOrFail($id);
    }

    protected function folder(Request $request, string $id): Folder
    {
        return Folder::query()->where('user_id', $this->user($request)->id)->findOrFail($id);
    }

    /** @param  array<array-key, mixed>  $data */
    protected function json(array $data, int $status = 200): JsonResponse
    {
        return new JsonResponse($data, $status, ETag::privateHeaders());
    }

    /** @param  array<string, mixed>  $data */
    protected function withETag(array $data, Model $model, int $status = 200): JsonResponse
    {
        return ETag::withModel($this->json(['data' => $data], $status), $model);
    }

    protected function none(): JsonResponse
    {
        return new JsonResponse(null, 204, ETag::privateHeaders());
    }
}
