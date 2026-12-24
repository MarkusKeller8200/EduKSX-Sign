{!! $headline !!}

@foreach ($paragraphs as $paragraph)
{!! $paragraph !!}

@endforeach
@if ($action)
{!! $action['label'] !!}: {!! $action['url'] !!}

@endif
Automatische Nachricht von EduKSX-Sign. Bitte nicht antworten.
