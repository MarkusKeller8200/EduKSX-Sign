<?php

namespace App\Http\Controllers\Api;

use App\Documents\FolderService;
use App\Http\Present;
use App\Models\Folder;
use EduKSX\Core\Http\CursorPagination;
use EduKSX\Core\Http\ETag;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

final class FolderController extends ApiController
{
    public function __construct(private readonly FolderService $folders) {}

    public function index(Request $request): JsonResponse
    {
        $query = Folder::query()->where('user_id', $this->user($request)->id);
        if ($request->has('parent_id')) {
            $query->where('parent_id', $request->validate(['parent_id' => ['nullable', 'uuid']])['parent_id'] ?? null);
        }

        return $this->json(CursorPagination::paginate($query, $request, ['name', 'created_at'], 'name', Present::folder(...)));
    }

    public function store(Request $request): JsonResponse
    {
        $data = $request->validate(['name' => ['required', 'string', 'max:150'], 'parent_id' => ['nullable', 'uuid']]);
        $folder = $this->folders->create($this->user($request), $data['parent_id'] ?? null, $data['name']);

        return $this->withETag(Present::folder($folder), $folder, 201)->withHeaders(['Location' => '/api/v1/me/folders/'.$folder->id]);
    }

    public function show(Request $request, string $id): JsonResponse
    {
        $folder = $this->folder($request, $id);

        // Zahl der Unterordner und Dokumente für die Rückfrage vor dem Löschen
        return $this->withETag(Present::folder($folder) + ['contents' => $this->folders->contents($folder)], $folder);
    }

    public function update(Request $request, string $id): JsonResponse
    {
        $folder = $this->folder($request, $id);
        ETag::requireMatch($request, $folder);
        $data = $request->validate(['name' => ['sometimes', 'required', 'string', 'max:150'], 'parent_id' => ['sometimes', 'nullable', 'uuid']]);
        $folder = $this->folders->update($folder, $data['name'] ?? null, $data['parent_id'] ?? null, array_key_exists('parent_id', $data));

        return $this->withETag(Present::folder($folder), $folder);
    }

    public function destroy(Request $request, string $id): JsonResponse
    {
        $folder = $this->folder($request, $id);
        ETag::requireMatch($request, $folder);
        $this->folders->delete($folder);

        return $this->none();
    }
}
