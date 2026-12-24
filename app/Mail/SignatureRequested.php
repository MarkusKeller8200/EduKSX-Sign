<?php

namespace App\Mail;

use App\Enums\ParticipantRole;
use App\Models\SignatureProcess;
use App\Models\SignatureProcessParticipant;
use Illuminate\Contracts\Queue\ShouldQueue;

class SignatureRequested extends SignMail implements ShouldQueue
{
    public function __construct(protected SignatureProcess $process, protected SignatureProcessParticipant $participant) {}

    protected function headline(): string
    {
        return $this->participant->participant_role === ParticipantRole::Approver ? 'Ein Dokument wartet auf Ihre Genehmigung' : 'Ein Dokument wartet auf Ihre Unterschrift';
    }

    protected function paragraphs(): array
    {
        $lines = [$this->process->senderLabel().' hat Ihnen ein Dokument geschickt.'];
        if ($this->process->due_on !== null) {
            $lines[] = 'Frist: '.$this->process->due_on->format('d.m.Y').'.';
        }

        return [...$lines, 'Melden Sie sich in EduKSX-Sign an, um es zu lesen und zu bearbeiten.'];
    }

    protected function action(): array
    {
        return ['label' => 'Eingang öffnen', 'url' => url('/eingang')];
    }
}
