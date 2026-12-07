@extends('errors/base')
@section('content')
<p class="code">500</p>
<h1 class="headline">Something broke on our end</h1>
<p class="prose">This one is our fault, not yours. It's been logged and we can see it. Try again in a moment.</p>
<p class="actions"><a href="/">Go home</a></p>
@endsection
@section('hint')
<p class="hint">Fresh local install? The crash reason is in <code>storage/logs/</code>. From the project root run:
<code>php bin/lombokclarion doctor</code> — it names the exact misconfiguration (most often a missing .env / APP_KEY). See <code>.env.example</code>.</p>
@endsection
