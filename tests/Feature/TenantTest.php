<?php

namespace Tests\Feature;

use App\Accounts\PersonExport;
use App\Enums\Role;
use App\Jobs\ContinueProcess;
use App\Models;
use App\Models\Document;
use App\Models\SignatureProcess;
use App\Models\User;
use App\Processes\ProcessFinisher;
use EduKSX\Core\OrganizationContext;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use LogicException;
use Symfony\Component\Finder\Finder;
use Tests\TestCase;

/** Mandantentrennung über zwei Organisationen (SGN-G-06, DB-Standard B1 Regel 5): Abfragen, API, Export, Jobs. */
final class TenantTest extends TestCase
{
    use RefreshDatabase;

    public function test_every_model_with_an_organization_is_filtered(): void
    {
        $checked = [];
        foreach (Finder::create()->files()->in(app_path('Models'))->name('*.php') as $file) {
            $class = 'App\\Models\\'.$file->getBasename('.php');
            if (! class_exists($class) || (new \ReflectionClass($class))->isAbstract()) {
                continue;
            }
            $model = new $class;
            $this->assertTrue(Schema::hasColumn($model->getTable(), 'organization_id'), $class);
            $this->assertContains((string) config('sign.organization_id'), $class::query()->toBase()->getBindings(), $class.' ohne Filter');
            $checked[] = $model->getTable();
        }
        $this->assertGreaterThan(15, count($checked));
    }

    public function test_api_export_and_jobs_never_cross_organizations(): void
    {
        [$ours, $theirs] = [$this->tenant((string) config('sign.organization_id')), $this->tenant(self::OTHER_ORGANIZATION)];
        foreach ([[$ours, $theirs], [$theirs, $ours]] as [$own, $foreign]) {
            // nach jeder Anfrage gilt die Organisation des angemeldeten Kontos
            $this->api($own['user'], 'GET', '/me/documents')->assertOk()->assertJsonCount(1, 'data')->assertJsonPath('data.0.id', $own['document']);
            $this->api($own['user'], 'GET', '/org/signature-processes')->assertOk()->assertJsonCount(1, 'data')->assertJsonPath('data.0.id', $own['process']);
            foreach (['GET /me/documents/', 'DELETE /me/documents/', 'GET /org/signature-processes/', 'DELETE /org/signature-processes/', 'GET /org/signature-processes/{}/protocol'] as $request) {
                [$method, $path] = explode(' ', $request);
                $id = str_contains($path, 'documents') ? $foreign['document'] : $foreign['process'];
                $this->api($own['user'], $method, str_contains($path, '{}') ? str_replace('{}', $id, $path) : $path.$id)->assertNotFound();
            }
            $this->api($own['user'], 'GET', '/org/people?q=Mandant')->assertOk()->assertJsonCount(1, 'data')->assertJsonMissing(['user_id' => $foreign['user']->id]);
            $this->api($own['user'], 'POST', '/org/signature-processes', ['document_id' => $foreign['document']])->assertStatus(404);
            $this->signedIn($own['user'])->put('/admin/konten/'.$foreign['user']->id.'/status', ['active' => false])->assertNotFound();
            $this->signedIn($own['user'])->delete('/admin/konten/'.$foreign['user']->id)->assertNotFound();
            $this->signedIn($own['user'])->post('/admin/ablage-zugriff', ['owner_id' => $foreign['user']->id, 'reason' => 'Zugriff über die Grenze der Organisation'])->assertSessionHasErrors('owner_id');
            OrganizationContext::set($own['user']->organization_id);
            $export = (string) json_encode(app(PersonExport::class)->data($foreign['user']));
            $this->assertStringNotContainsString($foreign['document'], $export);
        }
        // Job mit falscher Organisation findet nichts; danach gilt wieder die vorherige
        OrganizationContext::set($ours['user']->organization_id);
        (new ContinueProcess($ours['process'], self::OTHER_ORGANIZATION))->handle(app(ProcessFinisher::class));
        $this->assertSame($ours['user']->organization_id, OrganizationContext::current());
        $this->assertSame('draft', SignatureProcess::query()->sole()->status->value);
    }

    public function test_records_of_another_organization_cannot_be_created(): void
    {
        $this->expectException(LogicException::class);
        (new Models\Folder(['organization_id' => self::OTHER_ORGANIZATION, 'user_id' => $this->person()->id, 'name' => 'fremd']))->save();
    }

    /** @return array{user: User, document: string, process: string} */
    private function tenant(string $organization): array
    {
        OrganizationContext::set($organization);
        $user = $this->person(Role::Admin, ['organization_id' => $organization, 'name' => 'Mandant '.substr($organization, -1)]);
        $document = $this->upload($user, $this->pdf())['data']['id'];
        $process = $this->api($user, 'POST', '/org/signature-processes', ['document_id' => $document])->assertCreated()->json('data.id');
        $this->assertSame(0, DB::table('documents')->where('id', $document)->where('organization_id', '<>', $organization)->count());
        $this->assertNotNull(Document::query()->find($document));

        return ['user' => $user, 'document' => $document, 'process' => $process];
    }
}
