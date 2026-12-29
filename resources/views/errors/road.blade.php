<!doctype html>
<html lang="ru"><head>
<meta charset="utf-8"><meta name="viewport" content="width=device-width, initial-scale=1">
<title>{{ $code }} · {{ $title }} · VPut</title>
<link rel="stylesheet" href="/roadai-assets/css/error.css">
<link rel="stylesheet" href="/roadai-assets/css/ui-kit.css?v=1"></head>
<body class="errorPage"><main>
<div class="land" aria-hidden="true"></div>
<div class="help"><a class="brand" href="/">◉ VPut</a>
<p>Ошибка {{ $code }}</p><h1>{{ $title }}</h1><p>{{ $messageText }}</p>
@foreach($otherIssues ?? [] as $issue)<p>{{ $issue }}</p>@endforeach
<nav><a href="/">На главную</a><a href="/" id="previous">Назад</a></nav></div></main>
<script>if(document.referrer && new URL(document.referrer).origin===location.origin)document.getElementById('previous').href=document.referrer;</script>
</body></html>
