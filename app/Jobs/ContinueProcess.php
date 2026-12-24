<?php

namespace App\Jobs;

use App\Models\SignatureProcess;
use App\Processes\ProcessFinisher;
use EduKSX\Core\OrganizationContext;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Queue\Queueable;
use Illuminate\Queue\Middleware\WithoutOverlapping;

/** Laufenden Prozess weiterführen: Signaturdienst aufrufen oder Ergebnis erstellen. Bleibt er stehen, versucht es der Zeitplan erneut. */
final class ContinueProcess implements ShouldQueue
{
    use Queueable;

    public int $tries = 3;

    public int $timeout = 600;

    public function __construct(private readonly string $processId, private readonly string $organizationId) {}

    /** @return list<object> */
    public function middleware(): array
    {
        return [(new WithoutOverlapping($this->processId))->releaseAfter(30)->expireAfter(660)];
    }

    /** @return list<int> */
    public function backoff(): array
    {
        return [30, 120];
    }

    public function handle(ProcessFinisher $finisher): void
    {
        $previous = OrganizationContext::current();
        OrganizationContext::set($this->organizationId);
        try {
            $process = SignatureProcess::query()->find($this->processId);
            if ($process !== null) {
                $finisher->run($process);
            }
        } finally {
            OrganizationContext::set($previous);
        }
    }
}
