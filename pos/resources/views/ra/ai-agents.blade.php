@extends('ra.layout')
@section('title','AI Agents')
@section('topbar','AI Agents')
@section('content')
<h1>AI Agents</h1>
@if($errors->any())<p role="alert">{{ $errors->first() }}</p>@endif
@if(session('message'))<p role="status">{{ session('message') }}</p>@endif
<section class="card">
    <h2>Catalogue pricing research</h2>
    <p>Prepare research tasks for the local Paperclip and Ollama worker. Review its findings before publishing any optional price suggestion.</p>
    <form method="post" action="{{ route('ra.admin.ai-agents.save') }}">@csrf
        <label for="agent-name">Agent name</label>
        <input id="agent-name" name="name" required maxlength="100" value="{{ old('name',$profile->name ?? 'Catalogue Pricing Research') }}">
        <label for="agent-domains">Approved research websites (one domain per line)</label>
        <textarea id="agent-domains" name="domains" maxlength="2000" rows="4">{{ old('domains',implode("\n",json_decode($profile->research_domains ?? '[]',true))) }}</textarea>
        <button class="btn">{{ $profile ? 'Save agent' : 'Create agent' }}</button>
    </form>
</section>
@if($profile)
<section class="card">
    <h2>Prepare a research task</h2>
    <form method="get"><label for="agent-model-search">Find a published model</label>
        <input id="agent-model-search" type="search" name="model" value="{{ $term }}" maxlength="100"><button class="btn soft">Find model</button>
    </form>
    @if($models->isNotEmpty())
    <form method="post" action="{{ route('ra.admin.ai-agents.export') }}">@csrf
        <label for="agent-model">Published model</label>
        <select id="agent-model" name="model_id" required>
            @foreach($models as $model)<option value="{{ $model->id }}">{{ $model->name }} (#{{ $model->id }})</option>@endforeach
        </select>
        <label for="agent-kind">Price type</label>
        <select id="agent-kind" name="kind"><option value="repair">Repair</option><option value="sale">Device sale</option><option value="buyback">Buyback</option></select>
        <label for="agent-variant">Repair service, variant or condition</label>
        <input id="agent-variant" name="variant" maxlength="120" required>
        <button class="btn">Download Paperclip task</button>
    </form>
    @else<p>No matching published models.</p>@endif
</section>
@endif
@endsection
