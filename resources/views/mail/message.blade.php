<!DOCTYPE html>
<html lang="de-CH">
<head><meta charset="utf-8"><title>{{ $headline }}</title></head>
<body style="font-family: Arial, Helvetica, sans-serif; color: #1a1a1a; line-height: 1.5;">
<h1 style="font-size: 20px;">{{ $headline }}</h1>
@foreach ($paragraphs as $paragraph)
<p>{{ $paragraph }}</p>
@endforeach
@if ($action)
<p><a href="{{ $action['url'] }}" style="font-weight: bold;">{{ $action['label'] }}</a><br><span style="color: #555555;">{{ $action['url'] }}</span></p>
@endif
<p style="color: #555555; font-size: 13px;">Automatische Nachricht von EduKSX-Sign. Bitte nicht antworten.</p>
</body>
</html>
