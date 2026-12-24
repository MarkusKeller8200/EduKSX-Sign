<?php

namespace App\Http\Controllers\Api;

use App\Documents\DocumentService;
use App\Documents\DocxEditor;
use App\Documents\FileName;
use App\Documents\FileVault;
use App\Documents\WorkFiles;
use App\Enums\AnnotationType;
use App\Enums\DocumentStatus;
use App\Enums\DocumentType;
use App\Enums\VersionOrigin;
use App\Http\FileResponse;
use App\Http\Present;
use App\Models\Document;
use App\Models\DocumentVersion;
use App\Pdf\Handwriting;
use App\Support\LocalTime;
use App\Support\Refused;
use EduKSX\Core\Http\CursorPagination;
use EduKSX\Core\Http\ETag;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Http\UploadedFile;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;
use Symfony\Component\HttpFoundation\Response;

final class DocumentController extends ApiController
{
    public function __construct(private readonly DocumentService $documents, private readonly FileVault $vault, private readonly DocxEditor $word) {}

    public function index(Request $request): JsonResponse
    {
        $filter = $request->validate([
            'folder_id' => ['nullable', 'uuid'], 'document_type' => ['nullable', Rule::in(DocumentType::values())], 'status' => ['nullable', Rule::in(DocumentStatus::values())], 'q' => ['nullable', 'string', 'max:100'],
        ]);
        $query = Document::query()->where('user_id', $this->user($request)->id);
        if ($request->has('folder_id')) {
            $query->where('folder_id', $filter['folder_id'] ?? null);
        }
        $query->when($filter['document_type'] ?? null, fn ($q, $v) => $q->where('document_type', $v))->when($filter['status'] ?? null, fn ($q, $v) => $q->where('status', $v))
            ->when($filter['q'] ?? null, fn ($q, string $v) => $q->whereRaw("lower(name) like ? escape '!'", ['%'.str_replace(['!', '%', '_'], ['!!', '!%', '!_'], mb_strtolower($v)).'%']));

        return $this->json(CursorPagination::paginate($query, $request, ['name', 'content_changed_at', 'size_bytes'], 'name', Present::document(...)));
    }

    public function upload(Request $request): JsonResponse
    {
        $data = $request->validate(['file' => ['required', 'file'], 'folder_id' => ['nullable', 'uuid'], 'name' => ['nullable', 'string', 'max:150']]);
        $file = $this->file($request);
        $document = $this->documents->upload($this->user($request), $data['folder_id'] ?? null, $file->getPathname(), $data['name'] ?? $file->getClientOriginalName());

        return $this->withETag(Present::document($document), $document, 201)->withHeaders(['Location' => '/api/v1/me/documents/'.$document->id]);
    }

    public function show(Request $request, string $id): JsonResponse
    {
        $document = $this->document($request, $id);

        return $this->withETag(Present::document($document), $document);
    }

    public function update(Request $request, string $id): JsonResponse
    {
        $document = $this->document($request, $id);
        ETag::requireMatch($request, $document);
        $data = $request->validate(['name' => ['sometimes', 'required', 'string', 'max:150'], 'folder_id' => ['sometimes', 'nullable', 'uuid']]);
        $document = $this->documents->update($document, $data['name'] ?? null, $data['folder_id'] ?? null, array_key_exists('folder_id', $data));

        return $this->withETag(Present::document($document), $document);
    }

    public function destroy(Request $request, string $id): JsonResponse
    {
        $document = $this->document($request, $id);
        ETag::requireMatch($request, $document);
        $this->documents->delete($document);

        return $this->none();
    }

    /** Inhalt einer Version; `format=pdf` liefert Word, Excel und Text als PDF für die Anzeige, `format=filled` das PDF mit den Einträgen. */
    public function content(Request $request, string $id): Response
    {
        $data = $request->validate(['version_number' => ['nullable', 'integer', 'min:1'], 'format' => ['nullable', Rule::in(['original', 'pdf', 'filled'])], 'download' => ['nullable', 'boolean']]);
        $document = $this->document($request, $id);
        if (($data['format'] ?? '') === 'filled') {
            if (isset($data['version_number'])) {
                throw new Refused('current_version_only', 'Einträge gibt es nur zur aktuellen Version.', 422);
            }

            return FileResponse::bytes($this->documents->filled($document), $document->name, 'application/pdf');
        }
        $version = isset($data['version_number']) ? $document->versions()->where('version_number', $data['version_number'])->firstOrFail() : $document->currentVersion();

        return self::deliver($this->documents, $this->vault, $document, $version, ($data['format'] ?? '') === 'pdf', ! $request->boolean('download'));
    }

    public static function deliver(DocumentService $documents, FileVault $vault, Document $document, DocumentVersion $version, bool $asPdf, bool $inline): Response
    {
        if ($asPdf) {
            return FileResponse::vault($vault, $documents->previewKey($version, $document->document_type, $document->name), FileName::result($document->name, ''), 'application/pdf', $inline);
        }

        return FileResponse::vault($vault, $version->storage_key, $document->name, $version->mime_type, $inline);
    }

    public function replaceContent(Request $request, string $id): JsonResponse
    {
        $document = $this->document($request, $id);
        ETag::requireMatch($request, $document);
        $request->validate(['file' => ['required', 'file']]);
        $document = $this->documents->saveContent($document, $this->file($request)->getPathname(), VersionOrigin::Edit, $document->current_version);

        return $this->withETag(Present::document($document), $document);
    }

    public function versions(Request $request, string $id): JsonResponse
    {
        $versions = $this->document($request, $id)->versions()->orderByDesc('version_number')->get();

        return $this->json(['data' => $versions->map(fn (DocumentVersion $v): array => [
            'version_number' => $v->version_number, 'sha256' => $v->sha256, 'size_bytes' => $v->size_bytes, 'mime_type' => $v->mime_type, 'page_count' => $v->page_count,
            'pdfa_level' => $v->pdfa_level, 'origin' => $v->origin->value, 'origin_label' => $v->origin->label(), 'created_at' => LocalTime::iso($v->created_at),
        ])->all()]);
    }

    /** Frühere Fassung als neue Version zurückholen. */
    public function restore(Request $request, string $id, int $version): JsonResponse
    {
        $document = $this->document($request, $id);
        ETag::requireMatch($request, $document);
        $source = $document->versions()->where('version_number', $version)->firstOrFail();
        $document = WorkFiles::run(function (WorkFiles $work) use ($document, $source): Document {
            $path = $work->path('fassung');
            $this->vault->copyTo($source->storage_key, $path);

            return $this->documents->saveContent($document, $path, VersionOrigin::Restore, $document->current_version);
        });

        return $this->withETag(Present::document($document), $document);
    }

    public function copy(Request $request, string $id): JsonResponse
    {
        $copy = $this->documents->copy($this->document($request, $id));

        return $this->withETag(Present::document($copy), $copy, 201)->withHeaders(['Location' => '/api/v1/me/documents/'.$copy->id]);
    }

    public function annotations(Request $request, string $id): JsonResponse
    {
        $document = $this->document($request, $id);

        return ETag::withModel($this->json(['data' => $document->annotations->map(Present::annotation(...))->values()->all()]), $document);
    }

    public function replaceAnnotations(Request $request, string $id): JsonResponse
    {
        $document = $this->document($request, $id);
        ETag::requireMatch($request, $document);
        $data = $request->validate([
            'annotations' => ['present', 'array', 'max:500'],
            'annotations.*.annotation_type' => ['required', Rule::in(AnnotationType::values())],
            'annotations.*.page_index' => ['required', 'integer', 'min:0'],
            'annotations.*.x_percent' => ['required', 'numeric', 'between:0,100'], 'annotations.*.y_percent' => ['required', 'numeric', 'between:0,100'],
            'annotations.*.width_percent' => ['required', 'numeric', 'gt:0', 'max:100'], 'annotations.*.height_percent' => ['required', 'numeric', 'gt:0', 'max:100'],
            'annotations.*.content' => ['nullable', 'string', 'max:'.Handwriting::MAX_LENGTH],
        ]);
        foreach ($data['annotations'] as $index => $annotation) {
            $this->assertContent("annotations.{$index}.content", $annotation['annotation_type'], (string) ($annotation['content'] ?? ''));
        }
        $document = $this->documents->replaceAnnotations($document, array_values($data['annotations']));

        return ETag::withModel($this->json(['data' => $document->annotations->map(Present::annotation(...))->values()->all()]), $document);
    }

    private function assertContent(string $field, string $type, string $content): void
    {
        $message = match (true) {
            $type === AnnotationType::Signature->value => Handwriting::isValid($content) ? null : 'Die Unterschrift ist leer oder nicht lesbar. Bitte nochmals zeichnen oder schreiben.',
            $type === AnnotationType::Checkbox->value => in_array($content, ['', 'x'], true) ? null : 'Ein Kästchen ist leer oder angekreuzt.',
            default => mb_strlen($content) <= 2000 ? null : 'Ein Text darf höchstens 2000 Zeichen lang sein.',
        };
        if ($message !== null) {
            throw ValidationException::withMessages([$field => $message]);
        }
    }

    public function wordContent(Request $request, string $id): JsonResponse
    {
        $document = $this->wordDocument($request, $id);

        return WorkFiles::run(function (WorkFiles $work) use ($document): JsonResponse {
            $path = $work->path('text.docx');
            $this->vault->copyTo($document->currentVersion()->storage_key, $path);

            return $this->withETag(['paragraphs' => $this->word->read($path), 'styles' => $this->word->availableStyles($path)], $document);
        });
    }

    public function saveWordContent(Request $request, string $id): JsonResponse
    {
        $document = $this->wordDocument($request, $id);
        ETag::requireMatch($request, $document);
        if ($document->isLocked()) {
            throw Refused::locked();
        }
        $data = $request->validate([
            'paragraphs' => ['required', 'array', 'min:1', 'max:5000'],
            'paragraphs.*.index' => ['present', 'nullable', 'integer', 'min:0'],
            'paragraphs.*.style' => ['required', Rule::in(DocxEditor::STYLES)],
            'paragraphs.*.runs' => ['present', 'array', 'max:500'],
            'paragraphs.*.runs.*.text' => ['present', 'nullable', 'string', 'max:20000'],
            'paragraphs.*.runs.*.bold' => ['required', 'boolean'], 'paragraphs.*.runs.*.italic' => ['required', 'boolean'], 'paragraphs.*.runs.*.underline' => ['required', 'boolean'],
        ]);
        $document = WorkFiles::run(function (WorkFiles $work) use ($document, $data): Document {
            $path = $work->path('text.docx');
            $this->vault->copyTo($document->currentVersion()->storage_key, $path);
            $this->word->write($path, array_map(fn (array $p): array => [
                'index' => $p['index'], 'style' => $p['style'], 'editable' => true,
                'runs' => array_map(fn (array $r): array => ['text' => (string) $r['text'], 'bold' => (bool) $r['bold'], 'italic' => (bool) $r['italic'], 'underline' => (bool) $r['underline']], array_values($p['runs'])),
            ], array_values($data['paragraphs'])));

            return $this->documents->saveContent($document, $path, VersionOrigin::Edit, $document->current_version);
        });

        return $this->withETag(Present::document($document), $document);
    }

    public function convert(Request $request, string $id): JsonResponse
    {
        $result = $this->documents->convertToPdfA($this->document($request, $id));

        return $this->withETag(Present::document($result), $result, 201)->withHeaders(['Location' => '/api/v1/me/documents/'.$result->id]);
    }

    private function wordDocument(Request $request, string $id): Document
    {
        $document = $this->document($request, $id);
        if ($document->document_type !== DocumentType::Word || FileName::extension($document->name) !== 'docx') {
            throw new Refused('not_word', 'Bearbeiten geht nur mit Word-Dokumenten (.docx).', 422);
        }

        return $document;
    }

    private function file(Request $request): UploadedFile
    {
        $file = $request->file('file');
        abort_unless($file instanceof UploadedFile, 422);

        return $file;
    }
}
