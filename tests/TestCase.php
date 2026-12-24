<?php

namespace Tests;

use App\Enums\Role;
use App\Models\User;
use App\Pdf\Overlay;
use EduKSX\Core\OrganizationContext;
use Illuminate\Foundation\Testing\TestCase as BaseTestCase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Storage;
use Illuminate\Testing\TestResponse;

abstract class TestCase extends BaseTestCase
{
    protected const OTHER_ORGANIZATION = '01937a00-0000-7000-8000-000000000002';

    protected function setUp(): void
    {
        parent::setUp();
        $this->withoutVite();
        Http::preventStrayRequests();
        Storage::fake((string) config('sign.files.disk'));
        OrganizationContext::set((string) config('sign.organization_id'));
    }

    protected function person(Role $role = Role::Staff, array $state = []): User
    {
        return User::factory()->role($role)->create($state);
    }

    /** Angemeldet mit bestätigtem zweitem Faktor und frisch bestätigter Identität. */
    protected function signedIn(User $user): static
    {
        return $this->actingAs($user)->withSession(['auth.two_factor_confirmed_at' => now()->getTimestamp(), 'eduksx.step_up_at' => now()->getTimestamp(), 'eduksx.step_up_accounts' => []]);
    }

    /** Kleines PDF mit $placeholders Unterschriftsplatzhaltern. */
    protected function pdf(int $placeholders = 0, string $text = 'Beispiel'): string
    {
        $rows = [['label' => 'Inhalt', 'value' => $text]];
        for ($i = 1; $i <= $placeholders; $i++) {
            $rows[] = ['label' => 'Unterschrift '.$i, 'value' => "#sign#{$i}#"];
        }

        return app(Overlay::class)->protocol('Testdokument', $rows, [], []);
    }

    /** @return array<string, mixed> */
    protected function upload(User $user, string $content, string $name = 'Vertrag.pdf', ?string $folder = null): array
    {
        return $this->signedIn($user)->post('/api/v1/me/documents/upload', array_filter(['file' => UploadedFile::fake()->createWithContent($name, $content), 'folder_id' => $folder]), ['Accept' => 'application/json'])
            ->assertCreated()->json();
    }

    protected function api(User $user, string $method, string $path, array $data = []): TestResponse
    {
        return $this->signedIn($user)->json($method, '/api/v1'.$path, $data);
    }
}
