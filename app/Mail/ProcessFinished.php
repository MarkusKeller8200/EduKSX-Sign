<?php

namespace App\Mail;

use App\Models\SignatureProcess;
use Illuminate\Contracts\Queue\ShouldQueue;

final class ProcessFinished extends SignMail implements ShouldQueue
{
    public function __construct(private readonly SignatureProcess $process) {}

    protected function headline(): string
    {
        return 'Alle haben unterschrieben';
    }

    protected function paragraphs(): array
    {
        return ['Der Signaturprozess '.$this->process->number.' ist abgeschlossen.', 'Das unterschriebene Dokument liegt in Ihrer Ablage in EduKSX-Sign.'];
    }

    protected function action(): array
    {
        return ['label' => 'Ablage öffnen', 'url' => url('/ablage')];
    }
}
